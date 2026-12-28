<?php

namespace App\Models;

use App\Support\ExecutiveKpis;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A KPI a staff member sets for their employment contract. It is approved by their
 * supervisor, linked to day-to-day tasks, and copied into each quarterly appraisal.
 */
class StaffKpi extends Model
{
    public const STATUSES = ['draft', 'submitted', 'approved', 'returned'];

    protected $fillable = [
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
        'reviewed_at' => 'datetime',
    ];

    /** What staff, supervisors and HR may fill in on a KPI. */
    public static function rules(): array
    {
        return [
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
