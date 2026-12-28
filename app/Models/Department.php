<?php
namespace App\Models;

use App\Models\Concerns\SelectableListValue;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Department extends Model
{
    use SelectableListValue;

    protected $fillable=['name','code','head_user_id','is_active'];
    protected $casts=['is_active'=>'boolean'];

    public static function textReferences(): array
    {
        return ['purchase_requests'=>'department'];
    }

    public static function idReferences(): array
    {
        return ['employees'=>'department_id','positions'=>'department_id','workplans'=>'department_id','activities'=>'department_id'];
    }

    public function head(): BelongsTo
    {
        return $this->belongsTo(User::class,'head_user_id');
    }

    public function branches(): BelongsToMany
    {
        return $this->belongsToMany(Branch::class);
    }

    public function employees(): HasMany
    {
        return $this->hasMany(Employee::class);
    }

    /** Roles every staff member in this department gets (see User::hasPermission). */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class)->withTimestamps();
    }

    /** Extra permissions for everyone in this department, besides those of its roles. */
    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class)->withTimestamps();
    }

    public function documentFolders(): HasMany
    {
        return $this->hasMany(DocumentFolder::class);
    }

    public function documentFiles(): HasMany
    {
        return $this->hasMany(DocumentFile::class);
    }
}
