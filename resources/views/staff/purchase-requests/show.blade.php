{{-- One of my purchase requests: a dialog over My Purchase Requests (see partials/record-modal-host). --}}
@php
    $pr = $purchaseRequest;
    $money = fn ($amount) => \App\Support\Money::show($amount ?? 0, $pr->currency ?: 'UGX');
    $last = $pr->approvals->sortByDesc('acted_at')->first();
    $facts = ['Estimated total' => $money($pr->estimated_total), 'Needed by' => $pr->required_date?->format('d M Y') ?? 'Not given', 'Department' => $pr->department ?: 'Not given', 'Funding source' => $pr->funding_source ?: 'None',
        'Programme' => $pr->programme?->name ?? 'None', 'Project' => $pr->project?->name ?? 'None', 'Budget line' => $pr->budgetLine?->label() ?? 'None', 'Raised' => $pr->created_at->format('d M Y')];
@endphp
<div class="eh-modal is-open" id="recordModal" data-record-modal role="dialog" aria-modal="true" aria-labelledby="recordModalTitle"><div class="eh-modal-dialog eh-modal-lg" tabindex="-1">
<div class="eh-modal-header"><div><h2 id="recordModalTitle">{{ $pr->request_number }}</h2><p>{{ $pr->statusLabel() }}</p></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>
<div class="eh-modal-body">
@include('partials.record-modal-messages')
<x-form-tabs id="pr-view" label="Purchase request" :tabs="[
    'request' => ['label' => 'Request', 'icon' => 'fa-file-lines'],
    'items' => ['label' => 'Items ('.$pr->items->count().')', 'icon' => 'fa-list-check'],
    'progress' => ['label' => 'Progress', 'icon' => 'fa-clock-rotate-left'],
]">
<x-form-tab name="request">
    <dl class="modal-grid" style="margin:0">
        <div class="full"><dt><small>Why it is needed</small></dt><dd style="margin:0;white-space:pre-line">{{ $pr->justification ?: 'Not given' }}</dd></div>
        @foreach($facts as $label => $value)<div><dt><small>{{ $label }}</small></dt><dd style="margin:0">{{ $value }}</dd></div>@endforeach
    </dl>
</x-form-tab>
<x-form-tab name="items">
    <div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Item</th><th>Specification</th><th>Quantity</th><th>Cost of one</th><th>Total</th></tr></thead><tbody>
    @foreach($pr->items as $item)<tr><td>{{ $item->item_name }}@if($item->is_asset) <span class="status-chip">Asset</span>@endif</td><td>{{ $item->specification ?: '-' }}</td><td>{{ (float) $item->quantity }} {{ $item->unit }}</td><td>{{ number_format((float) $item->estimated_unit_cost, 2) }}</td><td>{{ number_format((float) $item->estimated_total, 2) }}</td></tr>@endforeach
    </tbody></table></div>
</x-form-tab>
<x-form-tab name="progress">
    @if($last)<p style="margin-top:0"><strong>{{ ucfirst($last->approval_stage) }} · {{ ucfirst($last->decision) }}</strong>@if($last->user) by {{ $last->user->name }}@endif{{ $last->comments ? ': '.$last->comments : '' }}</p>@endif
    @if($pr->approvalActions->isNotEmpty())@include('admin.authorizations.partials.history', ['record' => $pr, 'requester' => true])
    @elseif(! $last)<div class="admin-empty">{{ $pr->status === 'draft' ? 'Not submitted yet.' : 'Nobody has decided yet.' }}</div>@endif
</x-form-tab>
</x-form-tabs>
</div>
<div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Close</button>@if($pr->status === 'draft')<a class="btn btn-primary" href="{{ route('staff.purchase-requests.edit', $pr) }}" data-record-modal-link><i class="fas fa-pen" aria-hidden="true"></i> Edit</a>@endif</div>
</div></div>
