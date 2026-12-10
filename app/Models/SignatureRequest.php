<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A PDF sent for e-signature: the sender's reviewers and approvers sign it
 * in order (see SignatureRequestService).
 */
class SignatureRequest extends Model
{
    public const STATUSES = [
        'in_progress' => 'In progress',
        'completed' => 'Completed',
        'declined' => 'Declined',
        'cancelled' => 'Cancelled',
    ];

    protected $fillable = [
        'reference', 'title', 'message', 'sender_id', 'status',
        'original_name', 'original_path', 'original_hash',
        'current_path', 'current_hash', 'current_version',
        'due_date', 'last_reminded_at', 'completed_at', 'closed_at',
    ];

    protected $casts = [
        'due_date' => 'date',
        'last_reminded_at' => 'datetime',
        'completed_at' => 'datetime',
        'closed_at' => 'datetime',
        'current_version' => 'integer',
    ];

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    public function recipients(): HasMany
    {
        return $this->hasMany(SignatureRequestRecipient::class)->orderBy('position');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(SignatureRequestVersion::class)->orderBy('version');
    }

    public function events(): HasMany
    {
        return $this->hasMany(SignatureRequestEvent::class)->orderBy('id');
    }

    /** The recipient whose turn it is, if the request is still open. */
    public function currentRecipient(): ?SignatureRequestRecipient
    {
        if ($this->status !== 'in_progress') {
            return null;
        }

        return $this->recipients->firstWhere('status', 'pending');
    }

    public function isOpen(): bool
    {
        return $this->status === 'in_progress';
    }

    public function isOverdue(): bool
    {
        return $this->isOpen() && $this->due_date !== null && $this->due_date->endOfDay()->isPast();
    }

    public function involves(User $user): bool
    {
        return (int) $this->sender_id === (int) $user->id
            || $this->recipients->contains('user_id', $user->id);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst(str_replace('_', ' ', $this->status));
    }

    /** Requests the user sent or is a recipient of. */
    public function scopeInvolving(Builder $query, int $userId): Builder
    {
        return $query->where(fn (Builder $q) => $q
            ->where('sender_id', $userId)
            ->orWhereHas('recipients', fn (Builder $r) => $r->where('user_id', $userId)));
    }

    /** Open requests where it is the user's turn to sign. */
    public function scopeAwaiting(Builder $query, int $userId): Builder
    {
        return $query->where('status', 'in_progress')
            ->whereHas('recipients', fn (Builder $r) => $r->where('user_id', $userId)->where('status', 'pending'));
    }
}
