<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Task extends Model
{
    public const OPEN_STATUSES = ['not_started', 'in_progress', 'returned_for_revision', 'overdue'];

    public const PRIORITIES = ['low', 'medium', 'high', 'urgent'];

    protected $fillable=[
        'activity_id',
        'milestone_id',
        'appraisal_kpi_id',
        'staff_kpi_id',
        'instructor_appointment_id',
        'title',
        'description',
        'assigned_to',
        'created_by',
        'start_date',
        'start_time',
        'due_date',
        'due_time',
        'priority',
        'status',
        'progress_percent',
        'completed_at',
        'outcome',
        'reminder_at',
        'escalation_at',
        'external_ref',
    ];

    protected $casts=[
        'start_date'=>'date',
        'due_date'=>'date',
        'completed_at'=>'datetime',
        'reminder_at'=>'datetime',
        'escalation_at'=>'datetime',
        'progress_percent'=>'decimal:2',
    ];

    public function activity()
    {
        return $this->belongsTo(Activity::class);
    }

    public function assignee()
    {
        return $this->belongsTo(User::class,'assigned_to');
    }

    public function creator()
    {
        return $this->belongsTo(User::class,'created_by');
    }

    public function kpi()
    {
        return $this->belongsTo(AppraisalKpi::class,'appraisal_kpi_id');
    }

    public function appointment()
    {
        return $this->belongsTo(InstructorAppointment::class, 'instructor_appointment_id');
    }

    public function staffKpi()
    {
        return $this->belongsTo(StaffKpi::class)->withTrashed();
    }

    /**
     * Title of whichever KPI the task is linked to (contract KPI first). Hidden when the
     * KPI is the Executive Director's and the viewer may not see it.
     */
    public function kpiTitle(): ?string
    {
        if (! $this->staff_kpi_id && ! $this->appraisal_kpi_id) {
            return null;
        }
        if (! \App\Support\ExecutiveKpis::visibleTo(auth()->user(), (int) $this->assigned_to)) {
            return null;
        }

        return $this->staffKpi?->title ?? $this->kpi?->title;
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', self::OPEN_STATUSES);
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN_STATUSES, true);
    }

    /**
     * Overdue is worked out from the due date rather than stored, so it is always current.
     * A task with a due time is overdue from that time on its due day.
     */
    public function isOverdue(): bool
    {
        return $this->isOpen() && $this->due_date !== null
            && ($this->due_date->lt(today()) || ($this->due_time && $this->dueAt()->isPast()));
    }

    /** Open tasks past their due date, or past their due time today. */
    public function scopeOverdue(Builder $query): Builder
    {
        return $query->open()->where(fn (Builder $q) => $q->whereDate('due_date', '<', today())
            ->orWhere(fn (Builder $late) => $late->whereDate('due_date', today())->where('due_time', '<', now()->format('H:i:s'))));
    }

    /** The moment it is due: its due time, or the end of its due day. */
    public function dueAt(): ?\Illuminate\Support\Carbon
    {
        return $this->due_date === null ? null
            : ($this->due_time ? $this->due_date->copy()->setTimeFromTimeString($this->due_time) : $this->due_date->copy()->endOfDay());
    }

    /** "14:30", or null when only a date is set. */
    public function timeOf(string $which): ?string
    {
        $time = $this->getAttribute($which.'_time');

        return $time ? substr($time, 0, 5) : null;
    }

    /** "Mon 16 Dec, 14:30"; $which is "start" or "due". */
    public function whenLabel(string $which, string $format = 'D d M'): ?string
    {
        $date = $this->getAttribute($which.'_date');

        return $date ? $date->format($format).(($time = $this->timeOf($which)) ? ', '.$time : '') : null;
    }

    /** Whether the start (date and optional time) is after the due one. */
    public static function startsAfterDue(?string $startDate, ?string $startTime, ?string $dueDate, ?string $dueTime): bool
    {
        if (blank($startDate) || blank($dueDate)) {
            return false;
        }
        [$start, $due] = [\Illuminate\Support\Carbon::parse($startDate)->toDateString(), \Illuminate\Support\Carbon::parse($dueDate)->toDateString()];

        return $start > $due || ($start === $due && filled($startTime) && filled($dueTime) && substr($startTime, 0, 5) > substr($dueTime, 0, 5));
    }
}
