<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A request for quotation (RFQ) emailed to one supplier for one purchase request. */
class QuotationRequest extends Model
{
    protected $fillable = ['purchase_request_id', 'supplier_id', 'due_date', 'message', 'sent_to', 'sent_at', 'sent_by', 'cancelled_at', 'cancelled_by', 'cancel_reason'];

    protected $casts = ['due_date' => 'date', 'sent_at' => 'datetime', 'cancelled_at' => 'datetime'];

    public function purchaseRequest(): BelongsTo { return $this->belongsTo(PurchaseRequest::class); }
    public function supplier(): BelongsTo { return $this->belongsTo(Supplier::class); }
    public function canceller(): BelongsTo { return $this->belongsTo(User::class, 'cancelled_by'); }
    public function isCancelled(): bool { return $this->cancelled_at !== null; }

    /** The supplier has answered: its quotation is recorded on the purchase request. */
    public function hasQuotation(): bool { return $this->purchaseRequest->quotations->contains('supplier_id', $this->supplier_id); }
    public function sender(): BelongsTo { return $this->belongsTo(User::class, 'sent_by'); }
}
