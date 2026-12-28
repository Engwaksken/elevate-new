<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Activity extends Model
{
    protected $fillable=['parent_activity_id','strategic_objective_id','department_id','target_value','achieved_value','other_achieved','unit','workplan_id','milestone_id','programme_id','project_id','cohort_id','activity_code','title','description','location','start_date','end_date','responsible_user_id','budget','currency','funding_source','priority','status','progress_percent','expected_output','actual_output','challenges','lessons_learned','next_action'];
    protected $casts=['start_date'=>'date','end_date'=>'date','budget'=>'decimal:2','target_value'=>'decimal:2','achieved_value'=>'decimal:2','other_achieved'=>'decimal:2','progress_percent'=>'decimal:2'];
    /** The organizational deliverable a departmental one contributes to. */
    public function parent(){ return $this->belongsTo(self::class, 'parent_activity_id'); }
    public function contributions(){ return $this->hasMany(self::class, 'parent_activity_id'); }
    public function strategicObjective(){ return $this->belongsTo(StrategicObjective::class); }
    public function department(){ return $this->belongsTo(Department::class); }
    public function staffKpis(){ return $this->hasMany(StaffKpi::class); }
    /** Set on organizational deliverables; departmental ones follow the deliverable they contribute to. */
    public function objective(): ?StrategicObjective { return $this->strategicObjective ?? $this->parent?->strategicObjective; }
    public function label(): string { return trim(($this->activity_code ? $this->activity_code.' ' : '').$this->title); }
    /** Deliverables a KPI can be linked to: in an approved organizational or departmental plan. */
    public function scopeLinkable($query)
    {
        return $query->where('status', '!=', 'cancelled')->whereHas('workplan', fn ($plan) => $plan->whereIn('level', ['organization', 'department'])->whereIn('status', Workplan::RUNNING));
    }
    public function workplan(){ return $this->belongsTo(Workplan::class); }
    public function milestone(){ return $this->belongsTo(Milestone::class); }
    public function indicators(){ return $this->belongsToMany(Indicator::class)->withPivot('contribution_type')->withTimestamps(); }
    public function tasks(){ return $this->hasMany(Task::class); }
    public function project(){ return $this->belongsTo(Project::class); }
    public function programme(){ return $this->belongsTo(Programme::class); }
    public function budgetLines(){ return $this->hasMany(BudgetLine::class)->orderBy('code')->orderBy('id'); }
    public function responsible(){ return $this->belongsTo(User::class, 'responsible_user_id'); }
}
