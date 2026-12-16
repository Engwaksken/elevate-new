<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Authority to pay a supplier, staff member or other payee, charged to a budget line. */
class PaymentVoucher extends Model
{
    public const STATUSES = ['draft', 'approved', 'paid', 'cancelled'];

    public const METHODS = ['bank_transfer' => 'Bank transfer', 'cheque' => 'Cheque', 'mobile_money' => 'Mobile money', 'cash' => 'Cash'];

    protected $fillable = ['voucher_number', 'payee_type', 'supplier_id', 'payee_name', 'finance_requisition_id', 'purchase_order_id', 'activity_id', 'budget_line_id', 'gl_code', 'description', 'amount', 'currency', 'payment_method', 'payment_reference', 'voucher_date', 'status', 'prepared_by', 'approved_by', 'approved_at', 'paid_by', 'paid_at', 'notes', 'payroll_run_id', 'paid_from_account', 'bank_reconciliation_id'];

    protected $attributes = ['status' => 'draft', 'payee_type' => 'supplier', 'currency' => 'UGX', 'payment_method' => 'bank_transfer'];

    protected $casts = ['amount' => 'decimal:2', 'voucher_date' => 'date', 'approved_at' => 'datetime', 'paid_at' => 'datetime'];

    public function supplier(): BelongsTo { return $this->belongsTo(Supplier::class); }
    public function requisition(): BelongsTo { return $this->belongsTo(FinanceRequisition::class, 'finance_requisition_id'); }
    public function purchaseOrder(): BelongsTo { return $this->belongsTo(PurchaseOrder::class); }
    public function payrollRun(): BelongsTo { return $this->belongsTo(PayrollRun::class); }
    public function activity(): BelongsTo { return $this->belongsTo(Activity::class); }
    public function budgetLine(): BelongsTo { return $this->belongsTo(BudgetLine::class); }
    public function preparer(): BelongsTo { return $this->belongsTo(User::class, 'prepared_by'); }
    public function approver(): BelongsTo { return $this->belongsTo(User::class, 'approved_by'); }
    public function payer(): BelongsTo { return $this->belongsTo(User::class, 'paid_by'); }
}
