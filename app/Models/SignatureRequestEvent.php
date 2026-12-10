<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One line of a signature request's activity trail. Never edited. */
class SignatureRequestEvent extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'signature_request_id', 'user_id', 'action', 'description',
        'document_hash', 'ip_address', 'user_agent',
    ];

    public function request(): BelongsTo
    {
        return $this->belongsTo(SignatureRequest::class, 'signature_request_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
