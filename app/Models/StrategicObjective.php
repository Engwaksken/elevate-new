<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StrategicObjective extends Model
{
    protected $fillable = ['strategic_goal_id', 'code', 'title', 'description', 'responsible_user_id', 'position', 'archived_at'];

    protected $casts = ['archived_at' => 'datetime'];

    public function goal(): BelongsTo { return $this->belongsTo(StrategicGoal::class, 'strategic_goal_id'); }

    public function responsible(): BelongsTo { return $this->belongsTo(User::class, 'responsible_user_id'); }

    /** MEAL indicators, so a result verified there counts here without being typed again. */
    public function indicators(): HasMany { return $this->hasMany(Indicator::class)->orderBy('id'); }

    /** Deliverables of the organizational work plans that serve this objective. */
    public function deliverables(): HasMany { return $this->hasMany(Activity::class); }

    public function label(): string { return trim(($this->code ? $this->code.' ' : '').$this->title); }

    /** Objectives work can be linked to: not archived, in a strategic plan that is still open. */
    public function scopeSelectable(Builder $query): Builder
    {
        return $query->whereNull('archived_at')->whereHas('goal', fn ($goal) => $goal->whereNull('archived_at')
            ->whereHas('plan', fn ($plan) => $plan->where('status', 'active')));
    }
}
