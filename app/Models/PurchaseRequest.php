<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class PurchaseRequest extends Model
{
    protected $fillable=['request_number','procurement_plan_id','programme_id','project_id','workplan_id','activity_id','budget_line_id','requester_user_id','department','required_date','funding_source','justification','estimated_total','currency','status'];
    protected $casts=['required_date'=>'date','estimated_total'=>'decimal:2'];
    /** Statuses in which an approver can record a decision. */
    public const APPROVAL_STATUSES=['submitted','manager_approved','finance_approved','procurement_review'];

    /** Statuses in which suppliers can be asked to quote. */
    public const SOURCING_STATUSES=['approved','procurement_review','sourcing'];

    /**
     * Approvers decide on submitted requests. Administrators can also decide on a draft,
     * and on a request that went to sourcing without a final approval.
     */
    public function canBeDecidedBy(User $user): bool
    {
        if(! $user->hasPermission('procurement.approve')) return false;
        if(in_array($this->status,self::APPROVAL_STATUSES,true)) return true;
        if(! $user->isSuperAdmin()) return false;

        return $this->status==='draft'
            || ($this->status==='sourcing' && ! $this->approvals->contains(fn($a)=>$a->approval_stage==='final' && $a->decision==='approved'));
    }

    public function items(){ return $this->hasMany(PurchaseRequestItem::class); }
    public function approvals(){ return $this->hasMany(PurchaseRequestApproval::class); }
    public function quotations(){ return $this->hasMany(Quotation::class); }
    public function quotationRequests(){ return $this->hasMany(QuotationRequest::class); }
    public function contract(){ return $this->hasOne(ProcurementContract::class); }
    public function evaluation(){ return $this->hasOne(ProcurementEvaluation::class); }
    public function purchaseOrders(){ return $this->hasMany(PurchaseOrder::class); }
    public function activity(){ return $this->belongsTo(Activity::class); }
    public function budgetLine(){ return $this->belongsTo(BudgetLine::class); }
    public function programme(){ return $this->belongsTo(Programme::class); }
    public function project(){ return $this->belongsTo(Project::class); }
    public function requester(): \Illuminate\Database\Eloquent\Relations\BelongsTo { return $this->belongsTo(\App\Models\User::class, 'requester_user_id'); }
}
