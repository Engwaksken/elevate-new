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
