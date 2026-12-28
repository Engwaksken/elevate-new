<?php

namespace App\Models;

use App\Support\ExecutiveKpis;
use Illuminate\Database\Eloquent\Model;

class Appraisal extends Model
{
    protected $fillable=[
        'appraisal_cycle_id',
        'employee_id',
        'manager_user_id',
        'hr_kpi_template_id',
        'status',
        'self_score',
        'manager_score',
        'final_score',
        'completion_percent',
        'performance_percent',
        'employee_comments',
        'manager_comments',
        'development_plan',
        'employee_submitted_at',
        'manager_submitted_at',
        'manager_acknowledged_at',
        'manager_acknowledgement_name',
        'employee_acknowledged_at',
        'employee_acknowledgement_name',
        'hr_finalised_at',
        'hr_finalised_by',
        'achievements',
        'challenges',
        'support_required',
        'learning_completed',
        'development_needs',
        'employee_final_comment',
        'supervisor_final_comment',
        'meeting_completed_at',
        'employee_confirmed_at',
        'supervisor_confirmed_at',
        'locked_at',
        'reopened_at',
        'reopened_reason',
    ];

    protected $casts=[
        'self_score'=>'decimal:2',
        'manager_score'=>'decimal:2',
        'final_score'=>'decimal:2',
        'completion_percent'=>'decimal:2',
        'performance_percent'=>'decimal:2',
        'employee_submitted_at'=>'datetime',
        'manager_submitted_at'=>'datetime',
        'manager_acknowledged_at'=>'datetime',
        'employee_acknowledged_at'=>'datetime',
        'hr_finalised_at'=>'datetime',
        'meeting_completed_at'=>'datetime',
        'employee_confirmed_at'=>'datetime',
        'supervisor_confirmed_at'=>'datetime',
        'locked_at'=>'datetime',
        'reopened_at'=>'datetime',
    ];

    /** Opened by address (website and app): the Executive Director's stay between them and the Board Chair. */
    public function resolveRouteBinding($value, $field = null)
    {
        $appraisal = parent::resolveRouteBinding($value, $field);
        abort_if($appraisal && ! ExecutiveKpis::visibleTo(auth()->user(), (int) $appraisal->employee?->user_id), 403);

        return $appraisal;
    }

    /** Leaves out the Executive Director's appraisals for everyone but the Board Chair and themselves. */
    public function scopeVisibleTo($query, \App\Models\User $viewer)
    {
        return ExecutiveKpis::isChair($viewer) ? $query : $query->whereHas('employee', fn ($employee) => $employee
            ->where(fn ($q) => ExecutiveKpis::withoutPrivate($q)->orWhere('user_id', $viewer->id)));
    }

    public function employee(){ return $this->belongsTo(Employee::class); }
    public function cycle(){ return $this->belongsTo(AppraisalCycle::class,'appraisal_cycle_id'); }
    public function manager(){ return $this->belongsTo(User::class,'manager_user_id'); }
    public function objectives(){ return $this->hasMany(AppraisalObjective::class); }
    public function kpiTemplate(){ return $this->belongsTo(HrKpiTemplate::class,'hr_kpi_template_id'); }
    public function kpiScores(){ return $this->hasMany(AppraisalKpiScore::class); }
    public function kpiWeeklyUpdates(){ return $this->hasMany(AppraisalKpiWeeklyUpdate::class); }
    public function finalisedBy(){ return $this->belongsTo(User::class,'hr_finalised_by'); }    public function kras()
    {
        return $this->hasMany(AppraisalKra::class)->orderBy('position');
    }
    public function competencies()
    {
        return $this->hasMany(AppraisalCompetency::class)->orderBy('id');
    }
    public function meeting()
    {
        return $this->hasOne(AppraisalMeeting::class);
    }
    public function statusHistory()
    {
        return $this->hasMany(AppraisalStatusHistory::class);
    }
}
