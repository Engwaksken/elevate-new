<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Attendance of everybody for a week or a month. A verified report is never recalculated: a revision is a new version. */
class AttendanceReport extends Model
{
    public const STATUS_LABELS = ['draft' => 'Draft', 'verified' => 'Verified', 'released' => 'Released', 'superseded' => 'Replaced'];

    protected $fillable = ['type', 'period_start', 'period_end', 'version', 'status', 'target', 'data_hash', 'revision_reason', 'generated_by', 'verified_by', 'verified_at', 'released_by', 'released_at'];

    protected $casts = ['period_start' => 'date', 'period_end' => 'date', 'verified_at' => 'datetime', 'released_at' => 'datetime', 'target' => 'decimal:2'];

    public function lines(): HasMany { return $this->hasMany(AttendanceReportLine::class)->orderBy('name'); }
    public function advisories(): HasMany { return $this->hasMany(AttendanceAdvisory::class); }
    public function verifier(): BelongsTo { return $this->belongsTo(User::class, 'verified_by'); }
    public function releaser(): BelongsTo { return $this->belongsTo(User::class, 'released_by'); }

    public function period(): string
    {
        return $this->type === 'monthly' ? $this->period_start->format('F Y') : $this->period_start->format('d M').' to '.$this->period_end->format('d M Y');
    }
}
