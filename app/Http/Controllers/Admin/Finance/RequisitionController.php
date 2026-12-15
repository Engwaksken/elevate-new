<?php

namespace App\Http\Controllers\Admin\Finance;

use App\Http\Controllers\Controller;
use App\Models\FinanceRequisition;
use App\Services\AuditService;
use App\Services\Finance\BudgetBalance;
use App\Services\Finance\RequisitionService;
use App\Support\FinanceAccess;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Finance view of every requisition: approve or reject, then pay through a voucher. */
class RequisitionController extends Controller
{
    public function index(Request $request, BudgetBalance $balance)
    {
        $query = FinanceRequisition::with(['requester:id,name', 'activity:id,title,activity_code', 'budgetLine', 'items', 'reviewer:id,name', 'approver:id,name', 'vouchers', 'acknowledgements:id,finance_requisition_id,status,amount', 'conceptNote:id,reference_number'])->latest();

        if ($status = $request->get('status')) {
            $query->where('status', $status);
        }
        if ($type = $request->get('type')) {
            $query->where('type', $type);
        }
        if ($search = trim((string) $request->get('search'))) {
            $query->where(fn ($q) => $q->where('requisition_number', 'like', "%{$search}%")->orWhere('purpose', 'like', "%{$search}%")
                ->orWhere('payee_name', 'like', "%{$search}%")->orWhereHas('requester', fn ($u) => $u->where('name', 'like', "%{$search}%")));
        }

        $requisitions = $query->paginate((int) $request->get('per_page', 20))->withQueryString();

        return view('admin.finance.requisitions', [
            'requisitions' => $requisitions,
            'positions' => $balance->lines($requisitions->getCollection()->pluck('budgetLine')->filter()->unique('id')),
            'stats' => collect(FinanceRequisition::STATUSES)->mapWithKeys(fn ($s) => [$s => FinanceRequisition::where('status', $s)->count()]),
        ]);
    }

    public function decide(Request $request, FinanceRequisition $requisition, RequisitionService $service, AuditService $audit)
    {
        $data = $request->validate([
            'decision' => ['required', Rule::in(['approved', 'rejected'])],
            'review_notes' => ['nullable', 'string', 'max:2000'],
        ]);
        $old = $requisition->toArray();
        $service->decide($requisition, $request->user(), $data['decision'], $data['review_notes'] ?? null);
        $audit->log('finance_requisitions', $data['decision'], $requisition, $old, $requisition->fresh()->toArray());

        return back()->with('success', "Requisition {$requisition->requisition_number} {$data['decision']}.");
    }

    /** Finance can also raise a requisition on someone's behalf (e.g. a walk-in request). */
    public function store(Request $request, RequisitionService $service)
    {
        \App\Support\FinanceCodes::resolveOther($request);
        $data = $request->validate(RequisitionService::rules());
        $requisition = $service->create($data, $request->user(), true);

        return back()->with('success', "Requisition {$requisition->requisition_number} submitted for approval.");
    }

    /** Requisition form in the WITU layout, for the requester or finance. */
    public function pdf(Request $request, FinanceRequisition $requisition)
    {
        abort_unless((int) $requisition->requester_user_id === (int) $request->user()->id || FinanceAccess::canView($request->user()), 403);
        $requisition->load('items', 'requester:id,name', 'reviewer:id,name', 'approver:id,name', 'activity:id,title', 'budgetLine', 'conceptNote:id,reference_number,title');

        return \Barryvdh\DomPDF\Facade\Pdf::loadView('finance.documents.requisition', ['requisition' => $requisition])->setPaper('a4')
            ->download($requisition->requisition_number.'.pdf');
    }
}
