<?php

namespace App\Services\Procurement;

use App\Mail\SystemMail;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Services\AuditService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** Prints the local purchase order (LPO) and emails it to the supplier. */
class PurchaseOrderSender
{
    public function __construct(private AuditService $audit) {}

    public function pdf(PurchaseOrder $order)
    {
        $order->loadMissing('items', 'supplier', 'purchaseRequest.evaluation.awardedQuotation', 'creator:id,name');
        // Awarded orders take the quoted total, while item prices are the request's estimates:
        // print item prices only when they add up to what is being ordered.
        $showPrices = abs((float) $order->items->sum('line_total') - (float) $order->subtotal) < 0.01;

        return Pdf::loadView('admin.procurement.purchase-orders.lpo-pdf', [
            'order' => $order, 'showPrices' => $showPrices, 'quotation' => $order->purchaseRequest?->evaluation?->awardedQuotation,
        ])->setPaper('a4');
    }

    /** Returns false when the email did not go out. */
    public function send(PurchaseOrder $order, string $email, User $by): bool
    {
        $org = config('organisation.name');
        $supplier = $order->supplier;

        try {
            $mail = new SystemMail(
                subjectLine: "Local purchase order {$order->po_number} from {$org}",
                heading: "Local purchase order {$order->po_number}",
                lines: array_values(array_filter([
                    "{$org} is pleased to place an order with {$supplier->name}. The purchase order is attached.",
                    "Order value: {$order->currency} ".number_format((float) $order->total_amount, 2),
                    $order->expected_delivery_date ? 'Please deliver by '.$order->expected_delivery_date->format('d M Y').'.' : null,
                    "Please confirm that you have received this order, and quote {$order->po_number} on your delivery note and invoice.",
                ])),
                greeting: 'Dear '.($supplier->contact_person ?: $supplier->name),
                files: [['data' => $this->pdf($order)->output(), 'name' => "LPO-{$order->po_number}.pdf", 'mime' => 'application/pdf']],
                footer: "Questions about this order? Reply to this email to reach {$by->name}.",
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

        $order->update(['sent_at' => now(), 'sent_to' => $email, 'sent_by' => $by->id]);
        $this->audit->log('purchase_orders', 'sent_to_supplier', $order, [], $order->only(['po_number', 'sent_to', 'total_amount']));

        return true;
    }
}
