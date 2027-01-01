<?php

namespace App\Models\Concerns;

use App\Models\FinanceApprovalAction;
use App\Models\FinanceDiscussionComment;
use App\Models\User;
use App\Services\Finance\AuthorizationPolicy;
use App\Support\FinanceRoles;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Validation\ValidationException;

/**
 * A record that goes Accountant -> Head of Finance -> Executive Director.
 *
 * The checks run whenever the record is saved, so no page, import or API can move it past
 * the Executive Director: see bootNeedsAuthorization().
 */
trait NeedsAuthorization
{
    /** refund, procurement or concept_note. */
    abstract public function authorizationKind(): string;

    abstract public function requesterId(): ?int;

    abstract public function reference(): string;

    abstract public function headline(): string;

    /** @return array{0: string, 1: string} amount (decimal string) and currency being authorized */
    abstract public function terms(): array;

    /** Everything whose change makes an earlier authorization out of date. */
    abstract protected function materialTerms(): array;

    /** Statuses in which the Accountant's review is the next step. */
    abstract public function reviewStatuses(): array;

    /** Status once the Executive Director has authorized it. */
    abstract public function authorizedStatus(): string;

    /** Statuses that are only possible after authorization. */
    abstract public static function committedStatuses(): array;

    abstract public static function returnedStatus(): string;

    abstract public function requesterUrl(): string;

    abstract public function financeUrl(): string;

    protected static function bootNeedsAuthorization(): void
    {
        static::saving(function (self $record) {
            $open = ['draft', 'returned', 'rejected'];
            if ($record->isDirty('status') || ! $record->exists) {
                // Fixed when the record is submitted; switching the rule on later does not touch what is already moving.
                if (! $record->usesAuthorization() && ! in_array($record->status, $open, true)
                    && (! $record->exists || in_array($record->getOriginal('status'), $open, true))
                    && app(AuthorizationPolicy::class)->enabled()) {
                    $record->authorization_required = true;
                    $record->ensureSomeoneCanAuthorize();
                }
                if ($record->usesAuthorization()) {
                    $record->guardStatus();
                }
            }
        });
    }

    public function initializeNeedsAuthorization(): void
    {
        $this->mergeCasts([
            'authorization_required' => 'boolean', 'terms_version' => 'integer', 'authorized_version' => 'integer', 'authorized_amount' => 'decimal:2',
            'finance_reviewed_at' => 'datetime', 'finance_approved_at' => 'datetime', 'authorized_at' => 'datetime',
        ]);
    }

    /** The Executive Director cannot authorize their own request, so somebody else must hold the role. */
    public function ensureSomeoneCanAuthorize(): void
    {
        $requester = $this->requesterId() ? User::find($this->requesterId()) : null;
        if (FinanceRoles::isExecutive($requester) && FinanceRoles::forStage('authorize', [$requester->id])->isEmpty()) {
            throw ValidationException::withMessages(['status' => 'The Executive Director cannot authorize their own request, and nobody else can authorize it yet. Keep it as a draft until the organisation decides who does.']);
        }
    }

    private function guardStatus(): void
    {
        $blocked = match (true) {
            in_array($this->status, static::committedStatuses(), true) => ! $this->isAuthorized(),
            $this->status === 'finance_approved' => ! $this->finance_reviewed_at || ! $this->finance_approved_at,
            $this->status === 'finance_reviewed' => ! $this->finance_reviewed_at,
            default => false,
        };
        if ($blocked) {
            throw ValidationException::withMessages(['status' => $this->reference().' needs the Executive Director\'s authorization first.']);
        }
    }

    public function usesAuthorization(): bool
    {
        return (bool) $this->authorization_required;
    }

    /** The Executive Director authorized exactly what the record says now. */
    public function isAuthorized(): bool
    {
        return $this->usesAuthorization() && $this->authorized_at !== null
            && (int) $this->authorized_version === (int) $this->terms_version
            && hash_equals((string) $this->authorized_hash, $this->termsHash());
    }

    public function termsHash(): string
    {
        return hash('sha256', json_encode([$this->terms(), $this->materialTerms()], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    /** review, approve or authorize: the step the record is waiting for. */
    public function authorizationStage(): ?string
    {
        return match (true) {
            ! $this->usesAuthorization() => null,
            in_array($this->status, $this->reviewStatuses(), true) => 'review',
            $this->status === 'finance_reviewed' => 'approve',
            $this->status === 'finance_approved' => 'authorize',
            default => null,
        };
    }

    public function approvalActions(): MorphMany { return $this->morphMany(FinanceApprovalAction::class, 'subject')->orderBy('id'); }
    public function discussion(): MorphMany { return $this->morphMany(FinanceDiscussionComment::class, 'subject')->orderBy('id'); }
    public function financeReviewer(): BelongsTo { return $this->belongsTo(User::class, 'finance_reviewed_by'); }
    public function financeApprover(): BelongsTo { return $this->belongsTo(User::class, 'finance_approved_by'); }
    public function authorizer(): BelongsTo { return $this->belongsTo(User::class, 'authorized_by'); }

    /** Finance and the Executive Director, except on their own request. */
    public function discussableBy(?User $user): bool
    {
        return FinanceRoles::isTeam($user) && (int) $user->id !== (int) $this->requesterId();
    }

    public static function decimalText(mixed $value): string
    {
        return number_format((float) $value, 2, '.', '');
    }
}
