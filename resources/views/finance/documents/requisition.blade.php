<!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><title>Requisition {{ $requisition->requisition_number }}</title>
<style>
@page{margin:30px 36px 60px}
body{font-family:times,"Times New Roman",serif;font-size:12px;color:#000}
h1{text-align:center;font-size:17px;margin:4px 0 14px;text-decoration:underline;letter-spacing:.5px}
.codes td{border:0;padding:3px 0;vertical-align:top}
.label{font-weight:bold}
.fill{border-bottom:1px dotted #000;padding:0 4px}
table.items{width:100%;border-collapse:collapse;margin:12px 0}
table.items th,table.items td{border:1px solid #000;padding:6px 7px;vertical-align:top}
table.items th{background:#f2f2f2;text-align:left}
.num{text-align:right;white-space:nowrap}
.sig td{border:0;padding:12px 0 2px;vertical-align:bottom}
.line{border-bottom:1px solid #000;display:inline-block;min-width:240px;padding:0 4px}
.footer{position:fixed;bottom:-40px;left:0;right:0;text-align:center;font-size:10px;font-style:italic;border-top:1px solid #000;padding-top:4px}
.muted{color:#555;font-size:10px}
</style></head>
<body>
@include('finance.documents.letterhead', ['compact' => true])
<h1>REQUISITION FORM</h1>
<table class="codes" style="width:100%;border-collapse:collapse">
    <tr>
        <td style="width:38%"><span class="label">PROJECT CODE:</span> <span class="fill">{{ $requisition->project_code ?: ' ' }}</span></td>
        <td style="width:24%"><span class="label">Date:</span> <span class="fill">{{ optional($requisition->submitted_at ?? $requisition->created_at)->format('d/m/Y') }}</span></td>
        <td><span class="label">DONOR CODE (S):</span> <span class="fill">{{ $requisition->donor_code ?: ' ' }}</span></td>
    </tr>
    <tr>
        <td colspan="2"><span class="label">GENERAL LEDGER CODE (S):</span> <span class="fill">{{ $requisition->gl_code ?: ' ' }}</span></td>
        <td><span class="label">No.:</span> {{ $requisition->requisition_number }}</td>
    </tr>
</table>
<p style="margin:12px 0 2px"><span class="label">Description of Transaction (Include Payee):</span></p>
<p style="margin:0;border-bottom:1px dashed #000;padding-bottom:6px;white-space:pre-line">{{ $requisition->purpose }}
Payee: {{ $requisition->payee_name ?: $requisition->requester?->name }}@if($requisition->activity) · Activity: {{ $requisition->activity->title }}@endif @if($requisition->budgetLine) · Budget line: {{ $requisition->budgetLine->label() }}@endif</p>

<table class="items">
    <thead><tr><th style="width:9%">Item No</th><th>Description</th><th style="width:10%" class="num">Qty</th><th style="width:17%" class="num">Unit Cost</th><th style="width:19%" class="num">Total Amount</th></tr></thead>
    <tbody>
    @foreach($requisition->items as $i => $item)
        <tr><td>{{ $i + 1 }}</td><td>{{ $item->description }}</td><td class="num">{{ rtrim(rtrim(number_format((float) $item->quantity, 2), '0'), '.') }}</td><td class="num">{{ number_format((float) $item->unit_cost, 0) }}</td><td class="num">{{ number_format((float) $item->amount, 0) }}</td></tr>
    @endforeach
    @for($pad = $requisition->items->count(); $pad < 4; $pad++)
        <tr><td>&nbsp;</td><td></td><td></td><td></td><td></td></tr>
    @endfor
    <tr><th colspan="4">TOTAL</th><th class="num">{{ $requisition->currency }} {{ number_format((float) $requisition->amount, 0) }}</th></tr>
    <tr><td colspan="2" class="label">Amount in Words:</td><td colspan="3">{{ \App\Support\AmountInWords::convert($requisition->amount, $requisition->currency) }}</td></tr>
    </tbody>
</table>

<table class="sig" style="width:100%;border-collapse:collapse;margin-top:14px">
    @foreach([['Prepared by', $requisition->requester?->name, $requisition->submitted_at], ['Reviewed by', $requisition->reviewer?->name, $requisition->reviewed_at], ['Approved by', $requisition->approver?->name, $requisition->approved_at]] as [$label, $name, $when])
        <tr>
            <td style="width:62%"><span class="label">{{ $label }}:</span> <span class="line">{{ $name }}</span>@if($name)<span class="muted"> (signature)</span>@endif</td>
            <td><span class="label">Date:</span> <span class="line" style="min-width:140px">{{ optional($when)->format('d/m/Y') }}</span></td>
        </tr>
    @endforeach
</table>
@if($requisition->review_notes)<p class="muted" style="margin-top:14px">Notes: {{ $requisition->review_notes }}</p>@endif
@if($requisition->conceptNote)<p class="muted">Concept note: {{ $requisition->conceptNote->reference_number }} – {{ $requisition->conceptNote->title }}</p>@endif
<div class="footer">{{ config('organisation.requisition_footer') }}</div>
</body></html>
