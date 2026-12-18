@extends('layouts.admin')
@section('title','Safeguarding | ElevateHer360 Administration')
@section('content')
@php $SG = \App\Models\SafeguardingCase::class; @endphp
@include('admin.dashboard._tabs')
@include('admin.safeguarding._nav')
<div class="admin-page-header"><div><span class="admin-eyebrow">Safeguarding</span><h1>Safeguarding dashboard</h1><p>Concerns waiting for you first, then reviews due, policy sign-off and related risks. Only the safeguarding team sees this page.</p></div>
<div class="admin-page-actions"><a href="{{ route('admin.safeguarding.cases.index') }}" class="btn btn-primary"><i class="fas fa-folder-open" aria-hidden="true"></i> All cases</a></div></div>
<div class="admin-stats-grid compact">
    <x-stat-card label="New, not yet assessed" :value="$stats['new']" icon="fa-inbox" :href="route('admin.safeguarding.cases.index', ['status' => 'reported'])" :tone="$stats['new'] ? 'danger' : 'success'" :hint="$stats['late'] ? $stats['late'].' waiting over a day' : null" />
    <x-stat-card label="High or critical, open" :value="$stats['serious']" icon="fa-triangle-exclamation" :href="route('admin.safeguarding.cases.index', ['status' => 'open', 'risk' => 'Critical'])" :tone="$stats['serious'] ? 'danger' : 'success'" />
    <x-stat-card label="Reviews due" :value="$stats['due']" icon="fa-calendar-check" :href="route('admin.safeguarding.cases.index', ['status' => 'due'])" :tone="$stats['due'] ? 'warning' : 'success'" />
    <x-stat-card label="Open cases" :value="$stats['open']" icon="fa-folder-open" :href="route('admin.safeguarding.cases.index')" />
    <x-stat-card label="Closed in 90 days" :value="$stats['closed']" icon="fa-circle-check" :href="route('admin.safeguarding.cases.index', ['status' => 'closed'])" />
</div>
<section class="admin-panel executive-section">
    <div class="admin-panel-head"><div><h2>Open cases</h2><p>Most serious first, then the oldest.</p></div></div>
    <div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Reference</th><th>Kind</th><th>Concerns</th><th>Urgency</th><th>Status</th><th>Handler</th><th>Next review</th></tr></thead><tbody>
    @forelse($cases as $c)
    <tr><td><a href="{{ route('admin.safeguarding.cases.show', $c) }}"><strong>{{ $c->reference }}</strong></a><small class="admin-cell-hint">Reported {{ $c->created_at->format('d M Y') }}</small></td><td>{{ $c->category }}</td><td>{{ $c->about }}</td>
    <td><span class="status-chip" style="{{ $SG::riskStyle($c->risk_level) }}">{{ $c->risk_level }}</span></td><td><span class="status-chip" style="{{ $SG::statusStyle($c->status) }}">{{ $c->statusLabel() }}</span></td><td>{{ $c->handler?->name ?? 'Not assigned' }}</td>
    <td style="white-space:nowrap;{{ $c->next_review_date && $c->next_review_date->lte(today()) ? 'color:#b42318;font-weight:600' : '' }}">{{ $c->next_review_date?->format('d M Y') ?? '-' }}</td></tr>
    @empty<tr><td colspan="7"><div class="admin-empty">No open cases.</div></td></tr>@endforelse
    </tbody></table></div>
</section>
<div class="od-split">
    <section class="admin-panel"><div class="admin-panel-head"><div><h2>Concerns this year, by kind</h2></div></div>
        <ul>@forelse($byCategory as $label => $n)<li><span>{{ $label }}</span><strong>{{ $n }}</strong></li>@empty<li>None reported this year.</li>@endforelse</ul></section>
    <section class="admin-panel"><div class="admin-panel-head"><div><h2>Who the concerns were about</h2></div></div>
        <ul>@forelse($byAbout as $label => $n)<li><span>{{ $label }}</span><strong>{{ $n }}</strong></li>@empty<li>None reported this year.</li>@endforelse</ul></section>
</div>
<div class="od-split">
    <section class="admin-panel"><div class="admin-panel-head" style="display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap"><div><h2>Safeguarding policy sign-off</h2></div>@isset($links['policies'])<a href="{{ $links['policies'] }}" class="btn btn-outline btn-sm">Policies</a>@endisset</div>
        @if($policy === null)<div class="admin-empty">Policies are not set up yet.</div>
        @elseif(! $policy['policies'])<div class="admin-empty">No active policy in the Safeguarding category. Add one in HR policies, so staff sign it.</div>
        @else
        <ul>
            <li><span>Staff asked to sign</span><strong>{{ $policy['assigned'] }}</strong></li>
            <li><span>Signed and approved</span><strong>{{ $policy['signed'] }}{{ $policy['assigned'] ? ' ('.round($policy['signed'] / $policy['assigned'] * 100).'%)' : '' }}</strong></li>
            <li><span>Past their due date</span><strong style="{{ $policy['late'] ? 'color:#b42318' : '' }}">{{ $policy['late'] }}</strong></li>
        </ul>
        @endif
    </section>
    <section class="admin-panel"><div class="admin-panel-head" style="display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap"><div><h2>Safeguarding risks</h2></div>@isset($links['risks'])<a href="{{ $links['risks'] }}" class="btn btn-outline btn-sm">Risk register</a>@endisset</div>
        <ul>@forelse($risks as $r)<li><span>{{ $r->title }}<small class="admin-cell-hint">{{ $r->owner?->name ?? 'No owner' }}</small></span><strong>{{ ucfirst($r->level()) }}</strong></li>@empty<li>No open risks in the Safeguarding category.</li>@endforelse</ul>
    </section>
    <section class="admin-panel"><div class="admin-panel-head" style="display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap"><div><h2>Consent</h2></div>@isset($links['stories'])<a href="{{ $links['stories'] }}" class="btn btn-outline btn-sm">Stories</a>@endisset</div>
        <ul><li><span>Stories submitted or approved without recorded consent</span><strong style="{{ $stories ? 'color:#b42318' : '' }}">{{ $stories }}</strong></li></ul>
    </section>
</div>
@include('admin.operations._style')
@endsection
