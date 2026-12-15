<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A job title (shown as "Job title" in HR; stored as positions). */
class Position extends Model
{
    protected $fillable=['department_id','title','grade','description','is_active'];
    protected $casts=['is_active'=>'boolean'];

    public function department(): BelongsTo { return $this->belongsTo(Department::class); }
    public function employees(): HasMany { return $this->hasMany(Employee::class); }
}
