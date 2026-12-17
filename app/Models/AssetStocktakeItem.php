<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AssetStocktakeItem extends Model
{
    protected $fillable = ['asset_stocktake_id', 'asset_id', 'found', 'observed_condition', 'observed_location', 'variance_notes', 'checked_by', 'checked_at'];

    protected $casts = ['found' => 'boolean', 'checked_at' => 'datetime'];

    public function asset(): BelongsTo { return $this->belongsTo(Asset::class); }
    public function checkedBy(): BelongsTo { return $this->belongsTo(User::class, 'checked_by'); }
}
