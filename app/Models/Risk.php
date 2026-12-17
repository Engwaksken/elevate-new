<?php

namespace App\Models;

use App\Support\DashboardAreas;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A risk in the register. Its score is likelihood x impact (1 to 25). */
class Risk extends Model
{
    public const CATEGORIES = ['Strategic', 'Financial', 'Programme delivery', 'People & HR', 'Safeguarding', 'Legal & compliance', 'IT & data protection', 'Procurement & assets', 'Reputation', 'Security & safety', 'Other'];

    public const STATUSES = ['open' => 'Open', 'treating' => 'Being reduced', 'accepted' => 'Accepted', 'closed' => 'Closed'];

    public const LIKELIHOOD = [1 => 'Rare', 2 => 'Unlikely', 3 => 'Possible', 4 => 'Likely', 5 => 'Almost certain'];

    public const IMPACT = [1 => 'Very small', 2 => 'Small', 3 => 'Moderate', 4 => 'Serious', 5 => 'Severe'];

    /** Lowest score of each level. */
    public const LEVELS = ['high' => 12, 'medium' => 5, 'low' => 1];

    protected $table = 'risk_register';

    protected $fillable = ['reference', 'title', 'description', 'category', 'likelihood', 'impact', 'owner_user_id', 'plan', 'progress', 'review_date', 'status', 'closed_at', 'created_by'];

    protected $attributes = ['status' => 'open'];

    protected $casts = ['likelihood' => 'integer', 'impact' => 'integer', 'review_date' => 'date', 'closed_at' => 'datetime'];

    public function owner(): BelongsTo { return $this->belongsTo(User::class, 'owner_user_id'); }

    public function score(): int { return $this->likelihood * $this->impact; }

    public function level(): string
    {
        return match (true) {
            $this->score() >= self::LEVELS['high'] => 'high',
            $this->score() >= self::LEVELS['medium'] => 'medium',
            default => 'low',
        };
    }

    public function reviewIsDue(): bool { return $this->status !== 'closed' && $this->review_date->lte(today()); }

    public function scopeActive(Builder $query): Builder { return $query->where('status', '!=', 'closed'); }

    public function scopeReviewDue(Builder $query): Builder { return $query->where('status', '!=', 'closed')->whereDate('review_date', '<=', today()); }

    public function scopeOfLevel(Builder $query, string $level): Builder
    {
        $next = ['low' => self::LEVELS['medium'], 'medium' => self::LEVELS['high']][$level] ?? null;

        return $query->whereRaw('likelihood * impact >= ?', [self::LEVELS[$level]])->when($next, fn ($q) => $q->whereRaw('likelihood * impact < ?', [$next]));
    }

    /** Highest score first, then the earliest review. */
    public function scopeMostSerious(Builder $query): Builder { return $query->orderByRaw('likelihood * impact desc')->orderBy('review_date')->orderBy('id'); }

    /** Whoever has the Compliance & Risks tab keeps the register; an owner without it sees and updates only their own risks. */
    public static function canManage(User $user): bool
    {
        return in_array('admin.compliance.dashboard', array_column(DashboardAreas::for($user), 'route'), true);
    }

    public static function nextReference(): string
    {
        $stem = 'RISK-'.now()->year.'-';
        $highest = self::where('reference', 'like', $stem.'%')->pluck('reference')->map(fn ($r) => (int) substr($r, strlen($stem)))->max() ?? 0;

        return $stem.str_pad((string) ($highest + 1), 3, '0', STR_PAD_LEFT);
    }
}
