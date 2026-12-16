<!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><title>RFQ {{ $request->request_number }}</title>
<style>
@page{margin:32px}
body{font-family:DejaVu Sans,sans-serif;font-size:10px;color:#1d2939}
h1{font-size:17px;margin:0 0 8px;color:#7a0000}
table.b{width:100%;border-collapse:collapse;margin:8px 0}
table.b th,table.b td{border:1px solid #d0d5dd;padding:6px;text-align:left;vertical-align:top}
table.b th{background:#f2f4f7}
table.b .num{text-align:right;white-space:nowrap}
.fill th{width:30%}
</style></head>
<body>
@include('finance.documents.letterhead', ['compact' => true])
<h1>Request for quotation {{ $request->request_number }}</h1>
<table class="b">
    <tr><th style="width:15%">To</th><td style="width:35%"><strong>{{ $supplier->name }}</strong>@if($supplier->address)<br>{{ $supplier->address }}@endif</td><th style="width:15%">Date</th><td>{{ now()->format('d M Y') }}</td></tr>
    <tr><th>Contact</th><td>{{ $by->name }}<br>{{ $by->email }}</td><th>Quote by</th><td><strong>{{ $due->format('d M Y') }}</strong></td></tr>
    @if($request->required_date)<tr><th>Needed by</th><td colspan="3">{{ $request->required_date->format('d M Y') }}</td></tr>@endif
</table>
<p>Please quote your best price for the items below. You may fill in this form or send your own quotation.</p>
<table class="b">
    <thead><tr><th>Item</th><th>Specification</th><th class="num">Quantity</th><th>Unit</th><th style="width:15%">Unit price</th><th style="width:15%">Amount</th></tr></thead>
    <tbody>
    @foreach($request->items as $item)
        <tr><td>{{ $item->item_name }}</td><td>{{ $item->specification ?: '-' }}</td><td class="num">{{ (float) $item->quantity }}</td><td>{{ $item->unit ?: '-' }}</td><td></td><td></td></tr>
    @endforeach
    <tr><th colspan="5" class="num">Subtotal</th><td></td></tr>
    <tr><th colspan="5" class="num">Tax</th><td></td></tr>
    <tr><th colspan="5" class="num">Total ({{ $request->currency ?: 'UGX' }})</th><td></td></tr>
    </tbody>
</table>
@if($message)
<p style="white-space:pre-line">{{ $message }}</p>
@endif
<table class="b fill">
    <tr><th>Delivery time</th><td></td></tr>
    <tr><th>Prices valid until</th><td></td></tr>
    <tr><th>Warranty and payment terms</th><td></td></tr>
    <tr><th>Name, signature, stamp and date</th><td style="height:44px"></td></tr>
</table>
<p>This is a request for prices, not an order.</p>
</body></html>
