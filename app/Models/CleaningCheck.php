<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A cleaning task ticked off, or skipped with a reason, on one day. */
class CleaningCheck extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['check_date' => 'date'];

    public function task(): BelongsTo { return $this->belongsTo(CleaningTask::class, 'cleaning_task_id'); }
    public function doer(): BelongsTo { return $this->belongsTo(User::class, 'done_by'); }
}
