<?php

namespace App\Http\Controllers\Admin\Procurement;

use App\Http\Controllers\Controller;
use App\Models\ProcurementEvaluation;
use App\Models\ProcurementEvaluator;
use App\Models\PurchaseRequest;
use App\Services\AuditService;
use App\Services\Finance\AuthorizationService;
use App\Services\NotificationDispatcher;
use App\Services\Procurement\EvaluationReport;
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

        if ($new) {
            // The report waits for the new evaluators too.
            $evaluation->update(['report_ready_at' => null]);
        }
        foreach ($evaluation->evaluators()->with('user')->whereIn('user_id', $new)->get() as $evaluator) {
            $notifications->notify(
                $evaluator->user,
                'procurement_evaluation',
                'You are invited to evaluate quotations',
                "{$evaluation->title} ({$purchaseRequest->request_number})".($evaluation->due_date ? ' - due '.$evaluation->due_date->format('d M Y') : '').'. Score the quotations, then sign and submit.',
                route('staff.evaluations.show', $evaluator),
                ['procurement_evaluation_id' => $evaluation->id]
            );
        }

        return back()->with('success', count($new) ? count($new).' evaluator(s) invited and notified.' : 'Those staff were already invited.');
    }

    public function removeEvaluator(ProcurementEvaluator $evaluator, EvaluationReport $report)
    {
        if ($evaluator->hasSubmitted()) {
            return back()->with('error', 'This evaluator has already submitted their scores.');
        }
        if (! (in_array($evaluator->evaluation->status, ['draft', 'open'], true))) {
            return back()->with('error', 'The evaluation is closed.');
        }
        $evaluator->delete();
        $report->announceWhenReady($evaluator->evaluation);

        return back()->with('success', 'Evaluator removed.');
    }

    public function close(PurchaseRequest $purchaseRequest, EvaluationReport $report)
    {
        $evaluation = $purchaseRequest->evaluation;
        if (! ($evaluation && $evaluation->isOpen())) {
            return back()->with('error', 'Only an open evaluation can be closed.');
        }
        $evaluation->update(['status' => 'closed', 'closed_at' => now()]);
        $report->announceWhenReady($evaluation);

        return back()->with('success', 'Evaluation closed. Unsubmitted score sheets are no longer accepted.');
    }

    /**
     * Award to one quotation; the others are marked not selected. Committee scoring is
     * optional, but once a committee is scoring the evaluation must be closed first
     * (administrators can award straight away).
     */
    public function award(Request $request, PurchaseRequest $purchaseRequest, AuditService $audit, EvaluationReport $report)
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
        $quotation = $purchaseRequest->quotations()->findOrFail($data['quotation_id']);
        if ($refusal = $purchaseRequest->commitmentRefusal($quotation->total_amount, $quotation->currency)) {
            return back()->with('error', $refusal);
        }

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
        $report->announceWhenReady($evaluation);
        $audit->log('procurement_evaluations', $action, $evaluation, [], $evaluation->fresh()->toArray());

        return back()->with('success', 'Contract awarded. You can now prepare the contract document and raise the purchase order.'
            .($moved ? " Contract {$contract->contract_number} was withdrawn".($contract->sent_at ? ': tell the first supplier not to sign it.' : '.') : ''));
    }

    /** The price is above what the Executive Director authorized: ask again for the higher amount. */
    public function renewAuthorization(Request $request, PurchaseRequest $purchaseRequest, AuthorizationService $authorization)
    {
        $data = $request->validate([
            'quotation_id' => ['required', Rule::exists('quotations', 'id')->where('purchase_request_id', $purchaseRequest->id)],
            'reason' => ['required', 'string', 'max:2000'],
        ]);
        $quotation = $purchaseRequest->quotations()->findOrFail($data['quotation_id']);
        if ($quotation->currency !== $purchaseRequest->authorized_currency) {
            return back()->with('error', 'The quotation is in another currency. Raise a new purchase request in that currency.');
        }
        $authorization->renew($purchaseRequest, $request->user(), (string) $quotation->total_amount, $data['reason']);

        return back()->with('success', 'Sent to the Accountant, the Head of Finance and the Executive Director with the new amount.');
    }

    /** Full procurement process report: request to payment. */
    public function report(Request $request, PurchaseRequest $purchaseRequest, EvaluationReport $report)
    {
        $data = $report->data($purchaseRequest);

        if ($request->query('format') === 'pdf') {
            return Pdf::loadView('admin.procurement.report-pdf', $data)
                ->setPaper('a4', 'landscape')
                ->download('procurement-report-'.$purchaseRequest->request_number.'.pdf');
        }

        return view('admin.procurement.report', $data);
    }

    /** Evaluation report (PDF): quotations, scores if a committee scored, the award and the evaluators' signatures. */
    public function evaluationReport(PurchaseRequest $purchaseRequest, EvaluationReport $report)
    {
        if ($purchaseRequest->quotations()->doesntExist()) {
            return back()->with('error', 'Record at least one quotation before generating the evaluation report.');
        }

        return $report->download($purchaseRequest);
    }
}
