<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class LeaveBalance extends Model
{
    protected $fillable=['employee_id','leave_type_id','year','opening_balance','accrued','used','adjustments','remaining'];
    protected $casts=['opening_balance'=>'decimal:2','accrued'=>'decimal:2','used'=>'decimal:2','adjustments'=>'decimal:2','remaining'=>'decimal:2'];
    public function employee(): \Illuminate\Database\Eloquent\Relations\BelongsTo { return $this->belongsTo(\App\Models\Employee::class); }
    public function leaveType(): \Illuminate\Database\Eloquent\Relations\BelongsTo { return $this->belongsTo(\App\Models\LeaveType::class); }

    /** Leaves out unused balances of a type the person cannot take (the SQL form of LeaveType::excludes, so lists can be paginated). */
    public function scopeRelevant(\Illuminate\Database\Eloquent\Builder $query): void
    {
        $query->whereNot(fn ($q) => $q->where('used', 0)->where(function ($q) {
            foreach (['female' => 'male', 'male' => 'female'] as $typeGender => $staffGender) {
                $q->orWhere(fn ($q) => $q->whereHas('leaveType', fn ($t) => $t->where('gender', $typeGender))
                    ->whereHas('employee.user.profile', fn ($p) => $p->where('gender', $staffGender)));
            }
        }));
    }
}
