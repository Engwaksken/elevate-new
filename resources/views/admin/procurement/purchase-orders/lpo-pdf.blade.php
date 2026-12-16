<!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><title>LPO {{ $order->po_number }}</title>
<style>
@page{margin:32px}
body{font-family:DejaVu Sans,sans-serif;font-size:10px;color:#1d2939}
h1{font-size:17px;margin:0 0 8px;color:#7a0000}
table.b{width:100%;border-collapse:collapse;margin:8px 0}
table.b th,table.b td{border:1px solid #d0d5dd;padding:5px 6px;text-align:left;vertical-align:top}
table.b th{background:#f2f4f7}
table.b .num{text-align:right;white-space:nowrap}
.muted{color:#667085}
.sig{width:100%;margin-top:50px;border-spacing:24px 0}
.sig td{border-top:1px solid #667085;width:50%;padding-top:4px}
</style></head>
<body>
@php
    $m = fn ($n) => number_format((float) $n, 2);
    $s = $order->supplier;
    $contact = implode(' · ', array_filter([$s?->contact_person, $s?->phone, $s?->email])) ?: '-';
    $quote = $quotation?->quotation_number ?: ($quotation?->quotation_date ? 'Dated '.$quotation->quotation_date->format('d M Y') : '-');
@endphp
@include('finance.documents.letterhead', ['compact' => true])
<h1>Local purchase order {{ $order->po_number }}</h1>
<table class="b">
    <tr><th style="width:15%">Supplier</th><td style="width:35%"><strong>{{ $s?->name }}</strong>@if($s?->address)<br>{{ $s->address }}@endif @if($s?->tin)<br>TIN: {{ $s->tin }}@endif</td><th style="width:15%">Order date</th><td>{{ $order->order_date?->format('d M Y') }}</td></tr>
    <tr><th>Contact</th><td>{{ $contact }}</td><th>Deliver by</th><td>{{ $order->expected_delivery_date?->format('d M Y') ?? 'To be agreed' }}</td></tr>
    <tr><th>Our request</th><td>{{ $order->purchaseRequest?->request_number ?? '-' }}</td><th>Your quotation</th><td>{{ $quote }}</td></tr>
</table>
<table class="b">
    <thead><tr><th>Item</th><th>Specification</th><th class="num">Quantity</th>@if($showPrices)<th class="num">Unit price</th><th class="num">Amount</th>@endif</tr></thead>
    <tbody>
    @foreach($order->items as $item)
        <tr><td>{{ $item->item_name }}</td><td>{{ $item->specification ?: '-' }}</td><td class="num">{{ (float) $item->quantity }}</td>@if($showPrices)<td class="num">{{ $m($item->unit_price) }}</td><td class="num">{{ $m($item->line_total) }}</td>@endif</tr>
    @endforeach
    </tbody>
</table>
@unless($showPrices)
<p>Item prices are as in your quotation.</p>
@endunless
<table class="b" style="width:50%;margin-left:50%">
    <tr><th>Subtotal</th><td class="num">{{ $order->currency }} {{ $m($order->subtotal) }}</td></tr>
    <tr><th>Tax</th><td class="num">{{ $order->currency }} {{ $m($order->tax_amount) }}</td></tr>
    <tr><th>Total</th><td class="num"><strong>{{ $order->currency }} {{ $m($order->total_amount) }}</strong></td></tr>
</table>
<p>Quote {{ $order->po_number }} on your delivery note and invoice.</p>
<table class="sig"><tr><td>Issued by: <strong>{{ $order->creator?->name }}</strong><br><span class="muted">Signature and date</span></td><td>Accepted by the supplier<br><span class="muted">Name, signature and date</span></td></tr></table>
</body></html>
