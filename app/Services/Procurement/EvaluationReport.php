<?php

namespace App\Services\Procurement;

use App\Models\ProcurementEvaluation;
use App\Models\PurchaseRequest;
use App\Services\NotificationDispatcher;
use Barryvdh\DomPDF\Facade\Pdf;

/** The branded evaluation report: quotations, scores, award and the evaluators' signatures. */
class EvaluationReport
{
    public function __construct(private EvaluationResults $results, private NotificationDispatcher $notifications) {}

    /** Everything the evaluation and process reports print. */
    public function data(PurchaseRequest $purchaseRequest): array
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
            'results' => $purchaseRequest->evaluation ? $this->results->for($purchaseRequest->evaluation) : null,
            'generatedAt' => now(),
        ];
    }

    public function download(PurchaseRequest $purchaseRequest)
    {
        $pdf = Pdf::loadView('admin.procurement.evaluation-report-pdf', $this->data($purchaseRequest))->setPaper('a4', 'landscape');
        $pdf->render();
        $dompdf = $pdf->getDomPDF();
        $font = $dompdf->getFontMetrics()->getFont('DejaVu Sans');
        $dompdf->getCanvas()->page_text(745, 571, 'Page {PAGE_NUM} of {PAGE_COUNT}', $font, 7, [0.4, 0.44, 0.52]);

        return $pdf->download('evaluation-report-'.$purchaseRequest->request_number.'.pdf');
    }

    /**
     * Announce the report once: when every invited evaluator has submitted and signed, or
     * when scoring has ended and those who submitted have all signed.
     */
    public function announceWhenReady(ProcurementEvaluation $evaluation): bool
    {
        $evaluation = $evaluation->fresh(['evaluators.user', 'creator', 'purchaseRequest']);
        $submitted = $evaluation->evaluators->filter->hasSubmitted();
        $ended = in_array($evaluation->status, ['closed', 'awarded'], true);
        if ($evaluation->report_ready_at || $submitted->isEmpty()
            || ! $submitted->every->hasSigned()
            || (! $ended && $submitted->count() < $evaluation->evaluators->count())) {
            return false;
        }

        $evaluation->update(['report_ready_at' => now()]);
        $title = 'Evaluation report ready: '.$evaluation->purchaseRequest->request_number;
        $message = "{$evaluation->title}: signed by {$submitted->count()} of {$evaluation->evaluators->count()} evaluator(s).";
        $data = ['procurement_evaluation_id' => $evaluation->id];

        if ($evaluation->creator) {
            $this->notifications->notify($evaluation->creator, 'procurement_evaluation_report', $title, $message.' Download it in step 5, then award the contract.',
                route('admin.procurement.quotations.index', $evaluation->purchaseRequest), $data);
        }
        foreach ($submitted->where('user_id', '!=', $evaluation->created_by) as $evaluator) {
            if ($evaluator->user) {
                $this->notifications->notify($evaluator->user, 'procurement_evaluation_report', $title, $message, route('staff.evaluations.show', $evaluator), $data);
            }
        }

        return true;
    }
}
