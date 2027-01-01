<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One step in the history of an operations record; evidence is the file on a step. */
class OperationsRecordEvent extends Model
{
    use \App\Models\Concerns\HasMoreFiles;
    protected $fillable = ['user_id', 'action', 'note', 'file_path', 'file_name'];

    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function record(): BelongsTo { return $this->belongsTo(OperationsRecord::class, 'operations_record_id'); }
}
