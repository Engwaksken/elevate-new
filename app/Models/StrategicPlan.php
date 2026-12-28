<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** The multi-year strategic plan. Once active, its contents change only through PlanChangeService. */
class StrategicPlan extends Model
{
    public const STATUSES = ['draft' => 'Draft', 'submitted' => 'Awaiting approval', 'active' => 'Active', 'closed' => 'Closed'];

    protected $fillable = ['title', 'start_year', 'end_year', 'description', 'status', 'created_by', 'submitted_by', 'approved_by', 'approved_at', 'review_comment'];

    protected $attributes = ['status' => 'draft'];

    protected $casts = ['start_year' => 'integer', 'end_year' => 'integer', 'approved_at' => 'datetime'];

    public function goals(): HasMany { return $this->hasMany(StrategicGoal::class)->whereNull('archived_at')->orderBy('position')->orderBy('id'); }

    public function approver(): BelongsTo { return $this->belongsTo(User::class, 'approved_by'); }

    /** @return list<int> */
    public function years(): array { return range($this->start_year, max($this->start_year, $this->end_year)); }
}
