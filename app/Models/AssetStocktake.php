<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One asset verification: in_progress -> completed (waiting for approval) -> approved, when the register is updated. */
class AssetStocktake extends Model
{
    protected $fillable = ['name', 'stocktake_date', 'location', 'conducted_by', 'status', 'notes', 'created_by', 'submitted_at', 'approved_by', 'approved_at'];

    protected $casts = ['stocktake_date' => 'date', 'submitted_at' => 'datetime', 'approved_at' => 'datetime'];

    public function items(): HasMany { return $this->hasMany(AssetStocktakeItem::class); }
    public function checker(): BelongsTo { return $this->belongsTo(User::class, 'conducted_by'); }
    public function approver(): BelongsTo { return $this->belongsTo(User::class, 'approved_by'); }

    public function statusLabel(): string
    {
        return $this->approved_at ? 'Approved' : ($this->status === 'completed' ? 'Awaiting approval' : 'In progress');
    }

    public function canCheck(User $user): bool
    {
        return $this->status === 'in_progress' && ((int) $this->conducted_by === (int) $user->id || $user->hasPermission('assets.manage'));
    }

    /** Nobody approves a verification they took part in. */
    public function canApprove(User $user): bool
    {
        return $this->status === 'completed' && ! $this->approved_at && $user->hasPermission('assets.manage')
            && (int) $this->conducted_by !== (int) $user->id && ! $this->items()->where('checked_by', $user->id)->exists();
    }
}
