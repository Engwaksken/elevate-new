@extends('layouts.admin')
@section('title',$record->request_number.' | Authorizations')
@section('content')
@php $user = auth()->user(); $team = \App\Support\FinanceRoles::isTeam($user); @endphp
<div class="admin-page-header">
    <div><span class="admin-eyebrow">@if($team)<a href="{{ route('admin.authorizations.index') }}">Authorizations</a>@else Procurement @endif</span><h1>{{ $record->request_number }}</h1>
        <p>{{ $record->requester?->name ?? 'Unknown requester' }}{{ $record->department ? ' · '.$record->department : '' }} · {{ $record->statusLabel() }}</p></div>
    @if($user->hasPermission('procurement.view'))<div class="admin-page-actions"><a class="btn btn-outline" href="{{ route('admin.procurement.quotations.index', $record) }}">Sourcing page</a></div>@endif
</div>
@if($errors->any())<div class="alert alert-danger" role="alert">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
@if($record->usesAuthorization())
    @include('admin.authorizations.partials.decision')
@else
    <div class="alert alert-info" role="status">This request follows the earlier approval steps. The Executive Director has not authorized it.</div>
@endif
<section class="admin-panel" style="margin-bottom:16px">
    <div class="admin-panel-head"><div><h2>Request</h2><p>{{ $record->justification ?: 'No justification given.' }}</p></div></div>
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
</section>
@if($record->quotations->isNotEmpty())
<section class="admin-panel" style="margin-bottom:16px">
    <div class="admin-panel-head"><div><h2>Quotations</h2></div></div>
    <div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Supplier</th><th>Total</th><th>Status</th></tr></thead><tbody>
        @foreach($record->quotations as $quotation)<tr><td>{{ $quotation->supplier?->name ?? '-' }}</td><td>{{ \App\Support\Money::show($quotation->total_amount, $quotation->currency) }}</td><td>{{ ucfirst(str_replace('_', ' ', $quotation->status ?? 'received')) }}</td></tr>@endforeach
    </tbody></table></div>
</section>
@endif
@include('admin.authorizations.partials.discussion')
@if($record->approvalActions->isNotEmpty())@include('admin.authorizations.partials.history')@endif
@endsection
