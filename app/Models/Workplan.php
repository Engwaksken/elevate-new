<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
class Workplan extends Model
{
    public const LEVELS=['organization'=>'Organizational work plan','department'=>'Departmental work plan','project'=>'Project work plan'];
    /** Approved plans: work goes on, and changes need approval (App\Services\Planning\PlanChangeService). */
    public const RUNNING=['approved','in_progress','on_hold'];
    protected $fillable=['level','department_id','programme_id','project_id','cohort_id','title','financial_year','period_type','start_date','end_date','responsible_user_id','description','source_file_path','source_file_name','status','progress_percent','created_by','approved_by','approved_at'];
    protected $casts=['start_date'=>'date','end_date'=>'date','approved_at'=>'datetime','progress_percent'=>'decimal:2'];

    protected $attributes=['level'=>'project'];

    public function department(): BelongsTo { return $this->belongsTo(Department::class); }
    public function isPlanning(): bool { return $this->level !== 'project'; }
    public function isRunning(): bool { return in_array($this->status, self::RUNNING, true); }
    public function milestones(): HasMany { return $this->hasMany(Milestone::class); }
    public function activities(): HasMany { return $this->hasMany(Activity::class); }
    public function approvals(): HasMany { return $this->hasMany(WorkplanApproval::class)->latest('acted_at'); }
    public function programme(): BelongsTo { return $this->belongsTo(Programme::class); }
    public function project(): BelongsTo { return $this->belongsTo(Project::class); }
    public function cohort(): BelongsTo { return $this->belongsTo(Cohort::class); }
    public function responsible(): BelongsTo { return $this->belongsTo(User::class, 'responsible_user_id'); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }
    public function approver(): BelongsTo { return $this->belongsTo(User::class, 'approved_by'); }

    public function canBeApproved(): bool
    {
        return in_array($this->status, ['submitted', 'under_review'], true);
    }
}
