<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A safeguarding concern. What was reported and who it is about are encrypted at rest;
 * access is decided in App\Support\SafeguardingAccess.
 */
class SafeguardingCase extends Model
{
    public const CATEGORIES = [
        'Physical abuse', 'Emotional or psychological abuse', 'Sexual exploitation and abuse', 'Sexual harassment',
        'Child protection', 'Neglect', 'Bullying or intimidation', 'Online harm', 'Discrimination', 'Other',
    ];

    public const ABOUT = ['Participant', 'Child (under 18)', 'Staff member', 'Volunteer or consultant', 'Community member', 'Other'];

    public const RISKS = ['Low', 'Medium', 'High', 'Critical'];

    public const STATUSES = [
        'reported' => 'Reported',
        'assessing' => 'Being assessed',
        'referred' => 'Referred',
        'action' => 'Action plan in place',
        'closed' => 'Closed',
    ];

    /** Days until the first review is due, by how serious the reporter thinks it is. */
    public const FIRST_REVIEW_DAYS = ['Critical' => 1, 'High' => 2, 'Medium' => 5, 'Low' => 10];

    protected $guarded = ['id'];

    protected $casts = [
        'affected_name' => 'encrypted', 'details' => 'encrypted', 'immediate_action' => 'encrypted', 'outcome' => 'encrypted',
        'occurred_on' => 'date', 'next_review_date' => 'date', 'closed_at' => 'datetime',
    ];

    public function reporter(): BelongsTo { return $this->belongsTo(User::class, 'reported_by'); }
    public function handler(): BelongsTo { return $this->belongsTo(User::class, 'handler_user_id'); }
    public function notes(): HasMany { return $this->hasMany(SafeguardingCaseNote::class)->latest('id'); }

    public function scopeOpen(Builder $query): Builder { return $query->where('status', '!=', 'closed'); }

    public function scopeReviewDue(Builder $query): Builder { return $query->open()->whereNotNull('next_review_date')->whereDate('next_review_date', '<=', today()); }

    /** Critical first, then the oldest. */
    public function scopeMostSerious(Builder $query): Builder
    {
        return $query->orderByRaw("CASE risk_level WHEN 'Critical' THEN 0 WHEN 'High' THEN 1 WHEN 'Medium' THEN 2 ELSE 3 END")->orderBy('created_at');
    }

    public function isOpen(): bool { return $this->status !== 'closed'; }

    public function statusLabel(): string { return self::STATUSES[$this->status] ?? ucfirst((string) $this->status); }

    public static function riskStyle(?string $risk): string
    {
        return match ($risk) {
            'Critical' => 'background:#b42318;color:#fff',
            'High' => 'background:#fee4e2;color:#b42318',
            'Medium' => 'background:#fef0c7;color:#93370d',
            default => 'background:#f2f4f7;color:#475467',
        };
    }

    public static function statusStyle(?string $status): string
    {
        return match ($status) {
            'reported' => 'background:#fee4e2;color:#b42318',
            'assessing' => 'background:#fef0c7;color:#93370d',
            'referred', 'action' => 'background:#d1e9ff;color:#1849a9',
            default => 'background:#dcfae6;color:#05603a',
        };
    }

    public static function nextReference(): string
    {
        $prefix = 'SG-'.now()->format('Y').'-';
        $last = self::where('reference', 'like', $prefix.'%')->orderByDesc('id')->value('reference');

        return $prefix.str_pad((string) ((int) substr((string) $last, strlen($prefix)) + 1), 4, '0', STR_PAD_LEFT);
    }
}
