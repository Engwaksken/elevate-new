<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\ProcurementEvaluator;
use App\Services\AuditService;
use App\Services\Procurement\EvaluationReport;
use App\Services\SignatureRequestService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Staff invited to an evaluation committee score each quotation against the
 * evaluation form. They can save a draft, then sign and submit once; submitted
 * score sheets are locked.
 */
class StaffEvaluationController extends Controller
{
    public function __construct(private SignatureRequestService $signatures, private EvaluationReport $report, private AuditService $audit) {}

    public function index(Request $request)
    {
        $invitations = ProcurementEvaluator::with(['evaluation.purchaseRequest:id,request_number,justification,currency,estimated_total'])
            ->where('user_id', $request->user()->id)
            ->latest('invited_at')
            ->get();

        return view('staff.evaluations.index', ['invitations' => $invitations]);
    }

    public function show(Request $request, ProcurementEvaluator $evaluator)
    {
        $this->authorise($request, $evaluator);
        $evaluator->load(['evaluation.criteria', 'evaluation.purchaseRequest.items', 'evaluation.purchaseRequest.quotations.supplier', 'scores']);

        return view('staff.evaluations.show', [
            'evaluator' => $evaluator,
            'evaluation' => $evaluator->evaluation,
            'pr' => $evaluator->evaluation->purchaseRequest,
            'scores' => $evaluator->scores->keyBy(fn ($s) => $s->quotation_id.'-'.$s->procurement_evaluation_criterion_id),
            'savedSignature' => $evaluator->hasSigned() ? null : $this->signatures->savedSignature($request->user()),
            'locked' => $evaluator->hasSubmitted() || ! $evaluator->evaluation->isOpen(),
        ]);
    }

    public function save(Request $request, ProcurementEvaluator $evaluator)
    {
        $this->authorise($request, $evaluator);
        $evaluation = $evaluator->evaluation->load(['criteria', 'purchaseRequest.quotations']);
        if ($evaluator->hasSubmitted()) {
            return back()->with('error', 'You have already submitted your scores.');
        }
        if (! ($evaluation->isOpen())) {
            return back()->with('error', 'This evaluation is closed.');
        }

        $submitting = $request->input('action') === 'submit';
        $quotationIds = $evaluation->purchaseRequest->quotations->pluck('id')->all();
        $criterionIds = $evaluation->criteria->pluck('id')->all();

        $data = $request->validate([
            'scores' => ['nullable', 'array'],
            'scores.*' => ['nullable', 'array'],
            'scores.*.*' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'notes' => ['nullable', 'array'],
            'notes.*' => ['nullable', 'array'],
            'notes.*.*' => ['nullable', 'string', 'max:1000'],
            'recommended_quotation_id' => ['nullable', 'integer', \Illuminate\Validation\Rule::in($quotationIds)],
            'comments' => ['nullable', 'string', 'max:5000'],
            'no_conflict_declared' => ['nullable', 'boolean'],
        ]);
        $signature = null;

        if ($submitting) {
            $errors = [];
            foreach ($quotationIds as $q) {
                foreach ($criterionIds as $c) {
                    if (! isset($data['scores'][$q][$c]) || $data['scores'][$q][$c] === '') {
                        $errors['scores'] = 'Score every quotation on every criterion before submitting.';
                    }
                }
            }
            if (! $request->boolean('no_conflict_declared')) {
                $errors['no_conflict_declared'] = 'Confirm that you have no conflict of interest with these suppliers.';
            }
            if (empty($data['recommended_quotation_id'])) {
                $errors['recommended_quotation_id'] = 'Choose the quotation you recommend.';
            }
            if ($errors) {
                throw ValidationException::withMessages($errors);
            }
            $signature = $this->signature($request);
        }

        DB::transaction(function () use ($evaluator, $data, $quotationIds, $criterionIds, $submitting, $request, $signature) {
            foreach ($quotationIds as $q) {
                foreach ($criterionIds as $c) {
                    $score = $data['scores'][$q][$c] ?? null;
                    $match = ['quotation_id' => $q, 'procurement_evaluation_criterion_id' => $c];
                    if ($score === null || $score === '') {
                        $evaluator->scores()->where($match)->delete();
                        continue;
                    }
                    $evaluator->scores()->updateOrCreate($match, ['score' => $score, 'comment' => $data['notes'][$q][$c] ?? null]);
                }
            }
            $evaluator->update([
                'recommended_quotation_id' => $data['recommended_quotation_id'] ?? null,
                'comments' => $data['comments'] ?? null,
                'no_conflict_declared' => $request->boolean('no_conflict_declared'),
                'submitted_at' => $submitting ? now() : null,
            ]);
            if ($signature) {
                $this->sign($evaluator, $signature);
            }
        });
        if ($submitting) {
            $this->report->announceWhenReady($evaluation);
        }

        return redirect()->route('staff.evaluations.show', $evaluator)
            ->with('success', $submitting ? 'Your scores were signed and submitted. Thank you.' : 'Draft saved. Submit when you have scored everything.');
    }

    /** Sign a score sheet that was submitted before signatures were asked for. */
    public function signSubmitted(Request $request, ProcurementEvaluator $evaluator)
    {
        $this->authorise($request, $evaluator);
        if (! $evaluator->hasSubmitted() || $evaluator->hasSigned()) {
            return back()->with('error', $evaluator->hasSigned() ? 'You have already signed.' : 'Submit your scores first.');
        }
        $this->sign($evaluator, $this->signature($request));
        $this->report->announceWhenReady($evaluator->evaluation);

        return back()->with('success', 'Signed. Thank you.');
    }

    /** The evaluation report, for evaluators who signed it, once it is ready. */
    public function report(Request $request, ProcurementEvaluator $evaluator)
    {
        $this->authorise($request, $evaluator);
        abort_unless($evaluator->hasSigned() && $evaluator->evaluation->report_ready_at, 403, 'The report is available once every evaluator has signed.');

        return $this->report->download($evaluator->evaluation->purchaseRequest);
    }

    private function signature(Request $request): string
    {
        $data = $request->validate([
            'signature' => ['nullable', 'string', 'max:1500000'],
            'signature_source' => ['nullable', 'in:saved,new'],
            'signature_consent' => ['accepted'],
        ], ['signature_consent.accepted' => 'Confirm that this is your own signature.']);
        $new = ($data['signature_source'] ?? 'new') === 'new';
        if ($new && blank($data['signature'] ?? null)) {
            throw ValidationException::withMessages(['signature' => 'Add your signature: upload a photo of it or draw it.']);
        }

        return $this->signatures->signatureToUse($request->user(), $new ? $data['signature'] : null, $request->boolean('remember_signature'));
    }

    private function sign(ProcurementEvaluator $evaluator, string $png): void
    {
        $path = 'procurement/signatures/'.$evaluator->id.'-'.Str::random(20).'.png';
        Storage::disk('local')->put($path, $png);
        $evaluator->update(['signature_path' => $path, 'signed_at' => now()]);
        $this->audit->log('procurement_evaluations', 'evaluator_signed', $evaluator->evaluation, [], ['evaluator_id' => $evaluator->id, 'user_id' => $evaluator->user_id, 'signature_sha256' => hash('sha256', $png)]);
    }

    private function authorise(Request $request, ProcurementEvaluator $evaluator): void
    {
        abort_unless((int) $evaluator->user_id === (int) $request->user()->id, 403, 'This score sheet belongs to another evaluator.');
    }
}
