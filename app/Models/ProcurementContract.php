<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Contract with the supplier of the awarded quotation, printed for signing. */
class ProcurementContract extends Model
{
    protected $fillable = ['contract_number', 'purchase_request_id', 'quotation_id', 'contract_date', 'delivery_date', 'delivery_place', 'payment_terms', 'terms', 'signatory_name', 'signatory_title', 'created_by', 'sent_at', 'sent_to', 'signed_on', 'signed_document_path'];

    protected $casts = ['contract_date' => 'date', 'delivery_date' => 'date', 'signed_on' => 'date', 'sent_at' => 'datetime'];

    public function purchaseRequest(): BelongsTo { return $this->belongsTo(PurchaseRequest::class); }
    public function quotation(): BelongsTo { return $this->belongsTo(Quotation::class); }

    public function isSigned(): bool { return $this->signed_document_path !== null; }

    /** @return array{0:string,1:string} label, chip class */
    public function status(): array
    {
        return match (true) {
            $this->isSigned() => ['Signed '.$this->signed_on?->format('d M Y'), 'approved'],
            $this->sent_at !== null => ['Waiting for signature', 'submitted'],
            default => ['Not sent', 'draft'],
        };
    }

    /** Terms, one clause per line. */
    public function clauses(): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\R/', $this->terms))));
    }
}
