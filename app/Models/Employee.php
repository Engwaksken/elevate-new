<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Employee extends Model
{
    protected $fillable=['user_id','employee_number','department_id','position_id','supervisor_user_id','employment_type','work_location','start_date','probation_end_date','status','emergency_contact_name','emergency_contact_phone'];
    protected $casts=['start_date'=>'date','probation_end_date'=>'date'];
    /** Name or staff number, for the search box of a staff list. */
    public function scopeSearch($query,string $text){ return $query->where(fn($q)=>$q->where('employee_number','like',"%{$text}%")->orWhereHas('user',function($u) use($text){ foreach(preg_split('/\s+/u',$text,-1,PREG_SPLIT_NO_EMPTY) as $word) $u->where('name','like',"%{$word}%"); })); }
    /** Staff who have not left, by name. */
    public static function working(){ return static::with('user:id,name')->whereHas('user')->where(fn($q)=>$q->whereNull('status')->orWhere('status','!=','exited'))->get()->sortBy('user.name',SORT_NATURAL|SORT_FLAG_CASE); }
    /** For ordering a list by staff name: the name of the employee whose id is in the given column. */
    public static function nameOf(string $column){ return User::select('users.name')->join('employees','employees.user_id','=','users.id')->whereColumn('employees.id',$column)->limit(1); }
    public function user(){ return $this->belongsTo(User::class); }
    /** Recorded on the person's profile (shared with Users and My Profile). */
    public function gender(): ?string { return $this->user?->profile?->gender; }
    public function department(){ return $this->belongsTo(Department::class); }
    public function position(){ return $this->belongsTo(Position::class); }
    public function supervisor(){ return $this->belongsTo(User::class, 'supervisor_user_id'); }
    public function contracts(){ return $this->hasMany(EmploymentContract::class); }
    public function leaveRequests(){ return $this->hasMany(LeaveRequest::class); }
    public function appraisals(){ return $this->hasMany(Appraisal::class); }
    public function kpis(){ return $this->hasMany(StaffKpi::class)->orderBy('position'); }
    public function leaveBalances(): \Illuminate\Database\Eloquent\Relations\HasMany { return $this->hasMany(\App\Models\LeaveBalance::class); }
}
