<?php

namespace App\Services;

use App\Models\Department;
use App\Models\FundingSource;
use App\Models\PurchaseRequest;
use App\Models\User;
use App\Services\Finance\AuthorizationPolicy;
use App\Services\Finance\AuthorizationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Creates purchase requests (header + line items) for both the procurement
 * admin page and the staff self-service page, so the rules live in one place.
 */
class PurchaseRequestService
{
    public function __construct(private PurchaseRequestNumberService $numbers) {}

    /**
     * Validation rules shared by every create form. Department and funding
     * source must be active entries from their managed lists; an existing
     * request may keep the (possibly older, free-text) value it already has.
     */
    public static function attributes(): array
    {
        return ['items.*.item_name'=>'item or service','items.*.specification'=>'specification','items.*.quantity'=>'quantity','items.*.unit'=>'unit','items.*.estimated_unit_cost'=>'unit cost','required_date'=>'needed by date','programme_id'=>'programme','project_id'=>'project','budget_line_id'=>'budget line'];
    }

    public static function rules(?PurchaseRequest $existing = null): array
    {
        return [
            'procurement_plan_id'=>['nullable','exists:procurement_plans,id'],
            'programme_id'=>['nullable','exists:programmes,id'],
            'project_id'=>['nullable','exists:projects,id'],
            'workplan_id'=>['nullable','exists:workplans,id'],
            'activity_id'=>['nullable','exists:activities,id'],
            'budget_line_id'=>['nullable','exists:budget_lines,id'],
            'department'=>Department::nameRules($existing?->department),
            'required_date'=>['nullable','date'],
            'funding_source'=>FundingSource::nameRules($existing?->funding_source),
            'justification'=>['nullable','string'],
            'currency'=>['nullable','string','size:3'],
            'items'=>['required','array','min:1'],
            'items.*.item_name'=>['required','string','max:190'],
            'items.*.specification'=>['nullable','string'],
            'items.*.quantity'=>['required','numeric','min:0.01'],
            'items.*.unit'=>['nullable','string','max:50'],
            'items.*.estimated_unit_cost'=>['nullable','numeric','min:0'],
            'items.*.is_asset'=>['nullable','boolean'],
        ];
    }

    public function create(array $data, int $requesterId, string $status = 'draft'): PurchaseRequest
    {
        // Under authorization the request is submitted once its items are in, so the history starts with the real total.
        if ($status === 'submitted' && app(AuthorizationPolicy::class)->enabled()) {
            return DB::transaction(function () use ($data, $requesterId) {
                $purchaseRequest = $this->create($data, $requesterId);

                return $this->submit($purchaseRequest, User::findOrFail($requesterId));
            });
        }

        return DB::transaction(function () use ($data, $requesterId, $status) {
            $purchaseRequest=PurchaseRequest::create([
                'request_number'=>$this->numbers->next(),
                'procurement_plan_id'=>$data['procurement_plan_id'] ?? null,
                'programme_id'=>$data['programme_id'] ?? null,
                'project_id'=>$data['project_id'] ?? null,
                'workplan_id'=>$data['workplan_id'] ?? null,
                // A budget line belongs to one activity: charge the request to it.
                'activity_id'=>($data['activity_id'] ?? null) ?: (isset($data['budget_line_id']) ? \App\Models\BudgetLine::whereKey($data['budget_line_id'])->value('activity_id') : null),
                'budget_line_id'=>$data['budget_line_id'] ?? null,
                'requester_user_id'=>$requesterId,
                'department'=>$data['department'] ?? null,
                'required_date'=>$data['required_date'] ?? null,
                'funding_source'=>$data['funding_source'] ?? null,
                'justification'=>$data['justification'] ?? null,
                'currency'=>strtoupper($data['currency'] ?? '') ?: 'UGX',
                'status'=>$status,
            ]);

            $this->addItems($purchaseRequest,$data['items']);

            return $purchaseRequest;
        });
    }

    /** Change a draft: what is needed, by when, how it is funded and the items. */
    public function update(PurchaseRequest $purchaseRequest, array $data): PurchaseRequest
    {
        return DB::transaction(function () use ($purchaseRequest, $data) {
            $purchaseRequest=PurchaseRequest::lockForUpdate()->findOrFail($purchaseRequest->id);
            if ($purchaseRequest->status!=='draft') {
                throw ValidationException::withMessages(['request'=>'Only draft requests can be changed.']);
            }
            $line=$data['budget_line_id'] ?? null;
            $purchaseRequest->fill([
                'programme_id'=>$data['programme_id'] ?? null, 'project_id'=>$data['project_id'] ?? null, 'budget_line_id'=>$line,
                'department'=>$data['department'] ?? null, 'required_date'=>$data['required_date'] ?? null, 'funding_source'=>$data['funding_source'] ?? null,
                'justification'=>$data['justification'] ?? null, 'currency'=>strtoupper($data['currency'] ?? '') ?: 'UGX',
            ]);
            if ($purchaseRequest->isDirty('budget_line_id') && $line) {
                $purchaseRequest->activity_id=\App\Models\BudgetLine::whereKey($line)->value('activity_id');
            }
            // The new items carry their own amount, so an amount from an earlier renewal no longer applies.
            $purchaseRequest->forceFill(['authorization_amount'=>null])->save();
            $purchaseRequest->items()->delete();
            $this->addItems($purchaseRequest,$data['items']);

            return $purchaseRequest->fresh();
        });
    }

    /** Send a draft for approval. When authorization is required it starts a new round of decisions. */
    public function submit(PurchaseRequest $purchaseRequest, User $user): PurchaseRequest
    {
        $authorization=app(AuthorizationService::class);
        $purchaseRequest=DB::transaction(function () use ($purchaseRequest, $authorization) {
            $purchaseRequest=PurchaseRequest::lockForUpdate()->findOrFail($purchaseRequest->id);
            if ($purchaseRequest->status!=='draft') {
                throw ValidationException::withMessages(['request'=>'Only draft requests can be submitted.']);
            }
            $purchaseRequest->forceFill(($purchaseRequest->usesAuthorization() ? $authorization->restarted($purchaseRequest) : [])+['status'=>'submitted'])->save();

            return $purchaseRequest;
        });
        $authorization->submitted($purchaseRequest,$user,'draft');

        return $purchaseRequest;
    }

    private function addItems(PurchaseRequest $purchaseRequest, array $items): void
    {
        $total=0;
        foreach($items as $item){
            $line=(float)$item['quantity']*(float)($item['estimated_unit_cost'] ?? 0);
            $purchaseRequest->items()->create([
                ...$item,
                'estimated_total'=>$line,
                'is_asset'=>(bool)($item['is_asset'] ?? false),
            ]);
            $total+=$line;
        }

        $purchaseRequest->update(['estimated_total'=>$total]);
    }
}
