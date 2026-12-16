{{-- Quotations, evaluation and award. Expects $pr, $evaluation, $results, $money, $date and $from (first section number). --}}
<h2>{{ $from }}. Quotations</h2>
@if($pr->quotationRequests->isNotEmpty())
<h3>Suppliers asked to quote</h3>
<table><thead><tr><th>Supplier</th><th>Sent to</th><th>Sent</th><th>Quote by</th><th>Quotation received</th></tr></thead><tbody>
    @foreach($pr->quotationRequests as $rfq)<tr><td>{{ $rfq->supplier?->name }}</td><td>{{ $rfq->sent_to }}</td><td>{{ $date($rfq->sent_at) }}</td><td>{{ $date($rfq->due_date) }}</td><td>{{ $pr->quotations->contains('supplier_id', $rfq->supplier_id) ? 'Yes' : ($rfq->isCancelled() ? 'Request cancelled '.$date($rfq->cancelled_at).($rfq->cancel_reason ? ': '.$rfq->cancel_reason : '') : 'No') }}</td></tr>@endforeach
</tbody></table>
<h3>Quotations received</h3>
@endif
@if($pr->quotations->isEmpty())<p class="rpt-muted">No quotations recorded.</p>@else
<table><thead><tr><th>Supplier</th><th>TIN</th><th>Pre-qualified</th><th>Quotation no.</th><th>Date</th><th>Valid until</th><th>Subtotal</th><th>Tax</th><th>Total</th><th>Outcome</th></tr></thead><tbody>
    @foreach($pr->quotations as $q)<tr><td>{{ $q->supplier?->name }}</td><td>{{ $q->supplier?->tin ?: '-' }}</td><td>{{ $q->supplier?->prequalified_at ? $q->supplier->prequalified_at->format('d M Y') : '-' }}@if($q->supplier?->prequalification_expires_on) to {{ $q->supplier->prequalification_expires_on->format('d M Y') }}@endif</td><td>{{ $q->quotation_number ?: '-' }}</td><td>{{ $date($q->quotation_date) }}</td><td>{{ $date($q->valid_until) }}</td><td>{{ number_format((float) $q->subtotal, 2) }}</td><td>{{ number_format((float) $q->tax_amount, 2) }}</td><td>{{ $money($q->total_amount, $q->currency) }}</td><td>{{ ucfirst(str_replace('_', ' ', $q->status)) }}</td></tr>@endforeach
</tbody></table>@endif

<h2>{{ $from + 1 }}. Evaluation</h2>
@if(! $evaluation || $evaluation->evaluators->isEmpty())<p class="rpt-muted">Committee scoring was not used.</p>@else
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

<h2>{{ $from + 2 }}. Award</h2>
@if($evaluation?->awardedQuotation)
<table class="rpt-kv">
    <tr><th>Awarded to</th><td>{{ $evaluation->awardedQuotation->supplier?->name }}</td><th>Amount</th><td>{{ $money($evaluation->awardedQuotation->total_amount, $evaluation->awardedQuotation->currency) }}</td></tr>
    <tr><th>Awarded by</th><td>{{ $evaluation->awarder?->name ?? '-' }}</td><th>Date</th><td>{{ $evaluation->awarded_at?->format('d M Y') ?? '-' }}</td></tr>
    <tr><th>Justification</th><td colspan="3">{{ $evaluation->award_justification }}</td></tr>
    @if($pr->contract)<tr><th>Contract</th><td>{{ $pr->contract->contract_number }}</td><th>Contract status</th><td>{{ $pr->contract->status()[0] }}</td></tr>@endif
</table>
@else<p class="rpt-muted">Not awarded yet.</p>@endif
