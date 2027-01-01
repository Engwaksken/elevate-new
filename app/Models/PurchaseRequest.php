<?php
namespace App\Models;
use App\Models\Concerns\NeedsAuthorization;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
class PurchaseRequest extends Model
{
    use NeedsAuthorization;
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
        // Finance and the Executive Director decide the rest (App\Services\Finance\AuthorizationService).
        if($this->usesAuthorization()) return in_array($this->status,self::DEPARTMENT_STATUSES,true) && (int)$this->requester_user_id!==(int)$user->id;
        if(in_array($this->status,self::APPROVAL_STATUSES,true)) return true;
        if(! $user->isSuperAdmin()) return false;

        return $this->status==='draft'
            || ($this->status==='sourcing' && ! $this->approvals->contains(fn($a)=>$a->approval_stage==='final' && $a->decision==='approved'));
    }

    /** Statuses in which a department or procurement review can still be recorded, when authorization is required. */
    public const DEPARTMENT_STATUSES=['submitted','manager_approved','procurement_review'];

    public const STATUS_LABELS=['draft'=>'Draft','submitted'=>'Submitted','manager_approved'=>'Manager approved','procurement_review'=>'Procurement review','finance_reviewed'=>'Awaiting financial approval','finance_approved'=>'Finance approved','approved'=>'Approved','sourcing'=>'Sourcing','ordered'=>'Ordered','received'=>'Received','rejected'=>'Rejected'];

    public function statusLabel(): string
    {
        return match(true){
            $this->usesAuthorization() && $this->status==='finance_approved'=>'Awaiting authorization',
            $this->usesAuthorization() && $this->status==='approved'=>'Authorized',
            default=>self::STATUS_LABELS[$this->status] ?? ucfirst(str_replace('_',' ',(string)$this->status)),
        };
    }

    /** Suppliers can be asked to quote. Under authorization only once the Executive Director has authorized it. */
    public function canBeSourced(): bool
    {
        return $this->usesAuthorization()
            ? in_array($this->status,['approved','sourcing'],true) && $this->isAuthorized()
            : in_array($this->status,self::SOURCING_STATUSES,true);
    }

    /** Why the organisation cannot commit to this amount yet (contract, order or payment); null when it can. */
    public function commitmentRefusal(string|float|int|null $amount, ?string $currency): ?string
    {
        if(! $this->usesAuthorization()) return null;
        if(! $this->isAuthorized()) return $this->request_number.' needs the Executive Director\'s authorization first.';
        $currency=$currency ?: 'UGX';
        if($currency!==$this->authorized_currency) return "The Executive Director authorized {$this->authorized_currency}, not {$currency}. Raise a new request in that currency.";
        if(Money::minor((float)$amount)>Money::minor($this->authorized_amount)) return 'This is above the '.Money::show($this->authorized_amount,$this->authorized_currency).' the Executive Director authorized. Request a new authorization on the sourcing page.';
        return null;
    }

    public function authorizationKind(): string { return 'procurement'; }
    public function requesterId(): ?int { return $this->requester_user_id; }
    public function reference(): string { return (string)$this->request_number; }
    public function headline(): string { return (string)($this->justification ?: $this->items()->pluck('item_name')->take(3)->implode(', ')); }
    public function terms(): array { return [self::decimalText($this->authorization_amount ?? $this->estimated_total),$this->currency ?: 'UGX']; }
    public function reviewStatuses(): array { return self::DEPARTMENT_STATUSES; }
    public function authorizedStatus(): string { return $this->quotations()->exists() ? 'sourcing' : 'approved'; }
    public static function committedStatuses(): array { return ['approved','sourcing','ordered','received']; }
    public static function returnedStatus(): string { return 'draft'; }
    public function requesterUrl(): string { return route('staff.purchase-requests.show',$this); }
    public function financeUrl(): string { return route('admin.authorizations.purchase',$this); }
    protected function materialTerms(): array
    {
        return [(string)$this->justification,$this->budget_line_id,$this->activity_id,self::decimalText($this->estimated_total),
            $this->items()->orderBy('id')->get()->map(fn($i)=>[$i->item_name,(string)$i->specification,self::decimalText($i->quantity),self::decimalText($i->estimated_unit_cost)])->all()];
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
