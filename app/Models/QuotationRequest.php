<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A request for quotation (RFQ) emailed to one supplier for one purchase request. */
class QuotationRequest extends Model
{
    protected $fillable = ['purchase_request_id', 'supplier_id', 'due_date', 'message', 'sent_to', 'sent_at', 'sent_by'];

    protected $casts = ['due_date' => 'date', 'sent_at' => 'datetime'];

    public function purchaseRequest(): BelongsTo { return $this->belongsTo(PurchaseRequest::class); }
    public function supplier(): BelongsTo { return $this->belongsTo(Supplier::class); }
    public function sender(): BelongsTo { return $this->belongsTo(User::class, 'sent_by'); }
}
