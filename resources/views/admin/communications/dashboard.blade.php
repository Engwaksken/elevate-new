@extends('layouts.admin')
@section('title','Communications | ElevateHer360 Administration')
@section('content')
@include('admin.dashboard._tabs')
<div class="admin-page-header"><div><span class="admin-eyebrow">Communications</span><h1>Communications dashboard</h1><p>What is waiting to go out, the events coming up and how they fill, stories you may use publicly and what participants say.</p></div>
<div class="admin-page-actions">@foreach(array_slice($links, 0, 2) as [$route, $label, $icon])<a href="{{ route($route) }}" class="btn btn-outline"><i class="fas {{ $icon }}" aria-hidden="true"></i> {{ $label }}</a>@endforeach</div></div>
<section class="admin-panel executive-section">
    <div class="admin-panel-head"><div><h2>Needs you first</h2></div></div>
    <div class="admin-stats-grid compact">@foreach($priorities as [$label, $value, $icon, $url, $tone])<x-stat-card :label="$label" :value="$value" :icon="$icon" :href="$url" :tone="$value ? $tone : 'success'" :hint="$value ? null : 'All clear'" />@endforeach</div>
</section>
<div class="admin-stats-grid compact">@foreach($figures as $f)<x-stat-card :label="$f[0]" :value="$f[1]" :icon="$f[2]" :href="$f[3]" :hint="$f[4] ?? null" />@endforeach</div>
<section class="admin-panel executive-section">
    <div class="admin-panel-head"><div><h2>Events in the next 30 days</h2><p>Publish them early and promote the ones filling slowly.</p></div></div>
    <div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Event</th><th>Date</th><th>Where</th><th>Registered</th><th>Status</th></tr></thead><tbody>
    @forelse($upcoming as $e)
        @php $fill = $e->capacity ? min(100, round($e->registrations / $e->capacity * 100)) : null; @endphp
        <tr><td>@if(Route::has('admin.events.view'))<a href="{{ route('admin.events.view', $e->id) }}"><strong>{{ $e->title }}</strong></a>@else<strong>{{ $e->title }}</strong>@endif</td>
        <td style="white-space:nowrap">{{ $e->starts_at->format('D d M, H:i') }}</td><td>{{ $e->venue ?: ucfirst((string) $e->delivery_mode) }}</td>
        <td>{{ $e->registrations }}{{ $e->capacity ? ' of '.$e->capacity : '' }}@if($fill !== null)<div class="cm-bar" role="img" aria-label="{{ $fill }}% full"><span style="width:{{ $fill }}%"></span></div>@endif</td>
        <td><span class="status-chip" style="{{ $e->is_published ? 'background:#dcfae6;color:#05603a' : 'background:#fef0c7;color:#93370d' }}">{{ $e->is_published ? 'Published' : 'Not published' }}</span></td></tr>
    @empty<tr><td colspan="5"><div class="admin-empty">No events in the next 30 days.</div></td></tr>@endforelse
    </tbody></table></div>
</section>
<div class="od-split">
    <section class="admin-panel"><div class="admin-panel-head"><div><h2>Stories cleared for public use</h2><p>Approved, with consent for the website and social media.</p></div></div>
        <ul>@forelse($stories as $s)<li><span>{{ $s->title }}<small class="admin-cell-hint">{{ $s->anonymise ? 'Name withheld' : $s->participant_name }}{{ $s->location ? ' · '.$s->location : '' }}</small></span><strong>{{ $s->story_date ? \Illuminate\Support\Carbon::parse($s->story_date)->format('M Y') : '' }}</strong></li>@empty<li>No stories cleared for public use yet.</li>@endforelse</ul></section>
    <section class="admin-panel"><div class="admin-panel-head"><div><h2>Website pages to publish</h2><p>Saved changes the public cannot see yet.</p></div></div>
        <ul>@forelse($pages as $p)<li><span>{{ $p->title }}</span><strong>{{ $p->published_at ? 'Changed '.\Illuminate\Support\Carbon::parse($p->updated_at)->format('d M') : 'Never published' }}</strong></li>@empty<li>Everything is published.</li>@endforelse</ul></section>
    <section class="admin-panel"><div class="admin-panel-head"><div><h2>Most registered, 90 days</h2></div></div>
        <ul>@forelse($popular as $p)<li><span>{{ $p->title }}</span><strong>{{ $p->total }}</strong></li>@empty<li>No registrations in 90 days.</li>@endforelse</ul></section>
</div>
@if($links)
<section class="admin-panel executive-section"><div class="admin-panel-head"><div><h2>Shortcuts</h2></div></div>
    <div style="display:flex;flex-wrap:wrap;gap:8px">@foreach($links as [$route, $label, $icon])<a href="{{ route($route) }}" class="btn btn-outline btn-sm"><i class="fas {{ $icon }}" aria-hidden="true"></i> {{ $label }}</a>@endforeach</div></section>
@endif
<style>.cm-bar{height:6px;background:#eaecf0;border-radius:4px;margin-top:4px;max-width:140px;overflow:hidden}.cm-bar span{display:block;height:100%;background:var(--ad-primary,#7f56d9)}</style>
@include('admin.operations._style')
@endsection
