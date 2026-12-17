<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Never edited or deleted: a mistake is corrected with a reversal, so the history stays true. */
class StockMovement extends Model
{
    public const TYPES = ['received' => 'Received', 'issued' => 'Issued', 'returned' => 'Returned to store', 'counted' => 'Count correction', 'transfer' => 'Transfer', 'reversal' => 'Reversal'];

    protected $guarded = ['id'];

    protected $casts = ['quantity' => 'decimal:2', 'unit_cost' => 'decimal:2', 'moved_on' => 'date'];

    public function item(): BelongsTo { return $this->belongsTo(StockItem::class, 'stock_item_id'); }
    public function branch(): BelongsTo { return $this->belongsTo(Branch::class); }
    public function issuedTo(): BelongsTo { return $this->belongsTo(User::class, 'issued_to_user_id'); }
    public function supplier(): BelongsTo { return $this->belongsTo(Supplier::class); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }

    /** A transfer has two halves, so it is undone with a transfer back. */
    public function reversible(): bool { return ! in_array($this->type, ['transfer', 'reversal'], true); }
}
