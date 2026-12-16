<?php

namespace App\Services\Procurement;

use App\Models\PurchaseOrder;
use App\Models\User;
use App\Services\AuditService;
use Barryvdh\DomPDF\Facade\Pdf;

/** Prints the local purchase order (LPO) and emails it to the supplier. */
class PurchaseOrderSender
{
    public function __construct(private AuditService $audit, private SupplierMailer $mailer) {}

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
        $supplier = $order->supplier;
        $sent = $this->mailer->send($supplier, $email, $by, "Local purchase order {$order->po_number}", [
            config('organisation.name')." is pleased to place an order with {$supplier->name}. The purchase order is attached.",
            "Order value: {$order->currency} ".number_format((float) $order->total_amount, 2),
            $order->expected_delivery_date ? 'Please deliver by '.$order->expected_delivery_date->format('d M Y').'.' : null,
            "Please confirm that you have received this order, and quote {$order->po_number} on your delivery note and invoice.",
        ], fn () => $this->pdf($order)->output(), "LPO-{$order->po_number}.pdf");
        if (! $sent) {
            return false;
        }

        $order->update(['sent_at' => now(), 'sent_to' => $email, 'sent_by' => $by->id]);
        $this->audit->log('purchase_orders', 'sent_to_supplier', $order, [], $order->only(['po_number', 'sent_to', 'total_amount']));

        return true;
    }
}
