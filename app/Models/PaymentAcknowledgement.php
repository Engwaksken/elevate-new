<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** WITU acknowledgement form: a payee confirms receiving money; finance checks the signed copy. */
class PaymentAcknowledgement extends Model
{
    public const STATUS_LABELS = ['pending' => 'Awaiting signed form', 'received' => 'Signed form uploaded', 'verified' => 'Checked', 'queried' => 'Queried'];

    protected $fillable = ['reference_number', 'finance_requisition_id', 'payment_voucher_id', 'activity_id', 'event_name', 'location', 'event_date', 'payee_name', 'payee_address', 'payee_phone', 'items', 'amount', 'currency', 'payer_name', 'paid_on', 'signed_document_path', 'status', 'created_by', 'checked_by', 'checked_at', 'check_notes'];

    protected $attributes = ['status' => 'pending', 'currency' => 'UGX', 'amount' => 0];

    protected $casts = ['items' => 'array', 'event_date' => 'date', 'paid_on' => 'date', 'amount' => 'decimal:2', 'checked_at' => 'datetime'];

    public function requisition(): BelongsTo { return $this->belongsTo(FinanceRequisition::class, 'finance_requisition_id'); }
    public function voucher(): BelongsTo { return $this->belongsTo(PaymentVoucher::class, 'payment_voucher_id'); }
    public function activity(): BelongsTo { return $this->belongsTo(Activity::class); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }
    public function checker(): BelongsTo { return $this->belongsTo(User::class, 'checked_by'); }
}
