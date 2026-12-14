<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class ExitClearance extends Model
{
    protected $fillable=['staff_exit_id','clearance_area','department_id','position','responsible_user_id','status','remarks','notified_at','cleared_at','signed_name','cleared_by'];
    protected $casts=['cleared_at'=>'datetime','notified_at'=>'datetime','position'=>'integer'];
    public function staffExit(){ return $this->belongsTo(StaffExit::class); }
    public function department(){ return $this->belongsTo(Department::class); }
    public function responsible(){ return $this->belongsTo(User::class, 'responsible_user_id'); }
    public function clearedBy(){ return $this->belongsTo(User::class, 'cleared_by'); }
    public function isCleared(): bool { return $this->status === 'cleared'; }
}
