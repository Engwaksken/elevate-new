<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SignatureRequestVersion extends Model
{
    protected $fillable = ['signature_request_id', 'version', 'path', 'hash', 'size', 'created_by'];

    protected $casts = ['version' => 'integer', 'size' => 'integer'];

    public function request(): BelongsTo
    {
        return $this->belongsTo(SignatureRequest::class, 'signature_request_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
