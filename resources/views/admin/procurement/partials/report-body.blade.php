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

<h2>3. Quotations received</h2>
@if($pr->quotations->isEmpty())<p class="rpt-muted">No quotations recorded.</p>@else
<table><thead><tr><th>Supplier</th><th>TIN</th><th>Pre-qualified</th><th>Quotation no.</th><th>Date</th><th>Valid until</th><th>Subtotal</th><th>Tax</th><th>Total</th><th>Outcome</th></tr></thead><tbody>
    @foreach($pr->quotations as $q)<tr><td>{{ $q->supplier?->name }}</td><td>{{ $q->supplier?->tin ?: '-' }}</td><td>{{ $q->supplier?->prequalified_at ? $q->supplier->prequalified_at->format('d M Y') : '-' }}@if($q->supplier?->prequalification_expires_on) to {{ $q->supplier->prequalification_expires_on->format('d M Y') }}@endif</td><td>{{ $q->quotation_number ?: '-' }}</td><td>{{ $date($q->quotation_date) }}</td><td>{{ $date($q->valid_until) }}</td><td>{{ number_format((float) $q->subtotal, 2) }}</td><td>{{ number_format((float) $q->tax_amount, 2) }}</td><td>{{ $money($q->total_amount, $q->currency) }}</td><td>{{ ucfirst(str_replace('_', ' ', $q->status)) }}</td></tr>@endforeach
</tbody></table>@endif

<h2>4. Evaluation</h2>
@if(! $evaluation)<p class="rpt-muted">No evaluation was carried out.</p>@else
<p><strong>{{ $evaluation->title }}</strong> · prepared by {{ $evaluation->creator?->name ?? '-' }} · opened {{ $evaluation->opened_at?->format('d M Y') ?? '-' }} · closed {{ $evaluation->closed_at?->format('d M Y') ?? '-' }}@if($evaluation->due_date) · due {{ $date($evaluation->due_date) }}@endif</p>
@if($evaluation->instructions)<p class="rpt-muted">{{ $evaluation->instructions }}</p>@endif
<h3>Criteria</h3>
<table><thead><tr><th>Criterion</th><th>Guidance</th><th>Weight</th></tr></thead><tbody>
    @foreach($evaluation->criteria as $c)<tr><td>{{ $c->name }}</td><td>{{ $c->description ?: '-' }}</td><td>{{ (float) $c->weight }}%</td></tr>@endforeach
</tbody></table>
<h3>Evaluation committee</h3>
<table><thead><tr><th>Evaluator</th><th>Invited</th><th>Submitted</th><th>No conflict of interest declared</th><th>Recommended</th><th>Comments</th></tr></thead><tbody>
    @foreach($evaluation->evaluators as $ev)<tr><td>{{ $ev->user?->name }}</td><td>{{ $ev->invited_at?->format('d M Y') }}</td><td>{{ $ev->submitted_at?->format('d M Y H:i') ?? 'Not submitted' }}</td><td>{{ $ev->hasSubmitted() ? ($ev->no_conflict_declared ? 'Yes' : 'No') : '-' }}</td><td>{{ $ev->hasSubmitted() ? ($ev->recommendedQuotation?->supplier?->name ?? '-') : '-' }}</td><td>{{ $ev->hasSubmitted() ? ($ev->comments ?: '-') : '-' }}</td></tr>@endforeach
</tbody></table>
@if($results && $results['submitted'])
<h3>Scores (average of {{ $results['submitted'] }} submitted score sheet(s), 0-100)</h3>
<table><thead><tr><th>Rank</th><th>Supplier</th>@foreach($evaluation->criteria as $c)<th>{{ $c->name }} ({{ (float) $c->weight }}%)</th>@endforeach<th>Weighted total</th><th>Recommendations</th><th>Price</th></tr></thead><tbody>
    @foreach($results['rows'] as $row)<tr><td>{{ $row['rank'] ?? '-' }}</td><td>{{ $row['quotation']->supplier?->name }}</td>@foreach($evaluation->criteria as $c)<td>{{ $row['criteria'][$c->id] ?? '-' }}</td>@endforeach<td><strong>{{ $row['total'] }}</strong></td><td>{{ $row['recommendations'] }}</td><td>{{ $money($row['quotation']->total_amount, $row['quotation']->currency) }}</td></tr>@endforeach
</tbody></table>
<h3>Totals by evaluator</h3>
<table><thead><tr><th>Evaluator</th>@foreach($pr->quotations as $q)<th>{{ $q->supplier?->name }}</th>@endforeach</tr></thead><tbody>
    @foreach($results['by_evaluator'] as $line)<tr><td>{{ $line['evaluator']->user?->name }}</td>@foreach($pr->quotations as $q)<td>{{ $line['totals'][$q->id] }}</td>@endforeach</tr>@endforeach
</tbody></table>
@endif
@endif

<h2>5. Award</h2>
@if($evaluation?->awardedQuotation)
<table class="rpt-kv">
    <tr><th>Awarded to</th><td>{{ $evaluation->awardedQuotation->supplier?->name }}</td><th>Amount</th><td>{{ $money($evaluation->awardedQuotation->total_amount, $evaluation->awardedQuotation->currency) }}</td></tr>
    <tr><th>Awarded by</th><td>{{ $evaluation->awarder?->name ?? '-' }}</td><th>Date</th><td>{{ $evaluation->awarded_at?->format('d M Y') ?? '-' }}</td></tr>
    <tr><th>Justification</th><td colspan="3">{{ $evaluation->award_justification }}</td></tr>
</table>
@else<p class="rpt-muted">Not awarded yet.</p>@endif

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
