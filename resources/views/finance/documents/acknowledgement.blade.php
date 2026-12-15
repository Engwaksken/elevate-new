<!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><title>Acknowledgement form {{ $ack?->reference_number }}</title>
<style>
@page{margin:34px 44px}
body{font-family:times,"Times New Roman",serif;font-size:13px;color:#000}
h1{text-align:center;font-size:17px;margin:2px 0 16px;letter-spacing:.5px}
h2{font-size:13px;margin:16px 0 6px;text-decoration:underline}
p{margin:7px 0;line-height:1.6}
.dots{border-bottom:1px dotted #000;display:inline-block;padding:0 4px;min-height:14px;vertical-align:bottom}
table.items{width:100%;border-collapse:collapse;margin:8px 0}
table.items th,table.items td{border:1px solid #000;padding:6px 8px}
table.items th{text-align:left}
.num{text-align:right;white-space:nowrap}
.nb{margin-top:20px;font-weight:bold;font-style:italic}
.ref{text-align:right;font-size:10px;color:#444}
</style></head>
<body>
@php
    $org = config('organisation');
    $logoFile = public_path($org['logo'] ?? '');
    $logo = is_file($logoFile) ? 'data:image/png;base64,'.base64_encode(file_get_contents($logoFile)) : null;
    $items = $ack?->items ?: [];
    $money = fn ($v) => $v === null || $v === '' ? '' : number_format((float) $v, 0);
@endphp
<table style="width:100%;border:0;border-collapse:collapse"><tr>
    <td style="border:0;padding:0">@if($logo)<img src="{{ $logo }}" alt="{{ $org['name'] }}" style="height:125px">@endif</td>
    <td style="border:0;padding:0" class="ref">@if($ack){{ $ack->reference_number }}@if($ack->requisition)<br>{{ $ack->requisition->requisition_number }}@endif @endif</td>
</tr></table>
<h1>ACKNOWLEDGEMENT FORM</h1>
<p>Name of activity/event <span class="dots" style="width:270px">{{ $ack?->event_name }}</span> Location <span class="dots" style="width:150px">{{ $ack?->location }}</span></p>
<p>Date of activity/event <span class="dots" style="width:270px">{{ $ack?->event_date?->format('d/m/Y') }}</span></p>

<h2>Payee Details</h2>
<p>Full name <span class="dots" style="width:540px">{{ $ack?->payee_name }}</span></p>
<p>Address of Payee <span class="dots" style="width:487px">{{ $ack?->payee_address }}@if($ack?->payee_phone) · Tel: {{ $ack->payee_phone }}@endif</span></p>

<h2>Payment details</h2>
<p>I acknowledge receipt of Amount in figures (please specify currency)</p>
<p><span class="dots" style="width:300px">@if($ack){{ $ack->currency }} {{ $money($ack->amount) }}@endif</span></p>
<p>Amount in words <span class="dots" style="width:505px">@if($ack){{ \App\Support\AmountInWords::convert($ack->amount, $ack->currency) }}@endif</span></p>
<p><span class="dots" style="width:500px">&nbsp;</span>. Being paid for;</p>

<table class="items">
    <thead><tr><th>Description</th><th style="width:22%" class="num">Unit price</th><th style="width:22%" class="num">Total</th></tr></thead>
    <tbody>
    @foreach($items as $item)
        <tr><td>{{ $item['description'] ?? '' }}@if(($item['quantity'] ?? 1) != 1) (× {{ rtrim(rtrim(number_format((float) $item['quantity'], 2), '0'), '.') }})@endif</td><td class="num">{{ $money($item['unit_price'] ?? null) }}</td><td class="num">{{ $money($item['total'] ?? null) }}</td></tr>
    @endforeach
    @for($pad = count($items); $pad < 3; $pad++)
        <tr><td>&nbsp;</td><td></td><td></td></tr>
    @endfor
    <tr><th>Total</th><td></td><th class="num">{{ $ack ? $money($ack->amount) : '' }}</th></tr>
    </tbody>
</table>

<p>Date <span class="dots" style="width:200px">{{ $ack?->paid_on?->format('d/m/Y') }}</span> signature <span class="dots" style="width:240px">&nbsp;</span></p>

<h2>Payer’s details</h2>
<p>Name of Payer <span class="dots" style="width:500px">{{ $ack?->payer_name }}</span></p>
<p>Date <span class="dots" style="width:200px">{{ $ack?->paid_on?->format('d/m/Y') }}</span> signature <span class="dots" style="width:240px">&nbsp;</span></p>

<p class="nb">NB: Please complete all sections of the form</p>
</body></html>
