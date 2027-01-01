<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One device a person signs in on with their fingerprint, face or screen lock. Holds only a public key. */
class Passkey extends Model
{
    protected $fillable = ['user_id', 'name', 'credential_hash', 'credential_id', 'public_key', 'sign_count', 'last_used_at'];

    protected $hidden = ['credential_id', 'credential_hash', 'public_key'];

    protected function casts(): array
    {
        return ['sign_count' => 'integer', 'last_used_at' => 'datetime'];
    }

    public function user(): BelongsTo { return $this->belongsTo(User::class); }
}
