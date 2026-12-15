<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One costed line of an activity budget (quantity x unit cost x frequency).
 * Committed = approved requisitions and open purchase requests charged to it;
 * spent = approved or paid payment vouchers.
 */
class BudgetLine extends Model
{
    public const CATEGORIES = ['Personnel', 'Travel & transport', 'Meetings & workshops', 'Supplies & materials', 'Equipment', 'Services & consultants', 'Communication', 'Other'];

    protected $fillable = ['activity_id', 'code', 'gl_code', 'description', 'category', 'unit', 'quantity', 'unit_cost', 'frequency', 'amount', 'currency', 'funding_source', 'notes', 'created_by'];

    protected $attributes = ['quantity' => 1, 'unit_cost' => 0, 'frequency' => 1, 'amount' => 0, 'currency' => 'UGX'];

    protected $casts = ['quantity' => 'decimal:2', 'unit_cost' => 'decimal:2', 'frequency' => 'decimal:2', 'amount' => 'decimal:2'];

    protected static function booted(): void
    {
        static::saving(fn (BudgetLine $line) => $line->amount = round((float) $line->quantity * (float) $line->unit_cost * (float) $line->frequency, 2));
    }

    public function activity(): BelongsTo { return $this->belongsTo(Activity::class); }
    public function requisitions(): HasMany { return $this->hasMany(FinanceRequisition::class); }
    public function vouchers(): HasMany { return $this->hasMany(PaymentVoucher::class); }
    public function purchaseRequests(): HasMany { return $this->hasMany(PurchaseRequest::class); }

    public function label(): string
    {
        return trim(($this->code ? $this->code.' · ' : '').$this->description);
    }
}
