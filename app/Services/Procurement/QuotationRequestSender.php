<?php

namespace App\Services\Procurement;

use App\Models\PurchaseRequest;
use App\Models\QuotationRequest;
use App\Models\Supplier;
use App\Models\User;
use App\Services\AuditService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/** Emails a request for quotation (RFQ) to one supplier. Our estimate and the other suppliers are never shown. */
class QuotationRequestSender
{
    public function __construct(private AuditService $audit, private SupplierMailer $mailer) {}

    public function pdf(PurchaseRequest $request, Supplier $supplier, Carbon $due, ?string $message, User $by)
    {
        $request->loadMissing('items');

        return Pdf::loadView('admin.procurement.quotations.rfq-pdf', compact('request', 'supplier', 'due', 'message', 'by'))->setPaper('a4');
    }

    /**
     * Returns false when the email did not go out.
     *
     * @param  list<array{path:string,name:string}>  $documents  Our own RFQ files, on the local disk.
     * @param  bool  $withForm  Also attach the RFQ form made from the purchase request. Always attached when there are no files.
     */
    public function send(PurchaseRequest $request, Supplier $supplier, string $email, Carbon $due, ?string $message, User $by, array $documents = [], bool $withForm = true): bool
    {
        $disk = Storage::disk('local');
        $files = array_map(fn ($d) => ['data' => $disk->get($d['path']), 'name' => $d['name'], 'mime' => $disk->mimeType($d['path']) ?: 'application/octet-stream'], $documents);
        $sent = $this->mailer->send($supplier, $email, $by, "Request for quotation {$request->request_number}", [
            config('organisation.name')." invites {$supplier->name} to quote for the items in the attached request.",
            'Please reply to this email with your quotation by '.$due->format('d M Y').'.',
            $message,
            "Quote {$request->request_number} on your quotation, and include taxes, delivery time and how long your prices are valid.",
        ], $withForm || ! $documents ? fn () => $this->pdf($request, $supplier, $due, $message, $by)->output() : null, "RFQ-{$request->request_number}.pdf", $files);
        if (! $sent) {
            return false;
        }

        $rfq = QuotationRequest::updateOrCreate(
            ['purchase_request_id' => $request->id, 'supplier_id' => $supplier->id],
            ['due_date' => $due, 'message' => $message, 'sent_to' => $email, 'sent_at' => now(), 'sent_by' => $by->id, 'cancelled_at' => null, 'cancelled_by' => null, 'cancel_reason' => null, 'documents' => $documents ?: null],
        );
        $this->audit->log('quotation_requests', 'sent_to_supplier', $rfq, [], ['request_number' => $request->request_number, 'supplier' => $supplier->name, 'sent_to' => $email, 'files' => array_column($documents, 'name')]);

        return true;
    }

    /** Delete those of these files that no request of the purchase request uses any more. */
    public function prune(PurchaseRequest $request, array $paths): void
    {
        $used = $request->quotationRequests()->get()->flatMap(fn ($rfq) => array_column($rfq->documents ?? [], 'path'))->all();
        Storage::disk('local')->delete(array_values(array_diff(array_unique($paths), $used)));
    }

    /** Cancel a request, and tell the supplier if asked. Returns false when that email did not go out. */
    public function cancel(QuotationRequest $rfq, ?string $reason, bool $notify, User $by): bool
    {
        $rfq->update(['cancelled_at' => now(), 'cancelled_by' => $by->id, 'cancel_reason' => $reason]);
        $number = $rfq->purchaseRequest->request_number;
        $this->audit->log('quotation_requests', 'cancelled', $rfq, [], ['request_number' => $number, 'supplier' => $rfq->supplier->name, 'reason' => $reason]);

        return ! $notify || $this->mailer->send($rfq->supplier, $rfq->sent_to, $by, "Cancelled: request for quotation {$number}", [
            config('organisation.name')." has cancelled its request for quotation {$number}. You do not need to send a quotation.",
            $reason ? "Reason: {$reason}" : null,
            'Thank you for your time.',
        ]);
    }
}
