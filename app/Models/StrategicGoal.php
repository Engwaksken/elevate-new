<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StrategicGoal extends Model
{
    protected $fillable = ['strategic_plan_id', 'code', 'title', 'description', 'responsible_user_id', 'position', 'archived_at'];

    protected $casts = ['archived_at' => 'datetime'];

    public function plan(): BelongsTo { return $this->belongsTo(StrategicPlan::class, 'strategic_plan_id'); }

    public function objectives(): HasMany { return $this->hasMany(StrategicObjective::class)->whereNull('archived_at')->orderBy('position')->orderBy('id'); }

    public function responsible(): BelongsTo { return $this->belongsTo(User::class, 'responsible_user_id'); }
}
