<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One uploaded clock file. The file itself is deleted once its rows are stored. */
class AttendanceImport extends Model
{
    public const STATUS_LABELS = ['uploaded' => 'Columns to match', 'preview' => 'Waiting to be imported', 'imported' => 'Imported', 'discarded' => 'Dropped'];

    protected $fillable = ['file_name', 'sha256', 'path', 'status', 'mapping', 'rows_total', 'rows_accepted', 'rows_duplicate', 'rows_rejected', 'rows_unmatched', 'period_start', 'period_end', 'user_id', 'committed_at'];

    protected $hidden = ['path'];

    protected $casts = ['mapping' => 'array', 'period_start' => 'date', 'period_end' => 'date', 'committed_at' => 'datetime'];

    public function rows(): HasMany { return $this->hasMany(AttendanceImportRow::class); }
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
}
