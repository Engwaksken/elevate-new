<?php

namespace App\Models;

use App\Models\Concerns\NeedsAuthorization;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/**
 * Money a staff member spent on official work and claims back. All expenses of one claim are in
 * one currency, so totals never mix currencies.
 */
class StaffRefund extends Model
{
    use NeedsAuthorization;

    public const STATUS_LABELS = [
        'draft' => 'Draft', 'submitted' => 'Under review', 'finance_reviewed' => 'Awaiting financial approval', 'finance_approved' => 'Awaiting authorization',
        'authorized' => 'Authorized', 'paid' => 'Paid', 'returned' => 'Returned for correction', 'rejected' => 'Rejected',
    ];

    public const CATEGORIES = ['Transport', 'Fuel', 'Accommodation', 'Meals', 'Airtime & internet', 'Stationery & supplies', 'Venue & events', 'Printing', 'Other'];

    /** What the claim says. Locked from submission; changing any of it needs a return and a new review. */
    private const MATERIAL = ['user_id', 'purpose', 'activity_id', 'programme_id', 'project_id', 'budget_line_id', 'cost_centre', 'currency', 'total_spent', 'amount_requested', 'partial_reason', 'payment_method', 'payment_details'];

    protected $fillable = ['reference', 'user_id', 'staff_number', 'staff_name', 'department', 'purpose', 'activity_id', 'programme_id', 'project_id', 'budget_line_id', 'cost_centre', 'currency', 'total_spent', 'amount_requested', 'partial_reason', 'payment_method', 'payment_details', 'declared_at', 'status', 'submitted_at'];

    protected $attributes = ['status' => 'draft', 'currency' => 'UGX', 'total_spent' => 0, 'amount_requested' => 0, 'paid_amount' => 0, 'terms_version' => 1];

    protected $hidden = ['payment_details'];

    protected $casts = ['total_spent' => 'decimal:2', 'amount_requested' => 'decimal:2', 'paid_amount' => 'decimal:2', 'payment_details' => 'encrypted', 'declared_at' => 'datetime', 'submitted_at' => 'datetime', 'paid_at' => 'datetime'];

    protected static function booted(): void
    {
        static::updating(function (self $refund) {
            if (! in_array($refund->getOriginal('status'), ['draft', 'returned'], true)) {
                // user_id only ever changes when the account itself is deleted, which the database does.
                foreach (self::MATERIAL as $field) {
                    if ($refund->isDirty($field)) {
                        throw new LogicException("A submitted refund claim is locked ({$field}).");
                    }
                }
            }
        });
        static::deleting(function (self $refund) {
            if ($refund->status !== 'draft' || $refund->approvalActions()->exists()) {
                throw new LogicException('Only a draft that was never submitted can be deleted.');
            }
        });
    }

    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function activity(): BelongsTo { return $this->belongsTo(Activity::class); }
    public function programme(): BelongsTo { return $this->belongsTo(Programme::class); }
    public function project(): BelongsTo { return $this->belongsTo(Project::class); }
    public function budgetLine(): BelongsTo { return $this->belongsTo(BudgetLine::class); }
    public function items(): HasMany { return $this->hasMany(StaffRefundItem::class)->orderBy('position')->orderBy('id'); }
    public function receipts(): HasMany { return $this->hasMany(StaffRefundReceipt::class)->orderBy('id'); }
    public function vouchers(): HasMany { return $this->hasMany(PaymentVoucher::class)->orderBy('id'); }

    public function isEditable(): bool
    {
        return in_array($this->status, ['draft', 'returned'], true);
    }

    public function statusLabel(): string
    {
        return $this->status === 'authorized' && Money::minor($this->paid_amount) > 0 ? 'Part paid' : (self::STATUS_LABELS[$this->status] ?? $this->status);
    }

    /** What the money was for: activity, project and programme. */
    public function workLabel(): ?string
    {
        return collect([$this->activity?->title, $this->project?->name, $this->programme?->name])->filter()->unique()->implode(', ') ?: null;
    }

    public function outstandingMinor(): int
    {
        return Money::minor($this->authorized_amount ?? $this->amount_requested) - Money::minor($this->paid_amount);
    }

    /** What the claimant sees as the next step. */
    public function nextStep(): string
    {
        return match ($this->status) {
            'draft' => 'Attach receipts and submit it.',
            'returned' => 'Correct it and submit it again.',
            'submitted' => 'The Accountant is checking it.',
            'finance_reviewed' => 'The Head of Finance approves it next.',
            'finance_approved' => 'The Executive Director authorizes it next.',
            'authorized' => 'Finance pays it next.',
            'paid' => 'Paid in full.',
            default => 'Closed.',
        };
    }

    // -- NeedsAuthorization ---------------------------------------------------------------

    /** A refund always needs the Executive Director. */
    public function usesAuthorization(): bool { return true; }
    public function authorizationKind(): string { return 'refund'; }
    public function requesterId(): ?int { return $this->user_id; }
    public function reference(): string { return (string) $this->reference; }
    public function headline(): string { return (string) $this->purpose; }
    public function terms(): array { return [self::decimalText($this->amount_requested), (string) $this->currency]; }
    public function reviewStatuses(): array { return ['submitted']; }
    public function authorizedStatus(): string { return 'authorized'; }
    public static function committedStatuses(): array { return ['authorized', 'paid']; }
    public static function returnedStatus(): string { return 'returned'; }
    public function requesterUrl(): string { return route('staff.refunds.show', $this); }
    public function financeUrl(): string { return route('admin.finance.refunds.show', $this); }

    protected function materialTerms(): array
    {
        return [
            (string) $this->purpose, $this->activity_id, $this->project_id, $this->budget_line_id, (string) $this->cost_centre, self::decimalText($this->total_spent),
            (string) $this->payment_method, (string) $this->payment_details,
            $this->items()->get()->map(fn ($i) => [$i->description, $i->category, $i->supplier, $i->expense_date->toDateString(), self::decimalText($i->amount)])->all(),
            $this->receipts()->pluck('sha256')->all(),
            // Only when given, so claims authorized before this field existed still match.
            ...($this->programme_id ? ['programme:'.$this->programme_id] : []),
        ];
    }
}
