<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A row of a clock file: only the columns that were matched. */
class AttendanceImportRow extends Model
{
    public $timestamps = false;

    protected $fillable = ['attendance_import_id', 'row_number', 'source', 'device_user_id', 'person_name', 'punches', 'status', 'message'];

    protected $casts = ['source' => 'array', 'punches' => 'array'];
}
