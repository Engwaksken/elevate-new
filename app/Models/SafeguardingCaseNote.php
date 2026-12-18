<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One step in a safeguarding case: a note, a change of status, or both. Kept, never edited. */
class SafeguardingCaseNote extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['note' => 'encrypted'];

    public function author(): BelongsTo { return $this->belongsTo(User::class, 'user_id'); }
}
