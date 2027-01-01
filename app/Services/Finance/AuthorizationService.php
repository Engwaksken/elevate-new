<?php

namespace App\Services\Finance;

use App\Models\FinanceApprovalAction;
use App\Models\PurchaseRequest;
use App\Models\StaffRefund;
use App\Models\User;
use App\Services\AuditService;
use App\Services\NotificationDispatcher;
use App\Support\FinanceRoles;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Moves refunds, purchase requests and concept notes through Accountant, Head of Finance and Executive Director. */
class AuthorizationService
{
    private const NEXT = ['review' => 'finance_reviewed', 'approve' => 'finance_approved'];

    private const DONE = ['review' => 'reviewed', 'approve' => 'approved', 'authorize' => 'authorized'];

    public function __construct(private NotificationDispatcher $notifications, private AuditService $audit, private BudgetBalance $balance) {}

    /** Why this person cannot take the record's next step; null when they can. */
    public function refusal(Model $record, User $user): ?string
    {
        $stage = $record->authorizationStage();

        return match (true) {
            $stage === null => 'This is not waiting for a decision.',
            ! FinanceRoles::does($stage, $user) => FinanceRoles::STAGE_LABELS[$stage].' is the next step, and your role does not do it.',
            (int) $record->requesterId() === (int) $user->id => 'You cannot decide on your own request.',
            $stage !== 'review' && (int) $record->finance_reviewed_by === (int) $user->id => 'The person who reviewed it cannot also approve it.',
            $stage === 'authorize' && (int) $record->finance_approved_by === (int) $user->id => 'The person who approved it cannot also authorize it.',
            default => null,
        };
    }

    /**
     * @param  string  $decision  approve (take the step), return or reject
     * @param  int  $version  the version the person was looking at
     */
    public function decide(Model $record, User $user, string $decision, ?string $comments, int $version): Model
    {
        $record = DB::transaction(function () use ($record, $user, $decision, $comments, $version) {
            // One decision at a time on a record.
            $record = $record->newQuery()->lockForUpdate()->findOrFail($record->getKey());
            if ($reason = $this->refusal($record, $user)) {
                $this->fail($reason);
            }
            if ($version !== (int) $record->terms_version) {
                $this->fail('This request changed after you opened it. Read it again before deciding.');
            }
            $stage = $record->authorizationStage();
            $from = $record->status;

            if ($decision !== 'approve') {
                if (blank($comments)) {
                    throw ValidationException::withMessages(['comments' => 'Give the reason. The requester will see it.']);
                }
                $record->forceFill($this->cleared() + ['status' => $decision === 'return' ? $record::returnedStatus() : 'rejected'])->save();
                $this->record($record, $decision === 'return' ? 'returned' : 'rejected', $user, $from, $comments, $stage, true);

                return $record;
            }

            if ($stage === 'review' && $record instanceof StaffRefund) {
                app(RefundReconciliation::class)->ensureReady($record);
            }
            if ($stage === 'approve') {
                $this->ensureWithinBudget($record);
            }

            [$amount, $currency] = $record->terms();
            $record->forceFill(match ($stage) {
                'review' => ['finance_reviewed_by' => $user->id, 'finance_reviewed_at' => now()],
                'approve' => ['finance_approved_by' => $user->id, 'finance_approved_at' => now()],
                'authorize' => [
                    'authorized_by' => $user->id, 'authorized_at' => now(), 'authorized_version' => $record->terms_version,
                    'authorized_amount' => $amount, 'authorized_currency' => $currency, 'authorized_hash' => $record->termsHash(),
                ],
            } + ['status' => self::NEXT[$stage] ?? $record->authorizedStatus()])->save();
            $this->record($record, self::DONE[$stage], $user, $from, $comments, $stage);

            return $record;
        });

        $this->notifyAfter($record);

        return $record;
    }

    /** Called when the requester sends (or sends again) a record that needs authorization. */
    public function submitted(Model $record, User $user, string $from): void
    {
        if (! $record->usesAuthorization()) {
            return;
        }
        $this->record($record, 'submitted', $user, $from, null, null, true);
        $this->notifyAfter($record);
    }

    /** A department, programme or procurement review, recorded before Finance looks at the request. */
    public function departmentReviewed(Model $record, User $user, string $decision, ?string $comments, string $from = 'submitted'): void
    {
        $this->record($record, $decision === 'approved' ? 'department_reviewed' : $decision, $user, $from, $comments, 'department', $decision !== 'approved');
        $this->notifyAfter($record);
    }

    /** What a resubmission starts from: a new version with no earlier decisions. */
    public function restarted(Model $record): array
    {
        $before = $record->approvalActions()->where('action', 'submitted')->exists();

        return $this->cleared() + ['terms_version' => (int) $record->terms_version + ($before ? 1 : 0)];
    }

    /** The awarded price is above what was authorized: send the new amount through all three steps again. */
    public function renew(PurchaseRequest $request, User $user, string $amount, string $reason): PurchaseRequest
    {
        $request = DB::transaction(function () use ($request, $user, $amount, $reason) {
            $request = PurchaseRequest::lockForUpdate()->findOrFail($request->id);
            if (! $request->usesAuthorization() || ! $request->canBeSourced() || $request->purchaseOrders()->where('status', '!=', 'cancelled')->exists()) {
                $this->fail('A new authorization can only be requested before the purchase order is raised.');
            }
            $from = $request->status;
            $request->forceFill($this->cleared() + ['status' => 'submitted', 'authorization_amount' => $amount, 'terms_version' => $request->terms_version + 1])->save();
            $this->record($request, 'renewal_requested', $user, $from, $reason, null, true);

            return $request;
        });
        $this->notifyAfter($request);

        return $request;
    }

    public function record(Model $record, string $action, ?User $user, ?string $from, ?string $comments = null, ?string $stage = null, bool $visible = false, ?string $amount = null): FinanceApprovalAction
    {
        [$terms, $currency] = $record->terms();
        $entry = FinanceApprovalAction::create([
            'subject_type' => $record->getMorphClass(), 'subject_id' => $record->getKey(), 'terms_version' => $record->terms_version ?? 1,
            'action' => $action, 'stage' => $stage, 'from_status' => $from, 'to_status' => $record->status,
            'user_id' => $user?->id, 'actor_name' => $user?->name,
            'actor_role' => $user ? ((int) $user->id === (int) $record->requesterId() ? 'Requester' : FinanceRoles::roleLabel($user)) : 'System',
            'comments' => $comments, 'visible_to_requester' => $visible, 'amount' => $amount ?? $terms, 'currency' => $currency,
        ]);
        // The general audit log says what happened, not what was written.
        $this->audit->log('finance_authorization', $action, $record, ['status' => $from], ['status' => $record->status, 'reference' => $record->reference(), 'version' => $record->terms_version]);

        return $entry;
    }

    /** Tell whoever acts next, and the requester. The amount and comments stay on the page, not in the email. */
    private function notifyAfter(Model $record): void
    {
        $reference = $record->reference();
        if ($stage = $record->authorizationStage()) {
            $people = FinanceRoles::forStage($stage, [$record->requesterId(), $record->finance_reviewed_by, $record->finance_approved_by]);
            $this->notifications->notifyMany($people, 'finance_authorization', "{$reference} is waiting for you", FinanceRoles::STAGE_LABELS[$stage].' is the next step.',
                $record->financeUrl(), ['kind' => $record->authorizationKind(), 'id' => $record->getKey(), 'for_role' => 'Finance']);
        }
        $requester = $record->requesterId() ? User::find($record->requesterId()) : null;
        $news = match ($record->status) {
            $record->authorizedStatus() => $record->isAuthorized() ? 'authorized by the Executive Director' : null,
            $record::returnedStatus() => 'returned for correction',
            'rejected' => 'rejected',
            'finance_reviewed' => 'reviewed by the Accountant',
            'finance_approved' => 'approved by Finance, waiting for the Executive Director',
            default => null,
        };
        // Purchase requests already tell their requester about every status (OperationalNotificationObserver).
        if ($requester && $news && ! $record instanceof PurchaseRequest) {
            $this->notifications->notify($requester, 'finance_authorization', "{$reference}: {$news}", 'Open it to see the details.', $record->requesterUrl(), ['kind' => $record->authorizationKind(), 'id' => $record->getKey()]);
        }
    }

    private function cleared(): array
    {
        return array_fill_keys(['finance_reviewed_by', 'finance_reviewed_at', 'finance_approved_by', 'finance_approved_at', 'authorized_by', 'authorized_at', 'authorized_version', 'authorized_amount', 'authorized_currency', 'authorized_hash'], null);
    }

    private function ensureWithinBudget(Model $record): void
    {
        $line = $record instanceof StaffRefund ? $record->budgetLine : null;
        if (! $line) {
            return;
        }
        [$amount, $currency] = $record->terms();
        if ($line->currency !== $currency) {
            $this->fail("The budget line is in {$line->currency} but the claim is in {$currency}. Return it so a budget line in the same currency is used.");
        }
        $available = Money::minor((float) $this->balance->line($line)['available']);
        if (Money::minor($amount) > $available) {
            $this->fail(sprintf('This needs %s but only %s is left on budget line "%s".', Money::show($amount, $currency), Money::show(Money::decimal(max($available, 0)), $currency), $line->label()));
        }
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['decision' => $message]);
    }
}
