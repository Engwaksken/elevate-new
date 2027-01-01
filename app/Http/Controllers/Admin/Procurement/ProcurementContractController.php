<?php

namespace App\Http\Controllers\Admin\Procurement;

use App\Http\Controllers\Controller;
use App\Models\ProcurementContract;
use App\Models\PurchaseRequest;
use App\Services\AuditService;
use App\Services\Finance\FinanceNumbers;
use App\Services\Procurement\SupplierMailer;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/** Contract with the awarded supplier: prepare, print, email for signing and keep the signed copy. */
class ProcurementContractController extends Controller
{
    public function __construct(private AuditService $audit) {}

    public function save(Request $request, PurchaseRequest $purchaseRequest, FinanceNumbers $numbers)
    {
        $evaluation = $purchaseRequest->evaluation;
        if ($evaluation?->status !== 'awarded') {
            return back()->with('error', 'Award the contract before preparing the document.');
        }
        if ($refusal = $purchaseRequest->commitmentRefusal($evaluation->awardedQuotation?->total_amount, $evaluation->awardedQuotation?->currency)) {
            return back()->with('error', $refusal);
        }
        $contract = $purchaseRequest->contract;
        if ($contract?->isSigned()) {
            return back()->with('error', 'A signed contract cannot be changed.');
        }

        $data = $request->validate([
            'contract_date' => ['required', 'date'],
            'delivery_date' => ['required', 'date', 'after_or_equal:contract_date'],
            'delivery_place' => ['required', 'string', 'max:255'],
            'payment_terms' => ['required', 'string', 'max:2000'],
            'terms' => ['required', 'string', 'max:15000'],
            'signatory_name' => ['required', 'string', 'max:190'],
            'signatory_title' => ['nullable', 'string', 'max:190'],
        ]);

        $wasSent = (bool) $contract?->sent_at;
        $contract ??= new ProcurementContract([
            'contract_number' => $numbers->contract(), 'purchase_request_id' => $purchaseRequest->id, 'created_by' => $request->user()->id,
        ]);
        // The supplier has not seen the new text, so a changed contract has to be sent again.
        $contract->fill($data + ['quotation_id' => $evaluation->awarded_quotation_id, 'sent_at' => null, 'sent_to' => null])->save();
        $this->audit->log('procurement_contracts', 'saved', $contract, [], $contract->toArray());

        return back()->with('success', "Contract {$contract->contract_number} saved.".($wasSent ? ' Send it to the supplier again so they sign this version.' : ' Download it or send it to the supplier.'));
    }

    public function pdf(ProcurementContract $contract)
    {
        return $this->document($contract)->download("Contract-{$contract->contract_number}.pdf");
    }

    public function send(Request $request, ProcurementContract $contract, SupplierMailer $mailer)
    {
        if ($contract->isSigned()) {
            return back()->with('error', 'This contract is already signed.');
        }
        if ($refusal = $this->refusal($contract)) {
            return back()->with('error', $refusal);
        }
        $email = $request->validate(['supplier_email' => ['required', 'email', 'max:190']])['supplier_email'];
        $supplier = $contract->quotation->supplier;

        $sent = $mailer->send($supplier, $email, $request->user(), "Contract {$contract->contract_number}", [
            config('organisation.name')." has awarded {$supplier->name} the contract for request {$contract->purchaseRequest->request_number}. The contract is attached.",
            'Please read it, sign and stamp it, and reply to this email with a scanned copy.',
            'If anything in it is not correct, tell us before you sign.',
        ], fn () => $this->document($contract)->output(), "Contract-{$contract->contract_number}.pdf");

        if (! $sent) {
            return back()->with('error', "The contract could not be emailed to {$email} (check Platform Configuration → Email). Try again, or download the PDF.");
        }
        $contract->update(['sent_at' => now(), 'sent_to' => $email]);
        $this->audit->log('procurement_contracts', 'sent_to_supplier', $contract, [], $contract->only(['contract_number', 'sent_to']));

        return back()->with('success', "Contract {$contract->contract_number} sent to {$supplier->name} at {$email}.");
    }

    /** Keep the signed copy; the contract and the award are locked from here on. */
    public function signed(Request $request, ProcurementContract $contract)
    {
        if ($contract->isSigned()) {
            return back()->with('error', 'The signed copy is already on file.');
        }
        if ($refusal = $this->refusal($contract)) {
            return back()->with('error', $refusal);
        }
        $data = $request->validate([
            'signed_on' => ['required', 'date', 'before_or_equal:today'],
            'signed_document' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
        ]);
        $contract->update(['signed_on' => $data['signed_on'], 'signed_document_path' => $request->file('signed_document')->store('procurement/contracts', 'local')]);
        $this->audit->log('procurement_contracts', 'signed', $contract, [], $contract->only(['contract_number', 'signed_on']));

        return back()->with('success', "Signed copy of {$contract->contract_number} saved.");
    }

    public function signedCopy(ProcurementContract $contract)
    {
        abort_unless($contract->isSigned() && Storage::disk('local')->exists($contract->signed_document_path), 404);

        return Storage::disk('local')->download($contract->signed_document_path, "Signed-{$contract->contract_number}.".pathinfo($contract->signed_document_path, PATHINFO_EXTENSION));
    }

    private function refusal(ProcurementContract $contract): ?string
    {
        return $contract->purchaseRequest->commitmentRefusal($contract->quotation?->total_amount, $contract->quotation?->currency);
    }

    private function document(ProcurementContract $contract)
    {
        return Pdf::loadView('admin.procurement.contract-pdf', ['contract' => $contract->loadMissing('quotation.supplier', 'purchaseRequest.items')])->setPaper('a4');
    }
}
