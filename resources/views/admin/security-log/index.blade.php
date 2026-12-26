@extends('layouts.admin')
@section('title','Security Log | ElevateHer360 Administration')
@section('content')
<div class="admin-page-header">
<div>
    <span class="admin-eyebrow">System Administration</span>
    <h1>Security Log</h1>
    <p>Failed sign-ins and attacks the system stopped. Many failures from one address usually means someone is guessing passwords.</p>
</div>
<div class="admin-page-actions"><x-export-buttons /></div>
</div>

<div class="admin-stats-grid">
    <x-stat-card label="Failed sign-ins" :value="$stats['day']" icon="fa-user-lock" hint="Last 24 hours" />
    <x-stat-card label="Accounts tried" :value="$stats['accounts']" icon="fa-users" hint="Last 7 days" />
    <x-stat-card label="Addresses" :value="$stats['addresses']" icon="fa-globe" hint="Last 7 days" />
    <x-stat-card label="Attacks blocked" :value="$stats['blocked']" icon="fa-shield-halved" hint="Last 7 days" :tone="$stats['blocked'] ? 'warning' : 'success'" />
</div>

<nav class="admin-tab-nav" aria-label="Security log">
    @foreach(['sign-ins' => ['Failed sign-ins', 'fa-user-lock'], 'events' => ['Blocked attacks', 'fa-shield-halved']] as $key => [$label, $icon])
        <a href="{{ route('admin.security-log.index', ['tab' => $key]) }}" class="admin-tab-button {{ $tab === $key ? 'active' : '' }}" @if($tab === $key) aria-current="page" @endif style="text-decoration:none;display:inline-flex;align-items:center;gap:6px;white-space:nowrap"><i class="fas {{ $icon }}" aria-hidden="true"></i> {{ $label }}</a>
    @endforeach
</nav>

<div class="admin-panel">
<form method="GET" class="admin-toolbar" data-auto-filter>
    <input type="hidden" name="tab" value="{{ $tab }}">
    <div class="search-box"><i class="fas fa-magnifying-glass"></i><input name="search" value="{{ request('search') }}" placeholder="{{ $tab === 'events' ? 'Search details or IP address...' : 'Search email or IP address...' }}"></div>
    <select name="period" aria-label="Period">
        @foreach(\App\Support\PeriodFilter::OPTIONS as $value => $label)
            @continue($value === 'custom')
            <option value="{{ $value }}" @selected(request('period', '') === $value)>{{ $label }}</option>
        @endforeach
    </select>
    <button class="btn btn-primary btn-sm">Apply</button>
    <a href="{{ route('admin.security-log.index', ['tab' => $tab]) }}" class="btn btn-outline btn-sm">Reset</a>
</form>
<div class="admin-table-wrap">
<table class="admin-table">
@if($tab === 'events')
<thead><tr><th>Time</th><th>What happened</th><th>Details</th><th>IP address</th></tr></thead>
<tbody>
@forelse($rows as $event)
<tr>
    <td>{{ $event->occurred_at?->format('d M Y H:i') }}</td>
    <td><strong>{{ \App\Http\Controllers\Admin\SecurityLogController::EVENTS[$event->event_type] ?? ucfirst(str_replace('_', ' ', $event->event_type)) }}</strong></td>
    <td>{{ \App\Http\Controllers\Admin\SecurityLogController::details($event) ?: '-' }}</td>
    <td>{{ $event->ip_address ?: '-' }}</td>
</tr>
@empty
<tr><td colspan="4"><div class="admin-empty"><i class="fas fa-shield-halved"></i><strong>Nothing blocked</strong><span>Blocked sign-ins and refused files will appear here.</span></div></td></tr>
@endforelse
</tbody>
@else
<thead><tr><th>Time</th><th>Email tried</th><th>IP address</th><th>Device</th></tr></thead>
<tbody>
@forelse($rows as $attempt)
<tr>
    <td>{{ $attempt->attempted_at?->format('d M Y H:i') }}</td>
    <td><strong>{{ $attempt->email ?: '-' }}</strong></td>
    <td>{{ $attempt->ip_address ?: '-' }}</td>
    <td>{{ $attempt->deviceLabel() }}</td>
</tr>
@empty
<tr><td colspan="4"><div class="admin-empty"><i class="fas fa-user-lock"></i><strong>No failed sign-ins</strong><span>Wrong emails or passwords will appear here.</span></div></td></tr>
@endforelse
</tbody>
@endif
</table>
</div>
<div class="admin-pagination">{{ $rows->links() }}</div>
</div>
@endsection
