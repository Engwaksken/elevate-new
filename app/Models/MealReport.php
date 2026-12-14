<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A generated MEAL report: a snapshot of figures plus an editable narrative. */
class MealReport extends Model
{
    public const NARRATIVE = [
        'summary' => 'Executive summary',
        'achievements' => 'Key achievements',
        'challenges' => 'Challenges',
        'lessons' => 'Lessons learned',
        'next_steps' => 'Next steps and recommendations',
    ];

    protected $fillable = [
        'type', 'title', 'period_start', 'period_end', 'period_label', 'filters', 'data', 'narrative',
        'status', 'auto_generated', 'generated_by', 'generated_at', 'approved_by', 'approved_at',
    ];

    protected $casts = [
        'period_start' => 'date',
        'period_end' => 'date',
        'filters' => 'array',
        'data' => 'array',
        'narrative' => 'array',
        'auto_generated' => 'boolean',
        'generated_at' => 'datetime',
        'approved_at' => 'datetime',
    ];

    public function generator() { return $this->belongsTo(User::class, 'generated_by'); }
    public function approver() { return $this->belongsTo(User::class, 'approved_by'); }

    public function typeLabel(): string
    {
        return \App\Services\Meal\MealReportService::TYPES[$this->type]['label'] ?? ucfirst(str_replace('_', ' ', $this->type));
    }

    public function isApproved(): bool
    {
        return $this->status === 'approved';
    }
}
