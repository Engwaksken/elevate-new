<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SignatureRequestRecipient extends Model
{
    public const ROLES = [
        'signer' => 'Signer',
        'reviewer' => 'Reviewer',
        'approver' => 'Approver',
        'authoriser' => 'Authoriser',
    ];

    /** What the stamp under a signature says each role did. */
    public const ROLE_ACTIONS = [
        'signer' => 'Signed',
        'reviewer' => 'Reviewed',
        'approver' => 'Approved',
        'authoriser' => 'Authorised',
    ];

    /** What each role is asked to do. */
    public const ROLE_VERBS = [
        'signer' => 'sign',
        'reviewer' => 'review',
        'approver' => 'approve',
        'authoriser' => 'authorise',
    ];

    public const STATUSES = [
        'waiting' => 'Waiting',
        'pending' => 'Needs to sign',
        'signed' => 'Signed',
        'declined' => 'Declined',
        'skipped' => 'Not needed',
    ];

    protected $fillable = [
        'signature_request_id', 'user_id', 'role', 'position', 'signature_fields', 'status',
        'notified_at', 'viewed_at', 'acted_at', 'comment', 'signature_path',
        'signed_version', 'ip_address', 'user_agent',
    ];

    protected $casts = [
        'notified_at' => 'datetime',
        'viewed_at' => 'datetime',
        'acted_at' => 'datetime',
        'position' => 'integer',
        'signature_fields' => 'array',
        'signed_version' => 'integer',
    ];

    public function request(): BelongsTo
    {
        return $this->belongsTo(SignatureRequest::class, 'signature_request_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function roleLabel(): string
    {
        return self::ROLES[$this->role] ?? ucfirst($this->role);
    }

    public function actionLabel(): string
    {
        return self::ROLE_ACTIONS[$this->role] ?? 'Signed';
    }

    public function verb(): string
    {
        return self::ROLE_VERBS[$this->role] ?? 'sign';
    }

    public function statusLabel(): string
    {
        if ($this->status === 'signed') {
            return $this->actionLabel();
        }

        return self::STATUSES[$this->status] ?? ucfirst($this->status);
    }
}
