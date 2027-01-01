<?php

namespace App\Models\Concerns;

use App\Models\StaffRefund;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** Expense lines and receipts can only be added, changed or removed while the claim is a draft or was returned. */
trait LockedWithRefund
{
    /** Fields that belong to the claim (receipt checks by Finance change others). */
    abstract protected function lockedFields(): array;

    protected static function bootLockedWithRefund(): void
    {
        $locked = fn (self $row) => ! StaffRefund::findOrFail($row->staff_refund_id)->isEditable();

        static::creating(fn (self $row) => $locked($row) ? throw new LogicException('A submitted refund claim is locked.') : null);
        static::updating(fn (self $row) => $row->isDirty($row->lockedFields()) && $locked($row) ? throw new LogicException('A submitted refund claim is locked.') : null);
        static::deleting(fn (self $row) => $locked($row) ? throw new LogicException('A submitted refund claim is locked.') : null);
    }

    public function refund(): BelongsTo
    {
        return $this->belongsTo(StaffRefund::class, 'staff_refund_id');
    }
}
