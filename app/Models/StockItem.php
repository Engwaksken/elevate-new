<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A consumable kept in stores. Its balance is always the sum of its movements, never typed in. */
class StockItem extends Model
{
    public const CATEGORIES = ['Stationery', 'Cleaning supplies', 'Kitchen and refreshments', 'IT supplies', 'Training materials', 'Safety and first aid', 'Fuel', 'Other'];

    protected $fillable = ['code', 'name', 'category', 'unit', 'reorder_level', 'notes', 'is_active'];

    protected $casts = ['reorder_level' => 'decimal:2', 'is_active' => 'boolean'];

    public function movements(): HasMany { return $this->hasMany(StockMovement::class); }

    public function scopeWithBalance(Builder $query): Builder { return $query->withSum('movements as balance', 'quantity'); }

    /** In use, and at or below its reorder level. */
    public function scopeLow(Builder $query): Builder
    {
        return $query->where('is_active', true)->where('reorder_level', '>', 0)
            ->whereRaw('(select coalesce(sum(quantity), 0) from stock_movements where stock_movements.stock_item_id = stock_items.id) <= stock_items.reorder_level');
    }

    public function isLow(float $balance): bool { return $this->is_active && (float) $this->reorder_level > 0 && $balance <= (float) $this->reorder_level; }

    public function total(): float { return round((float) $this->movements()->sum('quantity'), 2); }

    /** What one store holds; null is the main store. */
    public function balanceAt(?int $branchId): float
    {
        return round((float) $this->movements()->where('branch_id', $branchId)->sum('quantity'), 2);
    }

    public static function nextCode(): string
    {
        $highest = self::where('code', 'like', 'STK-%')->pluck('code')->map(fn ($c) => (int) substr($c, 4))->max() ?? 0;

        return 'STK-'.str_pad((string) ($highest + 1), 4, '0', STR_PAD_LEFT);
    }

    /** 12, not 12.00; 1.5 stays 1.5. */
    public static function quantity($value): string
    {
        return rtrim(rtrim(number_format((float) $value, 2), '0'), '.');
    }
}
