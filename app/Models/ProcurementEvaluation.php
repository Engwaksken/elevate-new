<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A quotation evaluation for one purchase request: the form (criteria) and the committee. */
class ProcurementEvaluation extends Model
{
    public const STATUSES = ['draft', 'open', 'closed', 'awarded'];

    protected $fillable = ['purchase_request_id', 'title', 'instructions', 'due_date', 'status', 'created_by', 'opened_at', 'closed_at', 'awarded_quotation_id', 'award_justification', 'awarded_by', 'awarded_at', 'report_ready_at'];

    protected $attributes = ['status' => 'draft'];

    protected $casts = ['due_date' => 'date', 'opened_at' => 'datetime', 'closed_at' => 'datetime', 'awarded_at' => 'datetime', 'report_ready_at' => 'datetime'];

    public function purchaseRequest(): BelongsTo { return $this->belongsTo(PurchaseRequest::class); }
    public function criteria(): HasMany { return $this->hasMany(ProcurementEvaluationCriterion::class)->orderBy('position')->orderBy('id'); }
    public function evaluators(): HasMany { return $this->hasMany(ProcurementEvaluator::class); }
    public function awardedQuotation(): BelongsTo { return $this->belongsTo(Quotation::class, 'awarded_quotation_id'); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }
    public function awarder(): BelongsTo { return $this->belongsTo(User::class, 'awarded_by'); }

    public function isOpen(): bool { return $this->status === 'open'; }
    public function isEditable(): bool { return $this->status === 'draft'; }
}
