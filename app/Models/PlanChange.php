<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/** One change asked for on something already approved. It is never edited once decided. */
class PlanChange extends Model
{
    public const STATUSES = ['pending' => 'Awaiting decision', 'approved' => 'Approved', 'declined' => 'Declined', 'withdrawn' => 'Withdrawn'];

    /** What can be added to an approved plan. */
    public const ITEMS = ['goal' => 'Strategic goal', 'objective' => 'Strategic objective', 'indicator' => 'Indicator', 'target' => 'Annual target', 'deliverable' => 'Deliverable', 'milestone' => 'Milestone'];

    private const LABELS = ['kra' => 'KRA', 'title' => 'Title', 'name' => 'Name', 'activity_id' => 'Work plan deliverable', 'parent_activity_id' => 'Organizational deliverable',
        'strategic_objective_id' => 'Strategic objective', 'responsible_user_id' => 'Responsible person', 'department_id' => 'Department', 'measurement_method' => 'How it is measured',
        'target_value' => 'Target number', 'target_type' => 'How progress counts', 'milestones' => 'Monthly targets', 'counts_in_plan' => 'Results added to the deliverable', 'target_numeric' => 'Annual target', 'end_date' => 'Deadline', 'milestone_id' => 'Milestone'];

    /** Ids shown as the name of what they point to. */
    private const NAMES = ['activity_id' => [Activity::class, 'title'], 'parent_activity_id' => [Activity::class, 'title'], 'strategic_objective_id' => [StrategicObjective::class, 'title'],
        'responsible_user_id' => [User::class, 'name'], 'department_id' => [Department::class, 'name'], 'milestone_id' => [Milestone::class, 'title'],
        'programme_id' => [Programme::class, 'name'], 'project_id' => [Project::class, 'name'], 'cohort_id' => [Cohort::class, 'name']];

    protected $fillable = ['subject_type', 'subject_id', 'action', 'item_type', 'label', 'old_values', 'new_values', 'reason', 'status', 'requested_by', 'decided_by', 'decided_at', 'decision_comment'];

    protected $attributes = ['status' => 'pending'];

    protected $casts = ['old_values' => 'array', 'new_values' => 'array', 'decided_at' => 'datetime'];

    /** Removed KPIs keep their history. */
    public function subject(): MorphTo { return $this->morphTo()->withTrashed(); }

    public function requester(): BelongsTo { return $this->belongsTo(User::class, 'requested_by'); }

    public function decider(): BelongsTo { return $this->belongsTo(User::class, 'decided_by'); }

    public function isKpi(): bool { return $this->subject_type === StaffKpi::class; }

    public function heading(): string
    {
        return match ($this->action) {
            'add' => 'Add '.mb_strtolower(self::ITEMS[$this->item_type] ?? 'item').': '.($this->new_values['title'] ?? $this->new_values['name'] ?? $this->new_values['period_label'] ?? '').' ('.$this->label.')',
            'remove' => 'Remove: '.$this->label,
            default => 'Change: '.$this->label,
        };
    }

    /** @return list<array{label:string,old:string,new:string}> */
    public function rows(): array
    {
        $rows = [];
        foreach ($this->new_values ?? [] as $field => $value) {
            // Said once: an indicator is shown by name, and a target in words only when it says more than the number.
            if ($field === 'indicator_id' || ($field === 'target' && isset($this->new_values['target_value']) && (string) $value === (string) $this->new_values['target_value'])) {
                continue;
            }
            if ($this->action === 'add' && ($value === null || $value === '' || $value === [])) {
                continue;
            }
            $rows[] = ['label' => self::LABELS[$field] ?? ucfirst(str_replace('_', ' ', $field)), 'old' => self::show($field, $this->old_values[$field] ?? null), 'new' => self::show($field, $value)];
        }

        return $rows;
    }

    private static function show(string $field, mixed $value): string
    {
        return match (true) {
            $value === null || $value === '' || $value === [] => 'Not set',
            $field === 'milestones' => collect($value)->sortKeys()->map(fn ($v, $k) => Carbon::createFromFormat('!Y-m', $k)->format('M Y').': '.rtrim(rtrim(number_format((float) $v, 2), '0'), '.'))->join(', '),
            $field === 'counts_in_plan' => $value ? 'Yes' : 'No',
            is_array($value) => collect($value)->map(fn ($v, $k) => "$k: $v")->join(', '),
            isset(self::NAMES[$field]) => (string) (self::NAMES[$field][0]::whereKey($value)->value(self::NAMES[$field][1]) ?? 'No longer on record'),
            $field === 'target_type' => StaffKpi::TARGET_TYPES[$value] ?? (string) $value,
            str_ends_with($field, '_date') => Carbon::parse($value)->format('d M Y'),
            is_numeric($value) && ! str_contains($field, 'code') => rtrim(rtrim(number_format((float) $value, 2), '0'), '.'),
            default => (string) $value,
        };
    }
}
