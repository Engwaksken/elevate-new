<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

/** A staff member invited to score the quotations of one evaluation. */
class ProcurementEvaluator extends Model
{
    protected $fillable = ['procurement_evaluation_id', 'user_id', 'invited_at', 'no_conflict_declared', 'recommended_quotation_id', 'comments', 'submitted_at', 'signature_path', 'signed_at'];

    protected $attributes = ['no_conflict_declared' => false];

    protected $casts = ['invited_at' => 'datetime', 'submitted_at' => 'datetime', 'signed_at' => 'datetime', 'no_conflict_declared' => 'boolean'];

    public function evaluation(): BelongsTo { return $this->belongsTo(ProcurementEvaluation::class, 'procurement_evaluation_id'); }
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function scores(): HasMany { return $this->hasMany(ProcurementEvaluationScore::class); }
    public function recommendedQuotation(): BelongsTo { return $this->belongsTo(Quotation::class, 'recommended_quotation_id'); }

    public function hasSubmitted(): bool { return $this->submitted_at !== null; }
    public function hasSigned(): bool { return $this->signature_path !== null; }

    /** The signature given for this evaluation, for the report. A later profile signature does not change it. */
    public function signatureImage(): ?string
    {
        $disk = Storage::disk('local');

        return $this->signature_path && $disk->exists($this->signature_path) ? 'data:image/png;base64,'.base64_encode($disk->get($this->signature_path)) : null;
    }
}
