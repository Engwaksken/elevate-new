<?php

namespace App\Models;

use App\Models\Concerns\LockedWithRefund;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A receipt as uploaded, what was read from it and what Finance checked. The file itself is never changed. */
class StaffRefundReceipt extends Model
{
    use LockedWithRefund;

    public const STATUS_LABELS = [
        'pending' => 'Pending', 'matched' => 'Matched', 'discrepancy' => 'Discrepancy', 'duplicate_suspected' => 'Duplicate suspected',
        'unreadable' => 'Unreadable', 'manually_verified' => 'Manually verified', 'failed' => 'Failed',
    ];

    /** Counted in the verified total. */
    public const VERIFIED = ['matched', 'manually_verified'];

    public const FIELDS = ['merchant', 'receipt_number', 'receipt_date', 'currency', 'total', 'tax'];

    protected $fillable = ['staff_refund_id', 'path', 'name', 'mime', 'size', 'sha256', 'status', 'merchant', 'receipt_number', 'receipt_date', 'currency', 'total', 'tax', 'confidence', 'extracted', 'note', 'attempts', 'claimed_at', 'read_at', 'verified_by', 'verified_at'];

    protected $attributes = ['status' => 'pending', 'attempts' => 0];

    protected $hidden = ['path', 'extracted'];

    protected $casts = ['receipt_date' => 'date', 'total' => 'decimal:2', 'tax' => 'decimal:2', 'extracted' => 'array', 'claimed_at' => 'datetime', 'read_at' => 'datetime', 'verified_at' => 'datetime'];

    public function items(): BelongsToMany { return $this->belongsToMany(StaffRefundItem::class, 'staff_refund_item_receipt'); }
    public function checks(): HasMany { return $this->hasMany(StaffRefundReceiptCheck::class)->orderBy('id'); }
    public function verifier(): BelongsTo { return $this->belongsTo(User::class, 'verified_by'); }

    public function values(): array
    {
        return ['status' => $this->status, 'merchant' => $this->merchant, 'receipt_number' => $this->receipt_number, 'receipt_date' => $this->receipt_date?->toDateString(), 'currency' => $this->currency, 'total' => $this->total, 'tax' => $this->tax];
    }

    protected function lockedFields(): array
    {
        return ['path', 'name', 'mime', 'size', 'sha256', 'staff_refund_id'];
    }
}
