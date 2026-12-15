<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ConceptNoteBudgetItem extends Model
{
    protected $fillable = ['concept_note_id', 'item', 'days', 'rate', 'quantity', 'amount', 'remarks', 'position'];

    protected $casts = ['days' => 'decimal:2', 'rate' => 'decimal:2', 'quantity' => 'decimal:2', 'amount' => 'decimal:2'];

    protected static function booted(): void
    {
        static::saving(fn (self $item) => $item->amount = round((float) $item->days * (float) $item->rate * (float) $item->quantity, 2));
    }
}
