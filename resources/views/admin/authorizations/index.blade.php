@extends('layouts.admin')
@section('title','Authorizations | ElevateHer360 Administration')
@section('content')
@php $team = \App\Support\FinanceRoles::isTeam(auth()->user()); $kinds = \App\Services\Finance\AuthorizationQueue::KIND_LABELS; @endphp
<div class="admin-page-header">
    <div><span class="admin-eyebrow">Finance</span><h1>Authorizations</h1><p>Refunds, purchase requests and concept notes on their way to the Executive Director.</p></div>
    <div class="admin-page-actions">
        @if(\App\Services\Finance\AuthorizationPolicy::manages(auth()->user()))<a class="btn btn-outline" href="{{ route('admin.authorizations.settings') }}"><i class="fas fa-sliders" aria-hidden="true"></i> Settings</a>@endif
        <x-export-buttons :url="route('admin.authorizations.index')" :params="\Illuminate\Support\Arr::except(request()->query(), ['page', 'export', 'export_columns', 'modal'])" />
    </div>
</div>
@if(\App\Support\FinanceAccess::canView(auth()->user()))@include('admin.finance.partials.nav')@endif
@unless($enabled)<div class="alert alert-info" role="status">Purchase requests and concept notes still follow the earlier approval steps. Staff refunds always need the Executive Director.</div>@endunless
<nav class="admin-tab-nav" aria-label="Authorizations">
    @foreach(($team ? ['mine' => 'Waiting for me ('.$counts['mine'].')'] : []) + ['progress' => 'All in progress ('.$counts['progress'].')', 'authorized' => 'Authorized'] as $key => $label)
        <a href="{{ route('admin.authorizations.index', array_filter(['show' => $key, 'kind' => request('kind')])) }}" class="admin-tab-button {{ $show === $key ? 'active' : '' }}" @if($show === $key) aria-current="page" @endif style="text-decoration:none">{{ $label }}</a>
    @endforeach
</nav>
<div class="admin-panel">
<form method="GET" action="{{ route('admin.authorizations.index') }}" class="admin-toolbar" data-auto-filter>
    <input type="hidden" name="show" value="{{ $show }}">
    <div class="search-box"><i class="fas fa-magnifying-glass" aria-hidden="true"></i><input name="search" value="{{ request('search') }}" placeholder="Search reference, purpose or requester..." aria-label="Search"></div>
    <select name="kind" aria-label="Type"><option value="">All types</option>@foreach($kinds as $k => $label)<option value="{{ $k }}" @selected(request('kind') === $k)>{{ $label }}</option>@endforeach</select>
    <button class="btn btn-primary btn-sm">Apply</button><a href="{{ route('admin.authorizations.index', ['show' => $show]) }}" class="btn btn-outline btn-sm">Reset</a>
</form>
<div class="admin-table-wrap"><table class="admin-table">
<thead><tr><th>Request</th><th>Type</th><th>Requester</th><th>Amount</th><th>Status</th><th class="table-actions">Action</th></tr></thead>
<tbody>
@forelse($rows as $row)
    <tr>
        <td><strong>{{ $row->reference() }}</strong><small class="admin-cell-hint">{{ \Illuminate\Support\Str::limit($row->headline(), 90) }}</small></td>
        <td>{{ $kinds[$row->authorizationKind()] }}</td>
        <td>{{ \App\Services\Finance\AuthorizationQueue::requesterName($row) ?: '-' }}</td>
        <td>{{ \App\Support\Money::show(...$row->terms()) }}</td>
        <td><span class="status-chip {{ $row->authorizationStage() ? 'pending' : 'approved' }}">{{ $row->statusLabel() }}</span></td>
        <td class="table-actions"><a class="btn {{ $show === 'mine' ? 'btn-primary' : 'btn-outline' }} btn-sm" href="{{ $row->financeUrl() }}" data-record-modal-link>{{ $show === 'mine' ? 'Review' : 'Open' }}</a></td>
    </tr>
@empty
    <tr><td colspan="6"><div class="admin-empty">{{ $show === 'mine' ? 'Nothing is waiting for you.' : 'No requests found.' }}</div></td></tr>
@endforelse
</tbody></table></div>
</div>
@include('partials.record-modal-host', ['view' => $dialog, 'data' => $dialogData, 'listUrl' => $dialog ? route('admin.authorizations.index') : null])
@endsection
