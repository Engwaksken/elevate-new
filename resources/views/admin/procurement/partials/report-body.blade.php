{{-- Full procurement process report body. Expects $pr, $evaluation, $results, $generatedAt. Plain markup so it renders in the browser and in the PDF. --}}
@php
    $money = fn ($amount, $currency = null) => ($currency ?: $pr->currency ?: 'UGX').' '.number_format((float) $amount, 2);
    $date = fn ($d) => $d ? $d->format('d M Y') : '-';
@endphp
<div class="rpt">
<h2>1. Purchase request</h2>
<table class="rpt-kv">
    <tr><th>Request number</th><td>{{ $pr->request_number }}</td><th>Status</th><td>{{ ucfirst(str_replace('_', ' ', $pr->status)) }}</td></tr>
    <tr><th>Requested by</th><td>{{ $pr->requester?->name ?? '-' }} on {{ $date($pr->created_at) }}</td><th>Required by</th><td>{{ $date($pr->required_date) }}</td></tr>
    <tr><th>Department</th><td>{{ $pr->department ?: '-' }}</td><th>Funding source</th><td>{{ $pr->funding_source ?: '-' }}</td></tr>
    <tr><th>Programme / project</th><td>{{ collect([$pr->programme?->name, $pr->project?->name])->filter()->join(' / ') ?: '-' }}</td><th>Activity / budget line</th><td>{{ $pr->activity?->title ?? '-' }}@if($pr->budgetLine) · {{ $pr->budgetLine->label() }} ({{ $money($pr->budgetLine->amount, $pr->budgetLine->currency) }})@endif</td></tr>
    <tr><th>Justification</th><td colspan="3">{{ $pr->justification ?: '-' }}</td></tr>
</table>
<table>
    <thead><tr><th>Item</th><th>Specification</th><th>Qty</th><th>Unit</th><th>Est. unit cost</th><th>Est. total</th></tr></thead>
    <tbody>
    @foreach($pr->items as $item)<tr><td>{{ $item->item_name }}</td><td>{{ $item->specification ?: '-' }}</td><td>{{ (float) $item->quantity }}</td><td>{{ $item->unit ?: '-' }}</td><td>{{ number_format((float) $item->estimated_unit_cost, 2) }}</td><td>{{ number_format((float) $item->estimated_total, 2) }}</td></tr>@endforeach
    <tr><th colspan="5">Estimated total</th><th>{{ $money($pr->estimated_total) }}</th></tr>
    </tbody>
</table>

<h2>2. Approvals</h2>
@if($pr->approvals->isEmpty())<p class="rpt-muted">No approval actions recorded.</p>@else
<table><thead><tr><th>Stage</th><th>Decision</th><th>By</th><th>Date</th><th>Comments</th></tr></thead><tbody>
    @foreach($pr->approvals->sortBy('acted_at') as $a)<tr><td>{{ ucfirst($a->approval_stage) }}</td><td>{{ ucfirst($a->decision) }}</td><td>{{ $a->user?->name }}</td><td>{{ $a->acted_at?->format('d M Y H:i') }}</td><td>{{ $a->comments ?: '-' }}</td></tr>@endforeach
</tbody></table>@endif

@include('admin.procurement.partials.report-evaluation', ['from' => 3])

<h2>6. Purchase order and delivery</h2>
@forelse($pr->purchaseOrders as $po)
<table class="rpt-kv">
    <tr><th>PO number</th><td>{{ $po->po_number }}</td><th>Supplier</th><td>{{ $po->supplier?->name }}</td></tr>
    <tr><th>Order date</th><td>{{ $date($po->order_date) }}</td><th>Expected delivery</th><td>{{ $date($po->expected_delivery_date) }}</td></tr>
    <tr><th>Total</th><td>{{ $money($po->total_amount, $po->currency) }}</td><th>Status</th><td>{{ ucfirst(str_replace('_', ' ', $po->status)) }}</td></tr>
</table>
@foreach($po->receipts as $grn)
<p><strong>Goods received note {{ $grn->receipt_number }}</strong> · {{ $date($grn->received_date) }} · received by {{ $grn->receiver?->name ?? '-' }}@if($grn->delivery_note_reference) · delivery note {{ $grn->delivery_note_reference }}@endif</p>
<table><thead><tr><th>Item</th><th>Received</th><th>Accepted</th><th>Rejected</th><th>Condition</th></tr></thead><tbody>
    @foreach($grn->items as $line)<tr><td>{{ $line->orderItem?->item_name }}</td><td>{{ (float) $line->quantity_received }}</td><td>{{ (float) $line->quantity_accepted }}</td><td>{{ (float) $line->quantity_rejected }}</td><td>{{ $line->condition_notes ?: '-' }}</td></tr>@endforeach
</tbody></table>
@endforeach
@if($po->receipts->isEmpty())<p class="rpt-muted">No goods received yet.</p>@endif
@empty
<p class="rpt-muted">No purchase order raised yet.</p>
@endforelse

<h2>7. Payment</h2>
@php $vouchers = $pr->purchaseOrders->flatMap->vouchers; @endphp
@if($vouchers->isEmpty())<p class="rpt-muted">No payment vouchers yet.</p>@else
<table><thead><tr><th>Voucher</th><th>Date</th><th>Payee</th><th>Amount</th><th>Method / reference</th><th>Status</th><th>Approved by</th></tr></thead><tbody>
    @foreach($vouchers as $v)<tr><td>{{ $v->voucher_number }}</td><td>{{ $date($v->voucher_date) }}</td><td>{{ $v->payee_name }}</td><td>{{ $money($v->amount, $v->currency) }}</td><td>{{ \App\Models\PaymentVoucher::METHODS[$v->payment_method] ?? $v->payment_method }}{{ $v->payment_reference ? ' · '.$v->payment_reference : '' }}</td><td>{{ ucfirst($v->status) }}</td><td>{{ $v->approver?->name ?? '-' }}</td></tr>@endforeach
</tbody></table>@endif

<p class="rpt-muted" style="margin-top:16px">Generated {{ $generatedAt->format('d M Y H:i') }} by {{ auth()->user()?->name }}.</p>
</div>
