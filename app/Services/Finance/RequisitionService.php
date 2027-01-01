<?php

namespace App\Services\Finance;

use App\Models\BudgetLine;
use App\Models\ConceptNote;
use App\Models\FinanceRequisition;
use App\Models\User;
use App\Services\NotificationDispatcher;
use App\Support\FinanceCodes;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Creates, submits and decides finance requisitions for the staff and finance pages. */
class RequisitionService
{
    public function __construct(private FinanceNumbers $numbers, private BudgetBalance $balance, private NotificationDispatcher $notifications) {}

    public static function rules(): array
    {
        return [
            'type' => ['required', Rule::in(array_keys(FinanceRequisition::TYPES))],
            'budget_line_id' => ['required', 'exists:budget_lines,id'],
            'purpose' => ['required', 'string', 'max:5000'],
            'payee_name' => ['nullable', 'string', 'max:190'],
            'project_code' => ['nullable', 'string', 'max:50'],
            'donor_code' => ['nullable', 'string', 'max:100'],
            'gl_code' => ['nullable', 'string', 'max:100'],
            'concept_note_id' => ['nullable', 'exists:concept_notes,id'],
            'needed_by' => ['nullable', 'date'],
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*.description' => ['required', 'string', 'max:255'],
            'items.*.quantity' => ['required', 'numeric', 'min:0.01'],
            'items.*.unit_cost' => ['required', 'numeric', 'min:0'],
        ];
    }

    public function create(array $data, User $requester, bool $submit): FinanceRequisition
    {
        $line = BudgetLine::findOrFail($data['budget_line_id']);
        if ($data['type'] === 'reimbursement' && app(AuthorizationPolicy::class)->enabled()) {
            throw ValidationException::withMessages(['type' => 'Claim money you spent under Staff refunds, so the receipts are checked and the Executive Director authorizes it.']);
        }
        $note = isset($data['concept_note_id']) ? ConceptNote::find($data['concept_note_id']) : null;
        if ($note?->usesAuthorization() && ! $note->isAuthorized()) {
            throw ValidationException::withMessages(['concept_note_id' => "Concept note {$note->reference_number} needs the Executive Director's authorization first."]);
        }

        $requisition = DB::transaction(function () use ($data, $requester, $line) {
            $requisition = FinanceRequisition::create([
                'requisition_number' => $this->numbers->requisition(),
                'requester_user_id' => $requester->id,
                'activity_id' => $line->activity_id,
                'budget_line_id' => $line->id,
                'type' => $data['type'],
                'purpose' => $data['purpose'],
                'payee_name' => $data['payee_name'] ?? null,
                // Blank codes: the activity's project (or programme) and the budget line's donor code.
                'project_code' => ($data['project_code'] ?? null) ?: FinanceCodes::projectCodeFor($line->activity),
                'donor_code' => ($data['donor_code'] ?? null) ?: FinanceCodes::donorCodeFor($line->funding_source ?: $line->activity?->funding_source),
                // Blank GL: the budget line's GL code, else its line code.
                'gl_code' => ($data['gl_code'] ?? null) ?: ($line->gl_code ?: $line->code),
                'concept_note_id' => $data['concept_note_id'] ?? null,
                'needed_by' => $data['needed_by'] ?? null,
                'currency' => $line->currency,
                'status' => 'draft',
            ]);
            $total = 0;
            foreach ($data['items'] as $item) {
                $amount = round((float) $item['quantity'] * (float) $item['unit_cost'], 2);
                $requisition->items()->create($item + ['amount' => $amount]);
                $total += $amount;
            }
            $requisition->update(['amount' => $total]);

            return $requisition;
        });

        if ($submit) {
            $this->submit($requisition);
        }

        return $requisition->fresh();
    }

    /** Send for approval; the amount must fit in what is left on the budget line. */
    public function submit(FinanceRequisition $requisition): void
    {
        if ($requisition->status !== 'draft') {
            throw ValidationException::withMessages(['requisition' => 'Only a draft can be submitted.']);
        }
        $this->ensureWithinBudget($requisition);

        $requisition->update(['status' => 'submitted', 'submitted_at' => now()]);

        $this->notifyStage($requisition, 'finance.manage', 'Requisition awaiting review', 'submitted');
    }

    /**
     * Two checks, as on the WITU requisition form:
     *  - submitted -> reviewed: finance (finance.manage) checks codes, amounts and budget;
     *  - reviewed  -> approved: an approver (finance.approve) who is neither the requester nor the reviewer.
     * Either check can reject (with a reason).
     */
    public function decide(FinanceRequisition $requisition, User $user, string $decision, ?string $notes): void
    {
        $stage = $requisition->status;
        if (! in_array($stage, ['submitted', 'reviewed'], true)) {
            throw ValidationException::withMessages(['decision' => 'This requisition is not waiting for a decision.']);
        }
        if (! \App\Support\FinanceAccess::isIndependent($user, $requisition->requester_user_id)) {
            throw ValidationException::withMessages(['decision' => 'You cannot review or approve your own requisition.']);
        }
        if ($stage === 'submitted' && ! $user->hasPermission('finance.manage')) {
            throw ValidationException::withMessages(['decision' => 'Finance must review this requisition before it is approved.']);
        }
        if ($stage === 'reviewed') {
            if (! $user->hasPermission('finance.approve')) {
                throw ValidationException::withMessages(['decision' => 'Only an approver can approve a reviewed requisition.']);
            }
            if (! \App\Support\FinanceAccess::isIndependent($user, $requisition->reviewed_by)) {
                throw ValidationException::withMessages(['decision' => 'The person who reviewed a requisition cannot also approve it.']);
            }
        }
        if ($decision === 'rejected') {
            if (blank($notes)) {
                throw ValidationException::withMessages(['review_notes' => 'Give a reason when rejecting.']);
            }
        } else {
            $this->ensureWithinBudget($requisition);
        }

        $outcome = $decision === 'rejected' ? 'rejected' : ($stage === 'submitted' ? 'reviewed' : 'approved');
        $changes = ['status' => $outcome, 'review_notes' => $notes ?: $requisition->review_notes];
        $changes += $stage === 'submitted'
            ? ['reviewed_by' => $user->id, 'reviewed_at' => now()]
            : ['approved_by' => $user->id, 'approved_at' => now()];
        $requisition->update($changes);

        if ($outcome === 'reviewed') {
            $this->notifyStage($requisition, 'finance.approve', 'Requisition awaiting approval', 'reviewed');
        }
        if ($requisition->requester) {
            $label = FinanceRequisition::STATUS_LABELS[$outcome] ?? $outcome;
            $this->notifications->notify($requisition->requester, 'finance_requisition',
                "Requisition {$requisition->requisition_number}: ".strtolower($outcome === 'reviewed' ? 'reviewed by finance' : $label), $notes,
                route('staff.requisitions.index'), ['finance_requisition_id' => $requisition->id]);
        }
    }

    private function notifyStage(FinanceRequisition $requisition, string $permission, string $title, string $status): void
    {
        $users = User::where('user_type', 'staff')->where('status', 'active')
            ->whereKeyNot($requisition->requester_user_id)
            ->get()->filter(fn (User $u) => $u->hasPermission($permission));
        $this->notifications->notifyMany($users, 'finance_requisition', $title,
            "{$requisition->requisition_number}: {$requisition->currency} ".number_format((float) $requisition->amount, 2),
            route('admin.finance.requisitions.index', ['status' => $status]), ['finance_requisition_id' => $requisition->id, 'for_role' => 'Finance']);
    }

    private function ensureWithinBudget(FinanceRequisition $requisition): void
    {
        $line = $requisition->budgetLine;
        if (! $line) {
            return;
        }
        // An approved requisition is already counted as committed: only check new money.
        $available = $this->balance->line($line)['available'];
        if ((float) $requisition->amount > $available + 0.001) {
            throw ValidationException::withMessages(['budget_line_id' => sprintf(
                'This needs %s %s but only %s is left on budget line "%s". Ask finance to revise the budget.',
                $requisition->currency, number_format((float) $requisition->amount, 2), number_format(max($available, 0), 2), $line->label()
            )]);
        }
    }
}
