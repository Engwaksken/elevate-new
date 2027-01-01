<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** One reading or correction of a receipt: who, why, and the values before and after. Never edited. */
class StaffRefundReceiptCheck extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['staff_refund_receipt_id', 'user_id', 'action', 'reason', 'old_values', 'new_values'];

    protected $casts = ['old_values' => 'array', 'new_values' => 'array'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Receipt checks cannot be changed.'));
        static::deleting(fn () => throw new LogicException('Receipt checks cannot be deleted.'));
    }

    public function user(): BelongsTo { return $this->belongsTo(User::class); }
}
