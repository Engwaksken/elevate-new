@extends('layouts.admin')
@section('title','Compliance & Risks | ElevateHer360 Administration')
@section('content')
@include('admin.dashboard._tabs')
<div class="admin-page-header"><div><span class="admin-eyebrow">Operations</span><h1>Compliance &amp; Risks</h1><p>The risk register, problems found in the records, and staff who still owe documents or signatures.</p></div></div>
<div class="admin-stats-grid compact">
    @if($register)
    <x-stat-card label="High risks in the register" :value="$register['high']" icon="fa-triangle-exclamation" :href="route('admin.risks.index', ['level' => 'high'])" :tone="$register['high'] ? 'danger' : 'success'" />
    <x-stat-card label="Risk reviews due" :value="$register['due']" icon="fa-calendar-check" :href="route('admin.risks.index', ['status' => 'due'])" :tone="$register['due'] ? 'warning' : 'success'" />
    @endif
    <x-stat-card label="Problems in the records" :value="$risks->count()" icon="fa-magnifying-glass-chart" href="#risks" :tone="$risks->isEmpty() ? 'success' : ($risks->contains('level', 'high') ? 'danger' : 'warning')" />
    @if($staff)
    <x-stat-card label="Staff fully compliant" :value="number_format($staff['compliant']).' of '.number_format($staff['total'])" icon="fa-user-check" :href="route('admin.hr.compliance.index')" />
    <x-stat-card label="Staff documents to review" :value="$staff['review']" icon="fa-file-circle-check" :href="route('admin.hr.compliance.index')" />
    @endif
</div>
@if($register)
<section class="admin-panel executive-section" id="register">
    <div class="admin-panel-head"><div><h2>Risk register</h2><p>{{ $register['active'] > 5 ? 'The 5 most serious of '.$register['active'].' active risks.' : 'Risks recorded by staff, each with an owner and a plan.' }}</p></div>
        <div style="display:flex;flex-wrap:wrap;gap:8px"><a class="btn btn-outline btn-sm" href="{{ route('admin.risks.index') }}">Open register</a><button type="button" class="btn btn-primary btn-sm" data-modal-open="riskCreate"><i class="fas fa-plus" aria-hidden="true"></i> Add risk</button></div></div>
    @include('admin.risks._rows', ['rows' => $register['rows'], 'empty' => 'No active risks recorded yet. Use Add risk to record the first one.'])
</section>
@endif
<section class="admin-panel executive-section" id="risks">
    <div class="admin-panel-head"><div><h2>Problems found in the records</h2><p>Worked out by the system from existing records.</p></div></div>
    <div class="admin-table-wrap"><table class="admin-table">
        <thead><tr><th>Problem</th><th>Area</th><th>Level</th><th style="text-align:right">How many</th><th></th></tr></thead>
        <tbody>
        @forelse($risks as $r)
            <tr><td><strong>{{ $r['label'] }}</strong></td><td>{{ $r['icon'] }}</td><td>@include('admin.risks._level', ['level' => $r['level']])</td>
                <td style="text-align:right">{{ number_format($r['value']) }}</td><td style="text-align:right"><a class="btn btn-outline btn-sm" href="{{ $r['url'] }}" aria-label="Open: {{ $r['label'] }}">Open</a></td></tr>
        @empty
            <tr><td colspan="5"><div class="admin-empty">{{ $checked ? 'No problems found.' : 'Your role has no areas to check here.' }}</div></td></tr>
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
@if($register)
@include('admin.risks._modal', ['risk' => null, 'full' => true])
@foreach($register['rows'] as $r)@include('admin.risks._modal', ['risk' => $r, 'full' => true])@endforeach
@endif
@endsection
