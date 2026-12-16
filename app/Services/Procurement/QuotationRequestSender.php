<?php

namespace App\Services\Procurement;

use App\Mail\SystemMail;
use App\Models\PurchaseRequest;
use App\Models\QuotationRequest;
use App\Models\Supplier;
use App\Models\User;
use App\Services\AuditService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** Emails a request for quotation (RFQ) to one supplier. Our estimate and the other suppliers are never shown. */
class QuotationRequestSender
{
    public function __construct(private AuditService $audit) {}

    public function pdf(PurchaseRequest $request, Supplier $supplier, Carbon $due, ?string $message, User $by)
    {
        $request->loadMissing('items');

        return Pdf::loadView('admin.procurement.quotations.rfq-pdf', compact('request', 'supplier', 'due', 'message', 'by'))->setPaper('a4');
    }

    /** Returns false when the email did not go out. */
    public function send(PurchaseRequest $request, Supplier $supplier, string $email, Carbon $due, ?string $message, User $by): bool
    {
        $org = config('organisation.name');

        try {
            $mail = new SystemMail(
                subjectLine: "Request for quotation {$request->request_number} from {$org}",
                heading: "Request for quotation {$request->request_number}",
                lines: array_values(array_filter([
                    "{$org} invites {$supplier->name} to quote for the items in the attached request.",
                    'Please reply to this email with your quotation by '.$due->format('d M Y').'.',
                    $message,
                    "Quote {$request->request_number} on your quotation, and include taxes, delivery time and how long your prices are valid.",
                ])),
                greeting: 'Dear '.($supplier->contact_person ?: $supplier->name),
                files: [['data' => $this->pdf($request, $supplier, $due, $message, $by)->output(), 'name' => "RFQ-{$request->request_number}.pdf", 'mime' => 'application/pdf']],
                footer: "Reply to this email to reach {$by->name}.",
            );
            Mail::to($email)->send($mail->replyTo($by->email, $by->name));
        } catch (Throwable $e) {
            report($e);

            return false;
        }

        // Read after sending, once saved mail settings apply. The "log" mailer never delivers.
        if (config('mail.default') === 'log') {
            return false;
        }

        $rfq = QuotationRequest::updateOrCreate(
            ['purchase_request_id' => $request->id, 'supplier_id' => $supplier->id],
            ['due_date' => $due, 'message' => $message, 'sent_to' => $email, 'sent_at' => now(), 'sent_by' => $by->id],
        );
        $this->audit->log('quotation_requests', 'sent_to_supplier', $rfq, [], ['request_number' => $request->request_number, 'supplier' => $supplier->name, 'sent_to' => $email]);

        return true;
    }
}
