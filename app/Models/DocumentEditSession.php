<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DocumentEditSession extends Model
{
    protected $fillable = ['token_hash', 'document_file_id', 'user_id', 'lock_token', 'locked_until', 'saves', 'last_version', 'last_saved_at', 'expires_at'];

    protected $casts = ['locked_until' => 'datetime', 'last_saved_at' => 'datetime', 'expires_at' => 'datetime'];

    public function file(): BelongsTo
    {
        return $this->belongsTo(DocumentFile::class, 'document_file_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
