<?php

namespace App\Models;

use App\Support\ExecutiveKpis;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A KPI a staff member sets for their employment contract. It is approved by their
 * supervisor, linked to day-to-day tasks, and copied into each quarterly appraisal.
 */
class StaffKpi extends Model
{
    use SoftDeletes;

    public const STATUSES = ['draft', 'submitted', 'approved', 'returned'];

    /** How results add up against the target number. */
    public const TARGET_TYPES = ['total' => 'Results add up to the target', 'level' => 'The latest result is compared with the target'];

    protected $fillable = [
        'activity_id',
        'strategic_objective_id',
        'target_value',
        'target_type',
        'milestones',
        'counts_in_plan',
        'employee_id',
        'employment_contract_id',
        'kra',
        'title',
        'description',
        'measurement_method',
        'target',
        'unit',
        'weight',
        'status',
        'reviewed_by',
        'reviewed_at',
        'review_comment',
        'position',
    ];

    protected $casts = [
        'weight' => 'decimal:2',
        'target_value' => 'decimal:2',
        'achieved_value' => 'decimal:2',
        'milestones' => 'array',
        'counts_in_plan' => 'boolean',
        'reviewed_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::saving(function (StaffKpi $kpi) {
            // The deliverable already belongs to an objective, so it is not recorded twice.
            if ($kpi->activity_id) {
                $kpi->strategic_objective_id = null;
            }
            if ($kpi->target_value !== null) {
                $kpi->target_type ??= 'total';
                // Appraisals and older screens show the target as text.
                if (blank($kpi->target) || ($kpi->isDirty('target_value') && ! $kpi->isDirty('target'))) {
                    $kpi->target = rtrim(rtrim(number_format((float) $kpi->target_value, 2, '.', ''), '0'), '.');
                }
            }
            // From places that do not show the months, such as the app: they would no longer add up.
            if ($kpi->exists && $kpi->milestones && $kpi->isDirty(['target_value', 'target_type']) && ! $kpi->isDirty('milestones')) {
                self::assertAddsUp($kpi->milestones, $kpi->target_value, $kpi->target_type);
            }
        });
        static::updated(function (StaffKpi $kpi) {
            if ($kpi->wasChanged(['activity_id', 'unit', 'target_type', 'counts_in_plan'])) {
                $progress = app(\App\Services\Planning\KpiProgressService::class);
                $before = $kpi->getOriginal('activity_id');
                $progress->recalculate($kpi);
                if ((int) $before !== (int) $kpi->activity_id) {
                    $progress->refreshDeliverable($before);
                }
            }
        });
    }

    public static function assertAddsUp(?array $milestones, mixed $target, ?string $type): void
    {
        \Illuminate\Support\Facades\Validator::make(['milestones' => $milestones, 'target_value' => $target, 'target_type' => $type],
            ['milestones' => [new \App\Rules\MilestonesAddUp]])->validate();
    }

    /** "2027-01" => target; empty months left out, in order. Null when nothing is set. */
    public static function cleanMilestones(mixed $value): ?array
    {
        $months = collect(is_array($value) ? $value : [])->filter(fn ($v, $month) => is_numeric($v) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) $month))
            ->map(fn ($v) => round((float) $v, 2))->sortKeys()->all();

        return $months === [] ? null : $months;
    }

    public function setMilestonesAttribute(mixed $value): void
    {
        $months = self::cleanMilestones(is_string($value) ? json_decode($value, true) : $value);
        $this->attributes['milestones'] = $months === null ? null : json_encode($months);
    }

    /** What staff and supervisors may fill in on a KPI. A link the KPI already has stays valid when that plan closes. */
    public static function rules(?StaffKpi $kpi = null): array
    {
        $linked = fn (string $field, string $scope, string $model) => function ($attribute, $value, $fail) use ($kpi, $field, $scope, $model) {
            if ((int) $value !== (int) $kpi?->getAttribute($field) && ! $model::query()->{$scope}()->whereKey($value)->exists()) {
                $fail($field === 'activity_id' ? 'Choose a deliverable from an approved work plan.' : 'Choose an objective from the active strategic plan.');
            }
        };

        return [
            'activity_id' => ['nullable', 'integer', $linked('activity_id', 'linkable', Activity::class)],
            'strategic_objective_id' => ['nullable', 'integer', $linked('strategic_objective_id', 'selectable', StrategicObjective::class)],
            'target_value' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            'target_type' => ['nullable', 'in:'.implode(',', array_keys(self::TARGET_TYPES))],
            'milestones' => ['nullable', 'array', 'max:36', new \App\Rules\MilestonesAddUp],
            'milestones.*' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            'counts_in_plan' => ['nullable', 'boolean'],
            'kra' => ['required', 'string', 'max:255'],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'measurement_method' => ['nullable', 'string', 'max:255'],
            'target' => ['nullable', 'string', 'max:255'],
            'unit' => ['nullable', 'string', 'max:100'],
            'weight' => ['required', 'numeric', 'min:0', 'max:100'],
        ];
    }

    /** Opened by address (website and app): the Executive Director's stay between them and the Board Chair. */
    public function resolveRouteBinding($value, $field = null)
    {
        $kpi = parent::resolveRouteBinding($value, $field);
        abort_if($kpi && ! ExecutiveKpis::visibleTo(auth()->user(), (int) $kpi->employee?->user_id), 403);

        return $kpi;
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function contract(): BelongsTo
    {
        return $this->belongsTo(EmploymentContract::class, 'employment_contract_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /** The work plan deliverable this KPI delivers. */
    public function activity(): BelongsTo
    {
        return $this->belongsTo(Activity::class);
    }

    public function strategicObjective(): BelongsTo
    {
        return $this->belongsTo(StrategicObjective::class);
    }

    /** Through the deliverable, or chosen directly when there is none. */
    public function objective(): ?StrategicObjective
    {
        return $this->activity?->objective() ?? $this->strategicObjective;
    }

    public function changes(): MorphMany
    {
        return $this->morphMany(PlanChange::class, 'subject')->latest('id');
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    public function appraisalKpis(): HasMany
    {
        return $this->hasMany(AppraisalKpi::class);
    }

    public function isEditableByOwner(): bool
    {
        return in_array($this->status, ['draft', 'returned'], true);
    }
}
