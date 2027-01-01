{{-- A purchase request for Finance and the Executive Director: a dialog over the list (see partials/record-modal-host). --}}
@php
    $user = auth()->user();
    $tabs = array_filter([
        'decision' => ['label' => 'Approval', 'icon' => 'fa-stamp', 'fields' => ['decision', 'comments', 'version']],
        'request' => ['label' => 'Request', 'icon' => 'fa-file-lines'],
        'quotations' => $record->quotations->isNotEmpty() ? ['label' => 'Quotations ('.$record->quotations->count().')', 'icon' => 'fa-tags'] : null,
        'talk' => $record->discussableBy($user) ? ['label' => 'Discussion', 'icon' => 'fa-comments', 'fields' => ['body', 'parent_id', 'files', 'files.*', 'mentions', 'mentions.*']] : null,
        'history' => $record->approvalActions->isNotEmpty() ? ['label' => 'History', 'icon' => 'fa-clock-rotate-left'] : null,
    ]);
@endphp
<div class="eh-modal is-open" id="recordModal" data-record-modal role="dialog" aria-modal="true" aria-labelledby="recordModalTitle"><div class="eh-modal-dialog eh-modal-lg" tabindex="-1">
<div class="eh-modal-header"><div><h2 id="recordModalTitle">{{ $record->request_number }}</h2><p>{{ $record->requester?->name ?? 'Unknown requester' }}{{ $record->department ? ' · '.$record->department : '' }} · {{ $record->statusLabel() }}</p></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>
<div class="eh-modal-body">
@include('partials.record-modal-messages')
<x-form-tabs id="purchase-check" label="Purchase request" :tabs="$tabs">
<x-form-tab name="decision">
@if($record->usesAuthorization())
    @include('admin.authorizations.partials.decision')
@else
    <div class="alert alert-info" role="status">This request follows the earlier approval steps. The Executive Director has not authorized it.</div>
@endif
</x-form-tab>
<x-form-tab name="request">
    <p style="margin-top:0;white-space:pre-line">{{ $record->justification ?: 'No justification given.' }}</p>
    <dl class="modal-grid" style="margin:0 0 14px">
        <div><dt><small>Estimate</small></dt><dd style="margin:0"><strong>{{ \App\Support\Money::show($record->estimated_total, $record->currency ?: 'UGX') }}</strong></dd></div>
        @if($record->authorization_amount)<div><dt><small>Amount to authorize (quoted price)</small></dt><dd style="margin:0"><strong>{{ \App\Support\Money::show($record->authorization_amount, $record->currency ?: 'UGX') }}</strong></dd></div>@endif
        <div><dt><small>Budget line</small></dt><dd style="margin:0">{{ $record->budgetLine?->label() ?? 'None' }}</dd></div>
        <div><dt><small>Activity</small></dt><dd style="margin:0">{{ $record->activity?->title ?? 'None' }}</dd></div>
        <div><dt><small>Funding source</small></dt><dd style="margin:0">{{ $record->funding_source ?: 'None' }}</dd></div>
        <div><dt><small>Needed by</small></dt><dd style="margin:0">{{ $record->required_date?->format('d M Y') ?? 'Not given' }}</dd></div>
    </dl>
    <div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Item</th><th>Specification</th><th>Quantity</th><th>Unit cost</th><th>Total</th></tr></thead><tbody>
        @foreach($record->items as $item)<tr><td>{{ $item->item_name }}</td><td>{{ $item->specification ?: '-' }}</td><td>{{ (float) $item->quantity }} {{ $item->unit }}</td><td>{{ number_format((float) $item->estimated_unit_cost, 2) }}</td><td>{{ number_format((float) $item->estimated_total, 2) }}</td></tr>@endforeach
    </tbody></table></div>
</x-form-tab>
@isset($tabs['quotations'])<x-form-tab name="quotations">
    <div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Supplier</th><th>Total</th><th>Status</th></tr></thead><tbody>
        @foreach($record->quotations as $quotation)<tr><td>{{ $quotation->supplier?->name ?? '-' }}</td><td>{{ \App\Support\Money::show($quotation->total_amount, $quotation->currency) }}</td><td>{{ ucfirst(str_replace('_', ' ', $quotation->status ?? 'received')) }}</td></tr>@endforeach
    </tbody></table></div>
</x-form-tab>@endisset
@isset($tabs['talk'])<x-form-tab name="talk">@include('admin.authorizations.partials.discussion')</x-form-tab>@endisset
@isset($tabs['history'])<x-form-tab name="history">@include('admin.authorizations.partials.history')</x-form-tab>@endisset
</x-form-tabs>
</div>
<div class="eh-modal-footer">@if($user->hasPermission('procurement.view'))<a class="btn btn-outline" style="margin-right:auto" href="{{ route('admin.procurement.quotations.index', $record) }}">Sourcing page</a>@endif<button type="button" class="btn btn-outline" data-modal-close>Close</button></div>
</div></div>
