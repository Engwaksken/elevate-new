<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class LeaveType extends Model
{
    protected $fillable=['name','code','default_days','gender','requires_attachment','is_paid','is_active'];
    protected $casts=['default_days'=>'decimal:2','requires_attachment'=>'boolean','is_paid'=>'boolean','is_active'=>'boolean'];

    /** Who can take it: blank = everyone. */
    public const GENDERS=['female'=>'Female staff only','male'=>'Male staff only'];

    /** True when someone of this gender can request it (a gender-specific type needs a matching recorded gender). */
    public function allows(?string $gender): bool
    {
        return !$this->gender || $this->gender===$gender;
    }

    /** True when the recorded gender is the opposite one. Where nothing decisive is recorded, HR may still grant it. */
    public function excludes(?string $gender): bool
    {
        return in_array($gender,['female','male'],true) && !$this->allows($gender);
    }
}
