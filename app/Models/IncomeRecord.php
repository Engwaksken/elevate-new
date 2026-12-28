<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One payment the organization expects or has received. Amounts in different currencies are never added together. */
class IncomeRecord extends Model
{
    public const CATEGORIES = ['Grant', 'Donation', 'Contract or fees', 'Membership', 'Interest', 'Other'];

    public const STATUSES = ['expected' => 'Expected', 'received' => 'Received', 'cancelled' => 'Cancelled'];

    protected $guarded = ['id'];

    protected $attributes = ['status' => 'expected', 'currency' => 'UGX', 'restricted' => true];

    protected $casts = ['amount' => 'decimal:2', 'received_amount' => 'decimal:2', 'restricted' => 'boolean', 'expected_on' => 'date', 'received_on' => 'date'];

    public function opportunity(): BelongsTo { return $this->belongsTo(FundingOpportunity::class, 'funding_opportunity_id'); }

    public function recorder(): BelongsTo { return $this->belongsTo(User::class, 'recorded_by'); }

    public function isOverdue(): bool { return $this->status === 'expected' && $this->expected_on->lt(today()); }

    public function scopeOverdue(Builder $query): Builder { return $query->where('status', 'expected')->whereDate('expected_on', '<', today()); }

    /** Received in the year, or expected in it and still open. */
    public function scopeOfYear(Builder $query, int $year): Builder
    {
        return $query->where(fn ($q) => $q->where(fn ($w) => $w->where('status', 'received')->whereYear('received_on', $year))
            ->orWhere(fn ($w) => $w->where('status', '!=', 'received')->whereYear('expected_on', $year)));
    }
}
