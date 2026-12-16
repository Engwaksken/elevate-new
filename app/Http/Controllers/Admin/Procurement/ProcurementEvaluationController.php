<?php

namespace App\Http\Controllers\Admin\Procurement;

use App\Http\Controllers\Controller;
use App\Models\ProcurementEvaluation;
use App\Models\ProcurementEvaluator;
use App\Models\PurchaseRequest;
use App\Models\User;
use App\Services\AuditService;
use App\Services\NotificationDispatcher;
use App\Services\Procurement\EvaluationResults;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The procurement officer prepares the evaluation form (weighted criteria),
 * invites staff to score the quotations, closes the evaluation, awards the
 * contract and prints the full procurement process report.
 */
class ProcurementEvaluationController extends Controller
{
    /** Create or update the evaluation form while it is still a draft. */
    public function saveForm(Request $request, PurchaseRequest $purchaseRequest, AuditService $audit)
    {
        $evaluation = $purchaseRequest->evaluation;
        if ($evaluation && ! $evaluation->isEditable()) {
            return back()->with('error', 'The form is locked once evaluators are invited.');
        }

        $data = $request->validate([
            'title' => ['required', 'string', 'max:190'],
            'instructions' => ['nullable', 'string', 'max:5000'],
            'due_date' => ['nullable', 'date', 'after_or_equal:today'],
            'criteria' => ['required', 'array', 'min:1', 'max:15'],
            'criteria.*.name' => ['required', 'string', 'max:190'],
            'criteria.*.description' => ['nullable', 'string', 'max:500'],
            'criteria.*.weight' => ['required', 'numeric', 'min:1', 'max:100'],
        ]);

        $sum = round(collect($data['criteria'])->sum(fn ($c) => (float) $c['weight']), 2);
        if (abs($sum - 100) > 0.01) {
            throw ValidationException::withMessages(['criteria' => "The criteria weights must add up to 100 (they add up to {$sum})."]);
        }

        DB::transaction(function () use ($purchaseRequest, $data, &$evaluation, $request) {
            $evaluation = ProcurementEvaluation::updateOrCreate(
                ['purchase_request_id' => $purchaseRequest->id],
                ['title' => $data['title'], 'instructions' => $data['instructions'] ?? null, 'due_date' => $data['due_date'] ?? null]
                    + ($evaluation ? [] : ['created_by' => $request->user()->id, 'status' => 'draft'])
            );
            $evaluation->criteria()->delete();
            foreach (array_values($data['criteria']) as $position => $criterion) {
                $evaluation->criteria()->create($criterion + ['position' => $position]);
            }
        });

        $audit->log('procurement_evaluations', 'form_saved', $evaluation, [], $evaluation->load('criteria')->toArray());

        return back()->with('success', 'Evaluation form saved.');
    }

    /** Invite staff to evaluate; the first invitation opens the evaluation and locks the form. */
    public function invite(Request $request, PurchaseRequest $purchaseRequest, NotificationDispatcher $notifications)
    {
        $evaluation = $purchaseRequest->evaluation;
        if (! ($evaluation && in_array($evaluation->status, ['draft', 'open'], true))) {
            return back()->with('error', 'Prepare the evaluation form first.');
        }

        $data = $request->validate([
            'user_ids' => ['required', 'array', 'min:1'],
            'user_ids.*' => ['integer', Rule::exists('users', 'id')->where('user_type', 'staff')->where('status', 'active')],
        ]);

        if ($evaluation->criteria()->doesntExist()) {
            throw ValidationException::withMessages(['user_ids' => 'Add at least one criterion to the evaluation form.']);
        }
        if ($purchaseRequest->quotations()->count() < 1) {
            throw ValidationException::withMessages(['user_ids' => 'Record the quotations before inviting evaluators.']);
        }

        $already = $evaluation->evaluators()->pluck('user_id')->map(fn ($id) => (int) $id)->all();
        $new = array_values(array_diff(array_map('intval', $data['user_ids']), $already));

        foreach ($new as $userId) {
            $evaluation->evaluators()->create(['user_id' => $userId, 'invited_at' => now()]);
        }
        if ($evaluation->status === 'draft') {
            $evaluation->update(['status' => 'open', 'opened_at' => now()]);
        }

        $notifications->notifyMany(
            User::whereKey($new)->get(),
            'procurement_evaluation',
            'You are invited to evaluate quotations',
            "{$evaluation->title} ({$purchaseRequest->request_number})".($evaluation->due_date ? ' - due '.$evaluation->due_date->format('d M Y') : ''),
            route('staff.evaluations.index'),
            ['procurement_evaluation_id' => $evaluation->id]
        );

        return back()->with('success', count($new) ? count($new).' evaluator(s) invited and notified.' : 'Those staff were already invited.');
    }

    public function removeEvaluator(ProcurementEvaluator $evaluator)
    {
        if ($evaluator->hasSubmitted()) {
            return back()->with('error', 'This evaluator has already submitted their scores.');
        }
        if (! (in_array($evaluator->evaluation->status, ['draft', 'open'], true))) {
            return back()->with('error', 'The evaluation is closed.');
        }
        $evaluator->delete();

        return back()->with('success', 'Evaluator removed.');
    }

    public function close(PurchaseRequest $purchaseRequest)
    {
        $evaluation = $purchaseRequest->evaluation;
        if (! ($evaluation && $evaluation->isOpen())) {
            return back()->with('error', 'Only an open evaluation can be closed.');
        }
        $evaluation->update(['status' => 'closed', 'closed_at' => now()]);

        return back()->with('success', 'Evaluation closed. Unsubmitted score sheets are no longer accepted.');
    }

    /**
     * Award to one quotation; the others are marked not selected. Committee scoring is
     * optional, but once a committee is scoring the evaluation must be closed first
     * (administrators can award straight away).
     */
    public function award(Request $request, PurchaseRequest $purchaseRequest, AuditService $audit)
    {
        $evaluation = $purchaseRequest->evaluation;
        $scoring = (bool) $evaluation?->isOpen();
        if ($scoring && ! $request->user()->isSuperAdmin()) {
            return back()->with('error', 'Close the evaluation before awarding.');
        }
        if ($purchaseRequest->purchaseOrders()->exists()) {
            return back()->with('error', 'The purchase order has already been raised, so the award cannot change.');
        }

        $data = $request->validate([
            'quotation_id' => ['required', Rule::exists('quotations', 'id')->where('purchase_request_id', $purchaseRequest->id)],
            'award_justification' => ['required', 'string', 'max:5000'],
        ]);

        // A contract names the supplier: a signed one fixes the award, an unsigned one goes when the award moves.
        $contract = $purchaseRequest->contract;
        $moved = $contract && (int) $contract->quotation_id !== (int) $data['quotation_id'];
        if ($moved && $contract->isSigned()) {
            return back()->with('error', "Contract {$contract->contract_number} is signed, so the award cannot move to another supplier.");
        }

        DB::transaction(function () use ($purchaseRequest, &$evaluation, $data, $request, $contract, $moved) {
            if ($moved) {
                $contract->delete();
            }
            $evaluation ??= $purchaseRequest->evaluation()->create(['title' => 'Award without committee scoring', 'created_by' => $request->user()->id]);
            $purchaseRequest->quotations()->update(['status' => 'not_selected']);
            $purchaseRequest->quotations()->whereKey($data['quotation_id'])->update(['status' => 'selected']);
            $evaluation->update([
                'status' => 'awarded',
                'closed_at' => $evaluation->closed_at ?? now(),
                'awarded_quotation_id' => $data['quotation_id'],
                'award_justification' => $data['award_justification'],
                'awarded_by' => $request->user()->id,
                'awarded_at' => now(),
            ]);
        });

        $action = match (true) {
            $scoring => 'awarded_before_evaluation_closed',
            $evaluation->evaluators()->whereNotNull('submitted_at')->doesntExist() => 'awarded_without_scoring',
            default => 'awarded',
        };
        $audit->log('procurement_evaluations', $action, $evaluation, [], $evaluation->fresh()->toArray());

        return back()->with('success', 'Contract awarded. You can now prepare the contract document and raise the purchase order.'
            .($moved ? " Contract {$contract->contract_number} was withdrawn".($contract->sent_at ? ': tell the first supplier not to sign it.' : '.') : ''));
    }

    /** Full procurement process report: request to payment. */
    public function report(Request $request, PurchaseRequest $purchaseRequest, EvaluationResults $results)
    {
        $data = $this->reportData($purchaseRequest, $results);

        if ($request->query('format') === 'pdf') {
            return Pdf::loadView('admin.procurement.report-pdf', $data)
                ->setPaper('a4', 'landscape')
                ->download('procurement-report-'.$purchaseRequest->request_number.'.pdf');
        }

        return view('admin.procurement.report', $data);
    }

    /** Evaluation report (PDF): quotations, scores if a committee scored, and the award, ready to sign. */
    public function evaluationReport(PurchaseRequest $purchaseRequest, EvaluationResults $results)
    {
        if ($purchaseRequest->quotations()->doesntExist()) {
            return back()->with('error', 'Record at least one quotation before generating the evaluation report.');
        }

        return Pdf::loadView('admin.procurement.evaluation-report-pdf', $this->reportData($purchaseRequest, $results))
            ->setPaper('a4', 'landscape')
            ->download('evaluation-report-'.$purchaseRequest->request_number.'.pdf');
    }

    private function reportData(PurchaseRequest $purchaseRequest, EvaluationResults $results): array
    {
        $purchaseRequest->load([
            'items', 'requester:id,name', 'approvals.user:id,name', 'activity:id,title,activity_code', 'budgetLine',
            'programme:id,name', 'project:id,name',
            'quotations.supplier', 'quotationRequests.supplier:id,name', 'evaluation.criteria', 'evaluation.evaluators.user:id,name', 'evaluation.evaluators.recommendedQuotation.supplier:id,name',
            'contract', 'evaluation.awardedQuotation.supplier', 'evaluation.awarder:id,name', 'evaluation.creator:id,name',
            'purchaseOrders.supplier:id,name', 'purchaseOrders.receipts.receiver:id,name', 'purchaseOrders.receipts.items.orderItem',
            'purchaseOrders.vouchers.approver:id,name',
        ]);

        return [
            'pr' => $purchaseRequest,
            'evaluation' => $purchaseRequest->evaluation,
            'results' => $purchaseRequest->evaluation ? $results->for($purchaseRequest->evaluation) : null,
            'generatedAt' => now(),
        ];
    }
}
