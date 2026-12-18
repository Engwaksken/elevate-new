@extends('layouts.admin')
@section('title','Jobs & Placement | ElevateHer360 Administration')
@section('content')
@include('admin.dashboard._tabs')
<div class="admin-page-header"><div><span class="admin-eyebrow">Jobs &amp; Placement</span><h1>Placement dashboard</h1><p>Applications waiting on a decision, interviews and offers coming up, and how many participants found work.</p></div>
<div class="admin-page-actions">@foreach(array_slice($links, 0, 2) as [$route, $label, $icon])<a href="{{ route($route) }}" class="btn btn-outline"><i class="fas {{ $icon }}" aria-hidden="true"></i> {{ $label }}</a>@endforeach</div></div>
<section class="admin-panel executive-section">
    <div class="admin-panel-head"><div><h2>Needs you first</h2></div></div>
    <div class="admin-stats-grid compact">@foreach($priorities as [$label, $value, $icon, $url, $tone])<x-stat-card :label="$label" :value="$value" :icon="$icon" :href="$url" :tone="$value ? $tone : 'success'" :hint="$value ? null : 'All clear'" />@endforeach</div>
</section>
<div class="admin-stats-grid compact">@foreach($figures as $f)<x-stat-card :label="$f[0]" :value="$f[1]" :icon="$f[2]" :href="$f[3]" :hint="$f[4] ?? null" />@endforeach</div>
<section class="admin-panel executive-section">
    <div class="admin-panel-head"><div><h2>Application pipeline</h2><p>Open applications at each stage, from new to placed.</p></div></div>
    <ul class="pl-funnel">
    @foreach($pipeline as $stage)
        <li><span>@if($stage['url'])<a href="{{ $stage['url'] }}">{{ $stage['label'] }}</a>@else{{ $stage['label'] }}@endif</span>
        <div class="pl-bar" role="img" aria-label="{{ $stage['total'] }} {{ $stage['label'] }}"><span style="width:{{ $stage['width'] }}%"></span></div><strong>{{ $stage['total'] }}</strong></li>
    @endforeach
    </ul>
</section>
<section class="admin-panel executive-section">
    <div class="admin-panel-head"><div><h2>Interviews in the next 14 days</h2><p>Check each participant is prepared and knows where to go.</p></div></div>
    <div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Participant</th><th>Job</th><th>When</th><th>Where</th></tr></thead><tbody>
    @forelse($interviews as $i)
        <tr><td><strong>{{ $i->participant }}</strong></td><td>{{ $i->job }}@if($i->employer)<small class="admin-cell-hint">{{ $i->employer }}</small>@endif</td>
        <td style="white-space:nowrap">{{ $i->scheduled_at->format('D d M, H:i') }}</td><td>{{ $i->venue ?: ($i->meeting_link ? 'Online' : '-') }}</td></tr>
    @empty<tr><td colspan="4"><div class="admin-empty">No interviews scheduled in the next 14 days.</div></td></tr>@endforelse
    </tbody></table></div>
</section>
<section class="admin-panel executive-section">
    <div class="admin-panel-head"><div><h2>Jobs closing in the next 14 days</h2><p>Share the ones with few applications with suitable participants.</p></div></div>
    <div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Job</th><th>Closes</th><th>Positions</th><th>Applications</th></tr></thead><tbody>
    @forelse($closing as $job)
        <tr><td><strong>{{ $job->title }}</strong>@if($job->employer)<small class="admin-cell-hint">{{ $job->employer }}</small>@endif</td>
        <td style="white-space:nowrap">{{ $job->application_deadline->format('D d M') }}</td><td>{{ $job->positions }}</td>
        <td>{{ $job->applications }}@if($job->applications < $job->positions)<span class="status-chip" style="background:#fef0c7;color:#93370d;margin-left:6px">Few applicants</span>@endif</td></tr>
    @empty<tr><td colspan="4"><div class="admin-empty">No published jobs close in the next 14 days.</div></td></tr>@endforelse
    </tbody></table></div>
</section>
<div class="od-split">
    <section class="admin-panel"><div class="admin-panel-head"><div><h2>Employers hiring most, this year</h2><p>Participants placed with each employer.</p></div></div>
        <ul>@forelse($employers as $e)<li><span>{{ $e->company_name }}</span><strong>{{ $e->total }}</strong></li>@empty<li>No placements recorded this year.</li>@endforelse</ul></section>
    <section class="admin-panel"><div class="admin-panel-head"><div><h2>Verified outcomes, this year</h2><p>Jobs and businesses confirmed by MEAL.</p></div></div>
        <ul>@forelse($outcomes as $o)<li><span>{{ $o['label'] }}</span><strong>{{ $o['total'] }}</strong></li>@empty<li>No verified outcomes this year.</li>@endforelse</ul></section>
</div>
@if($links)
<section class="admin-panel executive-section"><div class="admin-panel-head"><div><h2>Shortcuts</h2></div></div>
    <div style="display:flex;flex-wrap:wrap;gap:8px">@foreach($links as [$route, $label, $icon])<a href="{{ route($route) }}" class="btn btn-outline btn-sm"><i class="fas {{ $icon }}" aria-hidden="true"></i> {{ $label }}</a>@endforeach</div></section>
@endif
<style>.pl-funnel{list-style:none;margin:0;padding:0;display:grid;gap:10px}.pl-funnel li{display:grid;grid-template-columns:120px 1fr 48px;align-items:center;gap:12px}.pl-funnel strong{text-align:right}.pl-bar{height:10px;background:#eaecf0;border-radius:6px;overflow:hidden}.pl-bar span{display:block;height:100%;background:var(--ad-primary,#7f56d9);min-width:2px}</style>
@include('admin.operations._style')
@endsection
