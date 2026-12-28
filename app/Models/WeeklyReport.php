<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/** One person's plan and report for one week. A submitted report is a fixed copy, whatever happens to its tasks later. */
class WeeklyReport extends Model
{
    public const STATUSES = ['draft' => 'Not submitted', 'submitted' => 'Awaiting review', 'accepted' => 'Accepted', 'returned' => 'Returned for changes'];

    protected $fillable = ['user_id', 'week_start', 'status', 'priorities', 'challenges', 'solutions', 'support_needed', 'submitted_at', 'reviewed_by', 'reviewed_at', 'review_comment'];

    protected $attributes = ['status' => 'draft'];

    protected $casts = ['week_start' => 'date', 'submitted_at' => 'datetime', 'reviewed_at' => 'datetime'];

    public function user(): BelongsTo { return $this->belongsTo(User::class); }

    public function reviewer(): BelongsTo { return $this->belongsTo(User::class, 'reviewed_by'); }

    public function items(): HasMany { return $this->hasMany(WeeklyReportItem::class)->orderBy('id'); }

    public function isEditable(): bool { return in_array($this->status, ['draft', 'returned'], true); }

    /** Reports are due by the end of Friday. A week belongs to the month its Friday is in. */
    public static function friday(Carbon $weekStart): Carbon { return $weekStart->copy()->addDays(4)->endOfDay(); }

    public function isLate(): bool { return $this->submitted_at !== null && $this->submitted_at->gt(self::friday($this->week_start)); }

    public function range(): string { return $this->week_start->format('d M').' to '.$this->week_start->copy()->addDays(6)->format('d M Y'); }
}
