<?php

namespace App\Models;

use App\Models\Concerns\LockedWithRefund;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** One expense of a refund claim. */
class StaffRefundItem extends Model
{
    use LockedWithRefund;

    protected $fillable = ['staff_refund_id', 'description', 'category', 'supplier', 'expense_date', 'amount', 'position'];

    protected $casts = ['expense_date' => 'date', 'amount' => 'decimal:2'];

    public function receipts(): BelongsToMany
    {
        return $this->belongsToMany(StaffRefundReceipt::class, 'staff_refund_item_receipt');
    }

    protected function lockedFields(): array
    {
        return ['description', 'category', 'supplier', 'expense_date', 'amount'];
    }
}
