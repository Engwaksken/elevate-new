<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One person in a report, as calculated when the report was prepared. */
class AttendanceReportLine extends Model
{
    public const OUTCOMES = ['met' => 'Target met', 'below' => 'Below target', 'not_applicable' => 'Not applicable', 'provisional' => 'Provisional'];

    public $timestamps = false;

    /** Name, its words in any order, or staff number. */
    public function scopeSearch($query, string $text)
    {
        return $query->where(fn ($q) => $q->where('employee_number', 'like', "%{$text}%")->orWhere(function ($q) use ($text) {
            foreach (preg_split('/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY) as $word) {
                $q->where('name', 'like', "%{$word}%");
            }
        }));
    }

    protected $fillable = ['attendance_report_id', 'employee_id', 'name', 'employee_number', 'department', 'scheduled_days', 'attended_days', 'absent_days', 'approved_days', 'unresolved_days', 'late_days', 'early_days', 'missing_punches', 'worked_minutes', 'outcome', 'days'];

    protected $casts = ['days' => 'array'];

    public function report(): BelongsTo { return $this->belongsTo(AttendanceReport::class, 'attendance_report_id'); }
    public function employee(): BelongsTo { return $this->belongsTo(Employee::class); }

    /** For display only: the target is compared with whole days, not with this rounded number. */
    public function percentage(): ?string
    {
        return $this->scheduled_days === 0 ? null : number_format($this->attended_days * 100 / $this->scheduled_days, 2).'%';
    }

    /** What people read: a figure with undecided days in it is not a result yet. */
    public function result(): string
    {
        return $this->outcome === 'provisional' ? 'Not final' : ($this->percentage() ?? 'N/A');
    }

    public function hours(): string
    {
        return sprintf('%d:%02d', intdiv($this->worked_minutes, 60), $this->worked_minutes % 60);
    }
}
