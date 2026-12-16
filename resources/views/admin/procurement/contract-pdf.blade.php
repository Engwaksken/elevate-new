<!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><title>Contract {{ $contract->contract_number }}</title>
<style>
@page{margin:36px 40px}
body{font-family:DejaVu Sans,sans-serif;font-size:10px;line-height:1.45;color:#1d2939}
h1{font-size:17px;margin:0 0 4px;color:#7a0000}
h2{font-size:11.5px;margin:14px 0 4px;color:#7a0000}
table.b{width:100%;border-collapse:collapse;margin:6px 0}
table.b th,table.b td{border:1px solid #d0d5dd;padding:5px 6px;text-align:left;vertical-align:top}
table.b th{background:#f2f4f7}
table.b .num{text-align:right;white-space:nowrap}
ol{margin:4px 0;padding-left:20px}
li{margin-bottom:4px}
.sign{page-break-inside:avoid}
.sign td{width:50%;height:22px}
</style></head>
<body>
@php
    $org = config('organisation');
    $q = $contract->quotation;
    $s = $q->supplier;
    $money = fn ($n) => $q->currency.' '.number_format((float) $n, 2);
    $supplierLines = array_filter([
        $s->address,
        $s->registration_number ? 'Registration no. '.$s->registration_number : null,
        $s->tin ? 'TIN '.$s->tin : null,
        implode(' · ', array_filter([$s->phone, $s->email])),
    ]);
@endphp
@include('finance.documents.letterhead', ['compact' => true])
<h1>Supply contract {{ $contract->contract_number }}</h1>
<p>Date: {{ $contract->contract_date->format('d M Y') }} · Our request: {{ $contract->purchaseRequest->request_number }}</p>

<h2>1. Parties</h2>
<table class="b">
    <tr><th style="width:50%">The buyer</th><th>The supplier</th></tr>
    <tr>
        <td><strong>{{ $org['name'] }}</strong><br>{{ implode(' ', $org['address_lines']) }}<br>{{ $org['po_box'] }}<br>{{ $org['email'] }}</td>
        <td><strong>{{ $s->name }}</strong>@foreach($supplierLines as $line)<br>{{ $line }}@endforeach</td>
    </tr>
</table>

<h2>2. Goods or services</h2>
<table class="b">
    <thead><tr><th>Item</th><th>Specification</th><th class="num">Quantity</th><th>Unit</th></tr></thead>
    <tbody>
    @foreach($contract->purchaseRequest->items as $item)
        <tr><td>{{ $item->item_name }}</td><td>{{ $item->specification ?: '-' }}</td><td class="num">{{ (float) $item->quantity }}</td><td>{{ $item->unit ?: '-' }}</td></tr>
    @endforeach
    </tbody>
</table>

<h2>3. Price and payment</h2>
<table class="b">
    <tr><th>Subtotal</th><td class="num">{{ $money($q->subtotal) }}</td><th>Tax</th><td class="num">{{ $money($q->tax_amount) }}</td><th>Contract price</th><td class="num"><strong>{{ $money($q->total_amount) }}</strong></td></tr>
</table>
<p>The price is as quoted by the supplier{{ $q->quotation_number ? ' in quotation '.$q->quotation_number : '' }}{{ $q->quotation_date ? ' dated '.$q->quotation_date->format('d M Y') : '' }}.</p>
<p>{!! nl2br(e($contract->payment_terms)) !!}</p>

<h2>4. Delivery</h2>
<p>The supplier will deliver by <strong>{{ $contract->delivery_date->format('d M Y') }}</strong> to {{ $contract->delivery_place }}.</p>

<h2>5. Terms</h2>
<ol>@foreach($contract->clauses() as $clause)<li>{{ $clause }}</li>@endforeach</ol>

<div class="sign">
<h2>6. Signatures</h2>
<p>Both parties agree to this contract.</p>
<table class="b">
    <tr><th>For {{ $org['name'] }}</th><th>For {{ $s->name }}</th></tr>
    <tr><td>Name: {{ $contract->signatory_name }}</td><td>Name:</td></tr>
    <tr><td>Title: {{ $contract->signatory_title }}</td><td>Title:</td></tr>
    <tr><td style="height:40px">Signature and stamp:</td><td style="height:40px">Signature and stamp:</td></tr>
    <tr><td>Date:</td><td>Date:</td></tr>
    <tr><td>Witness (name and signature):</td><td>Witness (name and signature):</td></tr>
</table>
</div>
</body></html>
