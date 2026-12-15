<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A request for funds (payment, cash advance or reimbursement) charged to a budget line. */
class FinanceRequisition extends Model
{
    public const TYPES = ['payment' => 'Payment request', 'cash_advance' => 'Cash advance', 'reimbursement' => 'Reimbursement'];

    /** draft -> submitted -> reviewed (finance) -> approved -> paid; rejected at either check. */
    public const STATUSES = ['draft', 'submitted', 'reviewed', 'approved', 'rejected', 'paid'];

    public const STATUS_LABELS = ['draft' => 'Draft', 'submitted' => 'Awaiting review', 'reviewed' => 'Awaiting approval', 'approved' => 'Approved', 'rejected' => 'Rejected', 'paid' => 'Paid'];

    protected $fillable = ['requisition_number', 'project_code', 'donor_code', 'gl_code', 'concept_note_id', 'approved_by', 'approved_at', 'requester_user_id', 'activity_id', 'budget_line_id', 'type', 'purpose', 'payee_name', 'needed_by', 'amount', 'currency', 'status', 'reviewed_by', 'reviewed_at', 'review_notes', 'submitted_at'];

    protected $attributes = ['status' => 'draft', 'type' => 'payment', 'currency' => 'UGX', 'amount' => 0];

    protected $casts = ['needed_by' => 'date', 'amount' => 'decimal:2', 'reviewed_at' => 'datetime', 'approved_at' => 'datetime', 'submitted_at' => 'datetime'];

    public function items(): HasMany { return $this->hasMany(FinanceRequisitionItem::class); }
    public function requester(): BelongsTo { return $this->belongsTo(User::class, 'requester_user_id'); }
    public function reviewer(): BelongsTo { return $this->belongsTo(User::class, 'reviewed_by'); }
    public function activity(): BelongsTo { return $this->belongsTo(Activity::class); }
    public function budgetLine(): BelongsTo { return $this->belongsTo(BudgetLine::class); }
    public function vouchers(): HasMany { return $this->hasMany(PaymentVoucher::class); }
    public function approver(): BelongsTo { return $this->belongsTo(User::class, 'approved_by'); }
    public function conceptNote(): BelongsTo { return $this->belongsTo(ConceptNote::class); }
    public function acknowledgements(): HasMany { return $this->hasMany(PaymentAcknowledgement::class); }

    /** Money paid out that signed acknowledgement forms have to account for. */
    public function accountedAmount(): float
    {
        return (float) $this->acknowledgements->where('status', 'verified')->sum('amount');
    }
}
