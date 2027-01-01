<?php

namespace App\Http\Controllers\Admin\Procurement;

use App\Http\Controllers\Concerns\ExportsTables;
use App\Http\Controllers\Controller;
use App\Models\ProcurementEvaluator;
use App\Models\PurchaseRequest;
use App\Models\Quotation;
use App\Models\QuotationRequest;
use App\Models\Supplier;
use App\Models\User;
use App\Services\AuditService;
use App\Services\Procurement\EvaluationResults;
use App\Services\Procurement\QuotationRequestSender;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Sourcing page of one purchase request: quotations from pre-qualified
 * suppliers, the evaluation form and committee, results and the award.
 */
class QuotationController extends Controller
{
    use ExportsTables;

    public function index(Request $request, PurchaseRequest $purchaseRequest, EvaluationResults $results)
    {
        if ($format = $this->exportFormat($request)) {
            return $this->exportTable($format, 'Quotations - '.$purchaseRequest->request_number, $purchaseRequest->quotations()->with('supplier')->latest(), [
                'Supplier' => 'supplier.name',
                'Quotation No.' => 'quotation_number',
                'Date' => 'quotation_date',
                'Valid Until' => 'valid_until',
                'Subtotal' => fn ($q) => number_format((float) $q->subtotal, 2),
                'Tax' => fn ($q) => number_format((float) $q->tax_amount, 2),
                'Total' => fn ($q) => number_format((float) $q->total_amount, 2),
                'Currency' => 'currency',
                'Status' => fn ($q) => str_replace('_', ' ', (string) $q->status),
            ], ['Purchase Request' => $purchaseRequest->request_number]);
        }

        $purchaseRequest->load(['quotations.supplier', 'quotationRequests.supplier', 'items', 'requester:id,name', 'evaluation.criteria', 'evaluation.evaluators.user:id,name,email', 'purchaseOrders', 'contract']);
        $evaluation = $purchaseRequest->evaluation;

        return view('admin.procurement.quotations.index', [
            'purchaseRequest' => $purchaseRequest,
            'evaluation' => $evaluation,
            'results' => $evaluation ? $results->for($evaluation) : null,
            'defaultCriteria' => EvaluationResults::DEFAULT_CRITERIA,
            'suppliers' => Supplier::prequalified()->orderBy('name')->get(),
            'supplierTotal' => Supplier::count(),
            'staff' => User::where('user_type', 'staff')->where('status', 'active')->orderBy('name')->get(['id', 'name', 'email']),
        ]);
    }

    /** Email a request for quotation to the chosen pre-qualified suppliers, each on their own. */
    public function requestQuotations(Request $request, PurchaseRequest $purchaseRequest, QuotationRequestSender $sender)
    {
        if (! $purchaseRequest->canBeSourced()) {
            return back()->with('error', $purchaseRequest->usesAuthorization()
                ? 'The Executive Director must authorize this request before suppliers are asked to quote.'
                : 'The purchase request must be approved before suppliers are asked to quote.');
        }
        if ($purchaseRequest->evaluation && ! $purchaseRequest->evaluation->isEditable()) {
            return back()->with('error', 'The evaluation has started: no more quotations can be requested.');
        }

        // Only the chosen suppliers' emails matter; a bad address saved for another supplier must not block this.
        $request->merge(['emails' => array_intersect_key((array) $request->input('emails'), array_flip(array_filter((array) $request->input('supplier_ids'), 'is_scalar')))]);
        $data = $request->validate([
            'supplier_ids' => ['required', 'array', 'min:1', 'max:15'],
            'supplier_ids.*' => ['integer', 'distinct', Rule::in(Supplier::prequalified()->pluck('id')->all())],
            'emails' => ['nullable', 'array'],
            'emails.*' => ['nullable', 'email', 'max:190'],
            'due_date' => ['required', 'date', 'after_or_equal:today'],
            'message' => ['nullable', 'string', 'max:2000'],
            'rfq_files' => ['nullable', 'array', 'max:'.QuotationRequest::MAX_FILES],
            'rfq_files.*' => ['file', 'mimes:pdf,doc,docx,xls,xlsx,jpg,jpeg,png', 'max:10240'],
            'with_form' => ['nullable', 'boolean'],
        ], [
            'rfq_files.max' => 'Attach up to '.QuotationRequest::MAX_FILES.' RFQ files.',
            'rfq_files.*.mimes' => 'Attach PDF, Word, Excel or image files only.',
            'rfq_files.*.max' => 'Each RFQ file must be 10 MB or smaller.',
            'rfq_files.*.uploaded' => 'An RFQ file failed to upload. It may be larger than the server allows.',
            'supplier_ids.required' => 'Choose at least one supplier.', 'supplier_ids.*.in' => 'Choose pre-qualified suppliers only.', 'emails.*.email' => 'One of the chosen suppliers has an email address that is not valid.']);

        $suppliers = Supplier::whereKey($data['supplier_ids'])->orderBy('name')->get();
        $emails = $suppliers->mapWithKeys(fn ($s) => [$s->id => ($data['emails'][$s->id] ?? null) ?: $s->email]);
        if ($missing = $suppliers->filter(fn ($s) => ! $emails[$s->id])->pluck('name')->implode(', ')) {
            throw ValidationException::withMessages(['emails' => "Enter an email address for {$missing}."]);
        }

        $files = collect($request->file('rfq_files', []));
        if ($files->sum(fn ($f) => $f->getSize()) > QuotationRequest::MAX_TOTAL_MB * 1024 * 1024) {
            throw ValidationException::withMessages(['rfq_files' => 'The RFQ files add up to more than '.QuotationRequest::MAX_TOTAL_MB.' MB, which is too large to email.']);
        }
        $documents = $files->map(fn ($f) => ['path' => $f->store('procurement/rfqs', 'local'), 'name' => mb_substr($f->getClientOriginalName(), -180)])->values()->all();
        $replaced = $purchaseRequest->quotationRequests()->get()->flatMap(fn ($rfq) => array_column($rfq->documents ?? [], 'path'))->all();

        [$sent, $failed] = $suppliers->partition(fn ($s) => $sender->send($purchaseRequest, $s, $emails[$s->id], Carbon::parse($data['due_date']), $data['message'] ?? null, $request->user(), $documents, $request->boolean('with_form')));
        $sender->prune($purchaseRequest, [...$replaced, ...array_column($documents, 'path')]);

        if ($sent->isNotEmpty() && $purchaseRequest->status !== 'sourcing') {
            $purchaseRequest->update(['status' => 'sourcing']);
        }

        $response = back();
        if ($sent->isNotEmpty()) {
            $response->with('success', 'Quotation request sent to '.$sent->pluck('name')->implode(', ').'. Replies come to your email; record each quotation here.');
        }
        if ($failed->isNotEmpty()) {
            $response->with('error', 'The request could not be emailed to '.$failed->pluck('name')->implode(', ').' (check Platform Configuration → Email).');
        }

        return $response;
    }

    /** Withdraw a request from one supplier. It stays on the page and in the report as cancelled. */
    public function cancelRequest(Request $request, QuotationRequest $quotationRequest, QuotationRequestSender $sender)
    {
        $data = $request->validate(['cancel_reason' => ['nullable', 'string', 'max:500'], 'notify' => ['nullable', 'boolean']]);
        $name = $quotationRequest->supplier->name;
        if ($quotationRequest->isCancelled()) {
            return back()->with('error', "The request to {$name} is already cancelled.");
        }
        if ($quotationRequest->hasQuotation()) {
            return back()->with('error', "{$name} has already sent a quotation, so the request cannot be cancelled.");
        }

        $notify = $request->boolean('notify');
        $sent = $sender->cancel($quotationRequest, $data['cancel_reason'] ?? null, $notify, $request->user());

        return back()->with('success', "Quotation request to {$name} cancelled.".($notify && $sent ? ' The supplier was told by email.' : ''))
            ->with('error', $sent ? null : "The cancellation could not be emailed to {$name}. Please tell them yourself.");
    }

    /** Remove a request made by mistake. Once the contract is awarded the record is kept. */
    public function destroyRequest(QuotationRequest $quotationRequest, AuditService $audit, QuotationRequestSender $sender)
    {
        $name = $quotationRequest->supplier->name;
        $purchaseRequest = $quotationRequest->purchaseRequest;
        if ($quotationRequest->hasQuotation()) {
            return back()->with('error', "{$name} has already sent a quotation. Remove the quotation first if it was recorded by mistake.");
        }
        if ($purchaseRequest->evaluation?->status === 'awarded' || $purchaseRequest->purchaseOrders()->exists()) {
            return back()->with('error', 'The contract is awarded, so the record of who was asked to quote is kept.');
        }

        $audit->log('quotation_requests', 'deleted', $quotationRequest, $quotationRequest->only(['supplier_id', 'sent_to', 'sent_at', 'due_date', 'cancelled_at']), ['request_number' => $purchaseRequest->request_number, 'supplier' => $name]);
        $quotationRequest->delete();
        $sender->prune($purchaseRequest, array_column($quotationRequest->documents ?? [], 'path'));

        return back()->with('success', "Quotation request to {$name} deleted.");
    }

    /** An RFQ file that was attached to the request. */
    public function requestDocument(QuotationRequest $quotationRequest, int $file)
    {
        $document = $quotationRequest->documents[$file] ?? null;
        abort_unless($document && Storage::disk('local')->exists($document['path']), 404, 'This file is not attached to the request.');

        return Storage::disk('local')->download($document['path'], str_replace(['/', '\\'], '-', $document['name']));
    }

    public function store(Request $request, PurchaseRequest $purchaseRequest)
    {
        if ($purchaseRequest->usesAuthorization() && ! $purchaseRequest->canBeSourced()) {
            return back()->with('error', 'The Executive Director must authorize this request before quotations are recorded.');
        }
        if ($purchaseRequest->evaluation && ! $purchaseRequest->evaluation->isEditable()) {
            return back()->with('error', 'The evaluation has started: quotations can no longer be added.');
        }

        $data = $request->validate([
            'supplier_id' => ['required', Rule::in(Supplier::prequalified()->pluck('id')->all())],
            'quotation_number' => ['nullable', 'string', 'max:100'],
            'quotation_date' => ['nullable', 'date'],
            'valid_until' => ['nullable', 'date', 'after_or_equal:quotation_date'],
            'subtotal' => ['required', 'numeric', 'min:0'],
            'tax_amount' => ['nullable', 'numeric', 'min:0'],
            'total_amount' => ['required', 'numeric', 'min:0'],
            'currency' => ['required', 'string', 'size:3'],
            'documents' => ['nullable', 'array', 'max:'.Quotation::MAX_FILES],
            'documents.*' => ['file', 'mimes:pdf,doc,docx,xls,xlsx,jpg,jpeg,png', 'max:10240'],
        ], [
            'documents.max' => 'Attach up to '.Quotation::MAX_FILES.' files.',
            'documents.*.mimes' => 'Attach PDF, Word, Excel or image files only.',
            'documents.*.max' => 'Each file must be 10 MB or smaller.',
            'documents.*.uploaded' => 'A file failed to upload. It may be larger than the server allows.',
            'supplier_id.in' => 'Choose a pre-qualified supplier (approved and not expired).']);

        $data['documents'] = collect($request->file('documents', []))
            ->map(fn ($file) => ['path' => $file->store('procurement/quotations', 'local'), 'name' => mb_substr($file->getClientOriginalName(), -180)])
            ->values()->all() ?: null;
        $data['currency'] = strtoupper($data['currency']);
        $data['tax_amount'] = $data['tax_amount'] ?? 0;

        $purchaseRequest->quotations()->create($data);
        if (in_array($purchaseRequest->status, ['approved', 'procurement_review'], true)) {
            $purchaseRequest->update(['status' => 'sourcing']);
        }

        return back()->with('success', 'Quotation recorded.');
    }

    public function destroy(Quotation $quotation)
    {
        $evaluation = $quotation->purchaseRequest->evaluation;
        if ($evaluation && ! $evaluation->isEditable()) {
            return back()->with('error', 'The evaluation has started: quotations can no longer be removed.');
        }

        Storage::disk('local')->delete(array_column($quotation->files(), 'path'));
        $quotation->delete();

        return back()->with('success', 'Quotation removed.');
    }

    /** One of the supplier's quotation files: procurement staff, or an evaluator invited to score it. */
    public function document(Request $request, Quotation $quotation, int $file = 0)
    {
        $user = $request->user();
        $evaluation = $quotation->purchaseRequest->evaluation;
        $invited = $evaluation && ProcurementEvaluator::where('procurement_evaluation_id', $evaluation->id)->where('user_id', $user->id)->exists();

        abort_unless($user->hasPermission('procurement.view') || $invited, 403);
        $document = $quotation->files()[$file] ?? null;
        abort_unless($document && Storage::disk('local')->exists($document['path']), 404, 'This document is not attached to the quotation.');

        return Storage::disk('local')->download($document['path'], str($quotation->supplier?->name ?? 'supplier')->slug().'-'.str_replace(['/', '\\'], '-', $document['name']));
    }
}
