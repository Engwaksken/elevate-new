<?php

namespace App\Http\Controllers\Admin\Procurement;

use App\Http\Controllers\Concerns\ExportsTables;
use App\Http\Controllers\Controller;
use App\Models\ProcurementEvaluator;
use App\Models\PurchaseRequest;
use App\Models\Quotation;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Procurement\EvaluationResults;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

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

        $purchaseRequest->load(['quotations.supplier', 'items', 'requester:id,name', 'evaluation.criteria', 'evaluation.evaluators.user:id,name,email', 'purchaseOrders']);
        $evaluation = $purchaseRequest->evaluation;

        return view('admin.procurement.quotations.index', [
            'purchaseRequest' => $purchaseRequest,
            'evaluation' => $evaluation,
            'results' => $evaluation ? $results->for($evaluation) : null,
            'defaultCriteria' => EvaluationResults::DEFAULT_CRITERIA,
            'suppliers' => Supplier::prequalified()->orderBy('name')->get(),
            'staff' => User::where('user_type', 'staff')->where('status', 'active')->orderBy('name')->get(['id', 'name', 'email']),
        ]);
    }

    public function store(Request $request, PurchaseRequest $purchaseRequest)
    {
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
            'document' => ['nullable', 'file', 'mimes:pdf,doc,docx,xls,xlsx,jpg,jpeg,png', 'max:10240'],
        ], ['supplier_id.in' => 'Choose a pre-qualified supplier (approved and not expired).']);

        if ($request->hasFile('document')) {
            $data['document_path'] = $request->file('document')->store('procurement/quotations', 'local');
        }
        unset($data['document']);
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

        if ($quotation->document_path) {
            Storage::disk('local')->delete($quotation->document_path);
        }
        $quotation->delete();

        return back()->with('success', 'Quotation removed.');
    }

    /** The supplier's quotation file: procurement staff, or an evaluator invited to score it. */
    public function document(Request $request, Quotation $quotation)
    {
        $user = $request->user();
        $evaluation = $quotation->purchaseRequest->evaluation;
        $invited = $evaluation && ProcurementEvaluator::where('procurement_evaluation_id', $evaluation->id)->where('user_id', $user->id)->exists();

        abort_unless($user->hasPermission('procurement.view') || $invited, 403);
        abort_unless($quotation->document_path && Storage::disk('local')->exists($quotation->document_path), 404, 'No document was attached to this quotation.');

        $name = str($quotation->supplier?->name ?? 'quotation')->slug().'-'.($quotation->quotation_number ?: $quotation->id).'.'.pathinfo($quotation->document_path, PATHINFO_EXTENSION);

        return Storage::disk('local')->download($quotation->document_path, $name);
    }
}
