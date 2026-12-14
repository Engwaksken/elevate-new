<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class StaffExit extends Model
{
    protected $fillable=['employee_id','exit_type','notice_date','last_working_date','reason','destination_organisation','new_role','destination_sector','handover_user_id','programs_lead_user_id','exit_form_request_id','status'];
    protected $casts=['notice_date'=>'date','last_working_date'=>'date'];
    public function employee(){ return $this->belongsTo(Employee::class); }
    public function clearances(){ return $this->hasMany(ExitClearance::class)->orderBy('position')->orderBy('id'); }
    public function handover(){ return $this->belongsTo(User::class, 'handover_user_id'); }
    public function programsLead(){ return $this->belongsTo(User::class, 'programs_lead_user_id'); }
    public function exitForm(){ return $this->belongsTo(SignatureRequest::class, 'exit_form_request_id'); }

    /** The clearance whose turn it is: the first one not yet signed, in route order. */
    public function currentClearance(): ?ExitClearance
    {
        return $this->clearances->first(fn (ExitClearance $c) => $c->status !== 'cleared');
    }
    public function handoverItems(){ return $this->hasMany(HandoverItem::class); }
}
