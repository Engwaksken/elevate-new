<?php

namespace App\Models;

use App\Support\FundingAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Money the organization is trying to raise, from first contact to the funder's decision. */
class FundingOpportunity extends Model
{
    public const TYPES = ['Grant', 'Corporate partnership', 'Individual giving', 'Contract or fees', 'Other'];

    public const STAGES = ['prospect' => 'Prospect', 'preparing' => 'Preparing proposal', 'submitted' => 'Submitted', 'negotiating' => 'In negotiation', 'won' => 'Won', 'lost' => 'Not awarded', 'dropped' => 'Not pursued'];

    public const OPEN = ['prospect', 'preparing', 'submitted', 'negotiating'];

    public const CURRENCIES = ['UGX', 'USD', 'EUR', 'GBP', 'KES'];

    protected $guarded = ['id'];

    protected $attributes = ['stage' => 'prospect', 'currency' => 'UGX'];

    protected $casts = ['amount' => 'decimal:2', 'awarded_amount' => 'decimal:2', 'likelihood' => 'integer', 'deadline' => 'date', 'decision_on' => 'date', 'closed_on' => 'date'];

    public function owner(): BelongsTo { return $this->belongsTo(User::class, 'owner_user_id'); }

    public function objective(): BelongsTo { return $this->belongsTo(StrategicObjective::class, 'strategic_objective_id'); }

    public function income(): HasMany { return $this->hasMany(IncomeRecord::class); }

    public function isOpen(): bool { return in_array($this->stage, self::OPEN, true); }

    /** The proposal is still to be sent and its deadline has passed. */
    public function isLate(): bool { return in_array($this->stage, ['prospect', 'preparing'], true) && $this->deadline?->lt(today()); }

    public function scopeOpen(Builder $query): Builder { return $query->whereIn('stage', self::OPEN); }

    /** Proposals still to be sent, due within the days given or already late. */
    public function scopeDeadlineWithin(Builder $query, int $days): Builder
    {
        return $query->whereIn('stage', ['prospect', 'preparing'])->whereDate('deadline', '<=', today()->addDays($days));
    }

    /** Won, but nobody has said yet when the money comes in. */
    public function scopeUnscheduled(Builder $query): Builder
    {
        return $query->where('stage', 'won')->whereDoesntHave('income', fn ($q) => $q->where('status', '!=', 'cancelled'));
    }

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return FundingAccess::sees($user) ? $query : $query->where('owner_user_id', $user->id);
    }

    public function canEdit(User $user): bool
    {
        return FundingAccess::manages($user) || ($this->isOpen() && (int) $this->owner_user_id === (int) $user->id);
    }
}
