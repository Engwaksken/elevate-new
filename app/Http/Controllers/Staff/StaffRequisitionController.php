<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\FinanceRequisition;
use App\Models\FinanceRequisitionItem;
use App\Services\Finance\RequisitionService;
use Illuminate\Http\Request;

/** "My Requisitions": staff request money against an activity budget line. */
class StaffRequisitionController extends Controller
{
    public function index(Request $request)
    {
        $mine = FinanceRequisition::where('requester_user_id', $request->user()->id);

        return view('staff.requisitions.index', [
            'requisitions' => (clone $mine)->with(['budgetLine.activity:id,title,activity_code', 'items', 'reviewer:id,name', 'approver:id,name', 'requester:id,name', 'acknowledgements', 'conceptNote:id,reference_number,title,location,start_date', 'activity:id,title'])->latest()->paginate(15),
            'stats' => [
                'draft' => (clone $mine)->where('status', 'draft')->count(),
                'submitted' => (clone $mine)->whereIn('status', ['submitted', 'reviewed'])->count(),
                'approved' => (clone $mine)->whereIn('status', ['approved', 'paid'])->count(),
                'rejected' => (clone $mine)->where('status', 'rejected')->count(),
            ],
        ]);
    }

    public function store(Request $request, RequisitionService $service)
    {
        \App\Support\FinanceCodes::resolveOther($request);
        $data = $request->validate(RequisitionService::rules() + ['submit_now' => ['nullable', 'boolean']]);
        $requisition = $service->create($data, $request->user(), false);

        if ($request->boolean('submit_now')) {
            try {
                $service->submit($requisition);
            } catch (\Illuminate\Validation\ValidationException $e) {
                return redirect()->route('staff.requisitions.index')
                    ->with('error', "Saved {$requisition->requisition_number} as a draft: ".collect($e->errors())->flatten()->first());
            }

            return redirect()->route('staff.requisitions.index')->with('success', "Requisition {$requisition->requisition_number} submitted for approval.");
        }

        return redirect()->route('staff.requisitions.index')->with('success', "Requisition {$requisition->requisition_number} saved as a draft.");
    }

    public function submit(Request $request, FinanceRequisition $requisition, RequisitionService $service)
    {
        $this->ensureOwnDraft($request, $requisition);
        $service->submit($requisition);

        return back()->with('success', "Requisition {$requisition->requisition_number} submitted for approval.");
    }

    public function destroy(Request $request, FinanceRequisition $requisition)
    {
        $this->ensureOwnDraft($request, $requisition);
        FinanceRequisitionItem::where('finance_requisition_id', $requisition->id)->delete();
        $requisition->delete();

        return back()->with('success', 'Draft requisition deleted.');
    }

    private function ensureOwnDraft(Request $request, FinanceRequisition $requisition): void
    {
        abort_unless($requisition->requester_user_id === $request->user()->id, 403);
        abort_unless($requisition->status === 'draft', 422, 'Only drafts can be changed.');
    }
}
