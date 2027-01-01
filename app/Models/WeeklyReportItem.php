<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One activity of a weekly report, taken from a task. */
class WeeklyReportItem extends Model
{
    use \App\Models\Concerns\HasMoreFiles;
    protected $fillable = ['weekly_report_id', 'task_id', 'staff_kpi_id', 'title', 'task_status', 'left_out', 'estimated_hours', 'deliverable', 'achievement', 'achieved_value', 'evidence', 'evidence_path', 'evidence_name'];

    protected $casts = ['left_out' => 'boolean', 'estimated_hours' => 'decimal:2', 'achieved_value' => 'decimal:2'];

    public function report(): BelongsTo { return $this->belongsTo(WeeklyReport::class, 'weekly_report_id'); }

    public function task(): BelongsTo { return $this->belongsTo(Task::class); }

    public function staffKpi(): BelongsTo { return $this->belongsTo(StaffKpi::class)->withTrashed(); }
}
