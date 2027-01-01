<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use LogicException;

/** A message between Finance and the Executive Director. The text is encrypted; messages are never edited or deleted. */
class FinanceDiscussionComment extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['subject_type', 'subject_id', 'parent_id', 'user_id', 'author_name', 'body', 'needs_clarification', 'mentions', 'files'];

    protected $hidden = ['body', 'files'];

    protected $casts = ['body' => 'encrypted', 'needs_clarification' => 'boolean', 'mentions' => 'array', 'files' => 'array'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Discussion messages cannot be changed.'));
        static::deleting(fn () => throw new LogicException('Discussion messages cannot be deleted.'));
    }

    public function subject(): MorphTo { return $this->morphTo(); }
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function parent(): BelongsTo { return $this->belongsTo(self::class, 'parent_id'); }
}
