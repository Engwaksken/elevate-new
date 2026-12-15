<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ConceptNoteScheduleItem extends Model
{
    protected $fillable = ['concept_note_id', 'date', 'activity', 'location', 'focus', 'position'];

    protected $casts = ['date' => 'date'];
}
