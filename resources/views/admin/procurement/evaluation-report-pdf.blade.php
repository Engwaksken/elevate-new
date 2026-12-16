<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Evaluation report {{ $pr->request_number }}</title>
<style>
@page{margin:26px 30px 44px}
.brand{height:5px;background:#7a0000;border-bottom:2px solid #d4af37;margin-bottom:8px}
.foot{position:fixed;bottom:-26px;left:0;right:0;border-top:1px solid #d4af37;padding-top:4px;font-size:7px;color:#667085}
body{font-family:DejaVu Sans,sans-serif;font-size:9px;color:#1d2939}
h1{font-size:16px;margin:0 0 4px;color:#7a0000}
h2{font-size:12px;margin:14px 0 4px;color:#7a0000;border-bottom:1px solid #e4e7ec;padding-bottom:2px}
h3{font-size:10px;margin:8px 0 2px}
.rpt table{width:100%;border-collapse:collapse;margin:4px 0 8px}
.rpt th,.rpt td{border:1px solid #e4e7ec;padding:3px 4px;text-align:left;vertical-align:top}
.rpt thead th{background:#7a0000;color:#fff;border-color:#7a0000}
.rpt-kv th{background:#f2f4f7}
.rpt .sign tr{page-break-inside:avoid}
.rpt .sign td{height:36px;vertical-align:middle}
.rpt .sign img{max-height:34px;max-width:170px}
.rpt-muted{color:#667085}
p{margin:3px 0}
</style>
</head>
<body>
@php
    $money = fn ($amount, $currency = null) => ($currency ?: $pr->currency ?: 'UGX').' '.number_format((float) $amount, 2);
    $date = fn ($d) => $d ? $d->format('d M Y') : '-';
    // Evaluators sign in the system; the other two sign the printed report.
    $signers = collect([['Prepared by', $evaluation?->creator?->name, null, null]])
        ->concat(($evaluation?->evaluators ?? collect())->filter->hasSubmitted()->map(fn ($e) => ['Evaluator', $e->user?->name, $e->signatureImage(), $e->signed_at]))
        ->push(['Award approved by', $evaluation?->awarder?->name, null, null]);
@endphp
<div class="foot">{{ config('organisation.name') }} · Evaluation report {{ $pr->request_number }} · Confidential</div>
@include('finance.documents.letterhead', ['compact' => true])
<div class="brand"></div>
<h1>Quotation evaluation report · {{ $pr->request_number }}</h1>
<p class="rpt-muted">Generated {{ $generatedAt->format('d M Y H:i') }} by {{ auth()->user()?->name }}{{ $evaluation?->awardedQuotation ? '' : ' · Draft: not awarded yet' }}</p>
<div class="rpt">
<h2>1. Purchase request</h2>
<table class="rpt-kv">
    <tr><th>Requested by</th><td>{{ $pr->requester?->name ?? '-' }}</td><th>Required by</th><td>{{ $date($pr->required_date) }}</td><th>Estimate</th><td>{{ $money($pr->estimated_total) }}</td></tr>
    <tr><th>Items</th><td colspan="5">{{ $pr->items->map(fn ($i) => (float) $i->quantity.' x '.$i->item_name)->implode(', ') }}</td></tr>
    <tr><th>Justification</th><td colspan="5">{{ $pr->justification ?: '-' }}</td></tr>
</table>
@include('admin.procurement.partials.report-evaluation', ['from' => 2])
<h2>5. Signatures</h2>
<table class="sign">
    <thead><tr><th>Role</th><th>Name</th><th style="width:30%">Signature</th><th style="width:18%">Date</th></tr></thead>
    <tbody>@foreach($signers as [$role, $name, $image, $signedAt])<tr><td>{{ $role }}</td><td>{{ $name }}</td><td>@if($image)<img src="{{ $image }}" alt="Signature of {{ $name }}">@endif</td><td>{{ $signedAt?->format('d M Y H:i') }}</td></tr>@endforeach</tbody>
</table>
</div>
</body>
</html>
