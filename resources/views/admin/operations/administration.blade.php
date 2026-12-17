@extends('layouts.admin')
@section('title','Administration dashboard | ElevateHer360 Administration')
@section('content')
@include('admin.dashboard._tabs')
<div class="admin-page-header"><div><span class="admin-eyebrow">Operations</span><h1>Administration</h1><p>Approvals waiting, who is away, IT support and what is coming up.</p></div></div>
@if($approvals)
<section class="admin-panel executive-section">
    <div class="admin-panel-head"><div><h2>Waiting for a decision</h2></div></div>
    <div class="admin-stats-grid compact">
        @foreach($approvals as $i)<x-stat-card :label="$i['label']" :value="$i['value']" :icon="$i['icon']" :href="$i['url']" :tone="$i['value'] ? 'warning' : 'success'" :hint="$i['value'] ? null : 'All clear'" />@endforeach
    </div>
</section>
@endif
<section class="admin-panel executive-section">
    <div class="admin-panel-head"><div><h2>Office today</h2></div></div>
    <div class="admin-stats-grid compact">@foreach($figures as $i)<x-stat-card :label="$i['label']" :value="$i['value']" :icon="$i['icon']" :href="$i['url']" />@endforeach</div>
</section>
@include('admin.administration._menu')
@if($requests !== null)
<section class="admin-panel executive-section">
    <div class="admin-panel-head" style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap"><div><h2>Facilities, travel and logistics</h2></div><a href="{{ route('admin.operations.index') }}" class="btn btn-outline btn-sm">Open operations</a></div>
    <div class="admin-stats-grid compact">
        @foreach(array_diff(\App\Models\OperationsRecord::KINDS['admin'][2], ['Other']) as $category)
        @php $rows = $requests[$category] ?? collect(); $late = $rows->filter(fn ($r) => $r->isOverdue())->count(); @endphp
        <x-stat-card :label="$category.' requests'" :value="$rows->count()" :icon="['Facilities' => 'fa-building', 'Utilities' => 'fa-bolt', 'Security' => 'fa-shield', 'Maintenance' => 'fa-screwdriver-wrench', 'Travel' => 'fa-plane', 'Logistics' => 'fa-truck'][$category]" :href="route('admin.operations.records.index', ['kind' => 'admin', 'category' => $category])" :tone="$late ? 'danger' : null" :hint="$late ? $late.' overdue' : null" />
        @endforeach
    </div>
</section>
@endif
@if($meetings)
<section class="admin-panel executive-section">
    <div class="admin-panel-head" style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap"><div><h2>Staff meetings and minutes</h2></div><a href="{{ route('admin.meetings.index') }}" class="btn btn-outline btn-sm">All meetings</a></div>
    <div class="od-split" style="margin-bottom:0">
        @foreach(['upcoming' => ['Upcoming', 'No meetings scheduled.'], 'due' => ['Minutes not shared yet', 'Nothing outstanding.'], 'shared' => ['Latest minutes', 'No minutes shared yet.']] as $key => [$heading, $none])
        <div><h3 style="font-size:.95rem;margin:0 0 4px">{{ $heading }}</h3>
        <ul>@forelse($meetings[$key] as $m)<li><a href="{{ route('admin.meetings.show', $m) }}">{{ $m->title }}</a><strong>{{ $m->starts_at->format($key === 'upcoming' ? 'D d M, H:i' : 'd M Y') }}</strong></li>@empty<li>{{ $none }}</li>@endforelse</ul></div>
        @endforeach
    </div>
</section>
@endif
<div class="od-split">
    @if($leave !== null)
    <section class="admin-panel">
        <div class="admin-panel-head"><div><h2>Away now and in the next 14 days</h2></div></div>
        <ul>@forelse($leave as $l)<li><span>{{ $l->name }}</span><strong>{{ \Illuminate\Support\Carbon::parse($l->start_date)->format('d M') }} to {{ \Illuminate\Support\Carbon::parse($l->end_date)->format('d M') }}</strong></li>@empty<li>Nobody has approved leave.</li>@endforelse</ul>
    </section>
    @endif
    <section class="admin-panel">
        <div class="admin-panel-head"><div><h2>Upcoming events</h2></div></div>
        <ul>@forelse($events as $e)<li><span>{{ $e->title }}</span><strong>{{ $e->starts_at->format('D d M, H:i') }}</strong></li>@empty<li>No events scheduled.</li>@endforelse</ul>
    </section>
</div>
@include('admin.operations._style')
@endsection
