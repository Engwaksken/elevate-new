<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
class Role extends Model {
    protected $fillable=['name','slug','description','is_system'];
    protected $casts=['is_system'=>'boolean'];
    public function users(): BelongsToMany { return $this->belongsToMany(User::class)->withTimestamps(); }
    public function permissions(): BelongsToMany { return $this->belongsToMany(Permission::class)->withTimestamps(); }
    public function departments(): BelongsToMany { return $this->belongsToMany(Department::class)->withTimestamps(); }
}
