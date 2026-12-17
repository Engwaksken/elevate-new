@extends('layouts.admin')
@section('title','Compliance & Risks | ElevateHer360 Administration')
@section('content')
@include('admin.dashboard._tabs')
<div class="admin-page-header"><div><span class="admin-eyebrow">Operations</span><h1>Compliance &amp; Risks</h1><p>Problems found in the system's own records, most serious first, and staff who still owe documents or signatures.</p></div></div>
<div class="admin-stats-grid compact">
    <x-stat-card label="High risks" :value="$risks->where('level', 'high')->count()" icon="fa-triangle-exclamation" href="#risks" :tone="$risks->where('level', 'high')->isEmpty() ? 'success' : 'danger'" />
    <x-stat-card label="Medium risks" :value="$risks->where('level', 'medium')->count()" icon="fa-circle-exclamation" href="#risks" :tone="$risks->where('level', 'medium')->isEmpty() ? 'success' : 'warning'" />
    @if($staff)
    <x-stat-card label="Staff fully compliant" :value="number_format($staff['compliant']).' of '.number_format($staff['total'])" icon="fa-user-check" :href="route('admin.hr.compliance.index')" />
    <x-stat-card label="Staff documents to review" :value="$staff['review']" icon="fa-file-circle-check" :href="route('admin.hr.compliance.index')" />
    @endif
</div>
<section class="admin-panel executive-section" id="risks">
    <div class="admin-panel-head"><div><h2>Risks to act on</h2></div></div>
    <div class="admin-table-wrap"><table class="admin-table">
        <thead><tr><th>Risk</th><th>Area</th><th>Level</th><th style="text-align:right">How many</th><th></th></tr></thead>
        <tbody>
        @forelse($risks as $r)
            <tr><td><strong>{{ $r['label'] }}</strong></td><td>{{ $r['icon'] }}</td><td><span class="status-chip" style="{{ $r['level'] === 'high' ? 'background:#fee4e2;color:#b42318' : 'background:#fef0c7;color:#93370d' }}">{{ ucfirst($r['level']) }}</span></td>
                <td style="text-align:right">{{ number_format($r['value']) }}</td><td style="text-align:right"><a class="btn btn-outline btn-sm" href="{{ $r['url'] }}" aria-label="Open: {{ $r['label'] }}">Open</a></td></tr>
        @empty
            <tr><td colspan="5"><div class="admin-empty">{{ $checked ? 'No risks found.' : 'Your role has no areas to check here.' }}</div></td></tr>
        @endforelse
        </tbody>
    </table></div>
    @if($clear->isNotEmpty())<p class="form-hint">Checked and clear: {{ $clear->implode('; ') }}.</p>@endif
</section>
@if($staff)
<section class="admin-panel executive-section">
    <div class="admin-panel-head"><div><h2>Staff with something outstanding</h2>@if($outstandingCount > 10)<p>The 10 with the most, of {{ $outstandingCount }}.</p>@endif</div><a class="btn btn-outline btn-sm" href="{{ route('admin.hr.compliance.index', ['filter' => 'outstanding']) }}">Open staff compliance</a></div>
    <div class="admin-table-wrap"><table class="admin-table">
        <thead><tr><th>Staff member</th><th>Missing documents</th><th>Policies to sign</th></tr></thead>
        <tbody>
        @forelse($outstanding as $row)
            <tr><td><strong>{{ $row['user']->name }}</strong></td><td>{{ implode(', ', $row['missing']) ?: '-' }}</td><td>{{ implode(', ', $row['pending_policies']) ?: '-' }}</td></tr>
        @empty
            <tr><td colspan="3"><div class="admin-empty">Every staff member is up to date.</div></td></tr>
        @endforelse
        </tbody>
    </table></div>
</section>
@endif
@endsection
