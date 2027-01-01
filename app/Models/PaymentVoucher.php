<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Authority to pay a supplier, staff member or other payee, charged to a budget line. */
class PaymentVoucher extends Model
{
    public const STATUSES = ['draft', 'approved', 'paid', 'cancelled'];

    public const METHODS = ['bank_transfer' => 'Bank transfer', 'cheque' => 'Cheque', 'mobile_money' => 'Mobile money', 'cash' => 'Cash'];

    protected $fillable = ['voucher_number', 'payee_type', 'supplier_id', 'payee_name', 'finance_requisition_id', 'purchase_order_id', 'activity_id', 'budget_line_id', 'gl_code', 'description', 'amount', 'currency', 'payment_method', 'payment_reference', 'voucher_date', 'status', 'prepared_by', 'approved_by', 'approved_at', 'paid_by', 'paid_at', 'notes', 'payroll_run_id', 'paid_from_account', 'bank_reconciliation_id', 'proof_documents', 'proof_sent_at', 'proof_sent_to', 'receipt_documents', 'receipt_number', 'receipt_date', 'receipt_recorded_at', 'receipt_recorded_by', 'receipt_reminded_at', 'receipt_reminders', 'staff_refund_id', 'refund_payment_key'];

    protected $attributes = ['status' => 'draft', 'payee_type' => 'supplier', 'currency' => 'UGX', 'payment_method' => 'bank_transfer'];

    protected $casts = ['amount' => 'decimal:2', 'voucher_date' => 'date', 'approved_at' => 'datetime', 'paid_at' => 'datetime', 'proof_documents' => 'array', 'proof_sent_at' => 'datetime', 'receipt_documents' => 'array', 'receipt_date' => 'date', 'receipt_recorded_at' => 'datetime', 'receipt_reminded_at' => 'datetime'];

    /** Proof of payment and receipt files: they are emailed, so they stay small. */
    public const MAX_FILES = 3;
    public const FILE_RULES = ['file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'];

    public static function fileMessages(string $field): array
    {
        return [
            "{$field}.required" => $field === 'proof' ? 'Attach the proof of payment. It is sent to the supplier and procurement.' : 'Attach the receipt.',
            "{$field}.max" => 'Attach up to '.self::MAX_FILES.' files.',
            "{$field}.*.mimes" => 'Attach PDF, JPG or PNG files only.',
            "{$field}.*.max" => 'Each file must be 5 MB or smaller.',
            "{$field}.*.uploaded" => 'A file failed to upload. It may be larger than the server allows.',
        ];
    }

    /** @return list<array{path:string,name:string}> */
    public static function storeFiles(array $files, string $folder): array
    {
        return collect($files)->map(fn ($f) => ['path' => $f->store($folder, 'local'), 'name' => mb_substr($f->getClientOriginalName(), -180)])->values()->all();
    }

    /** Payments to a supplier on record, for an order or direct. */
    public function scopeToSuppliers(Builder $query): Builder { return $query->whereNotNull('supplier_id')->whereNull('payroll_run_id'); }

    public function isSupplierPayment(): bool { return $this->supplier_id !== null && $this->payroll_run_id === null; }

    public function supplier(): BelongsTo { return $this->belongsTo(Supplier::class); }
    public function requisition(): BelongsTo { return $this->belongsTo(FinanceRequisition::class, 'finance_requisition_id'); }
    public function purchaseOrder(): BelongsTo { return $this->belongsTo(PurchaseOrder::class); }
    public function staffRefund(): BelongsTo { return $this->belongsTo(StaffRefund::class); }
    public function payrollRun(): BelongsTo { return $this->belongsTo(PayrollRun::class); }
    public function activity(): BelongsTo { return $this->belongsTo(Activity::class); }
    public function budgetLine(): BelongsTo { return $this->belongsTo(BudgetLine::class); }
    public function preparer(): BelongsTo { return $this->belongsTo(User::class, 'prepared_by'); }
    public function approver(): BelongsTo { return $this->belongsTo(User::class, 'approved_by'); }
    public function payer(): BelongsTo { return $this->belongsTo(User::class, 'paid_by'); }
    public function receiptRecorder(): BelongsTo { return $this->belongsTo(User::class, 'receipt_recorded_by'); }
}
