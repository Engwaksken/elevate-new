@extends('layouts.admin')
@section('title','Risk register | ElevateHer360 Administration')
@section('content')
@include('admin.dashboard._tabs')
<div class="admin-page-header"><div><span class="admin-eyebrow">Compliance &amp; Risks</span><h1>Risk register</h1><p>{{ $canManage ? 'Every recorded risk with its owner, plan and review date.' : 'The risks you own. Keep their progress, status and review date up to date.' }}</p></div>
    <div class="admin-page-actions"><x-export-buttons />@if($canManage)<button type="button" class="btn btn-primary" data-modal-open="riskCreate"><i class="fas fa-plus" aria-hidden="true"></i> Add risk</button>@endif</div></div>
<div class="admin-stats-grid compact">
    <x-stat-card label="Active risks" :value="$stats['active']" icon="fa-shield-halved" :href="route('admin.risks.index')" />
    <x-stat-card label="High" :value="$stats['high']" icon="fa-triangle-exclamation" :href="route('admin.risks.index', ['level' => 'high'])" :tone="$stats['high'] ? 'danger' : 'success'" />
    <x-stat-card label="Review due" :value="$stats['due']" icon="fa-calendar-check" :href="route('admin.risks.index', ['status' => 'due'])" :tone="$stats['due'] ? 'warning' : 'success'" />
    <x-stat-card label="Closed" :value="$stats['closed']" icon="fa-circle-check" :href="route('admin.risks.index', ['status' => 'closed'])" />
</div>
<div class="admin-panel">
<form method="GET" class="admin-toolbar" role="search" data-auto-filter>
    <div class="search-box"><i class="fas fa-magnifying-glass" aria-hidden="true"></i><input name="search" value="{{ request('search') }}" placeholder="Search risk, reference or owner..." aria-label="Search risks"></div>
    <select name="status" aria-label="Status"><option value="active">All active</option><option value="due" @selected($filters['status'] === 'due')>Review due</option>@foreach(\App\Models\Risk::STATUSES as $key => $label)<option value="{{ $key }}" @selected($filters['status'] === $key)>{{ $label }}</option>@endforeach<option value="all" @selected($filters['status'] === 'all')>All, with closed</option></select>
    <select name="level" aria-label="Level"><option value="">All levels</option>@foreach(array_keys(\App\Models\Risk::LEVELS) as $l)<option value="{{ $l }}" @selected($filters['level'] === $l)>{{ ucfirst($l) }}</option>@endforeach</select>
    <select name="category" aria-label="Category"><option value="">All categories</option>@foreach(\App\Models\Risk::CATEGORIES as $c)<option @selected(request('category') === $c)>{{ $c }}</option>@endforeach</select>
    <button class="btn btn-primary btn-sm">Apply</button><a href="{{ route('admin.risks.index') }}" class="btn btn-outline btn-sm">Reset</a>
</form>
@include('admin.risks._rows', ['rows' => $risks, 'empty' => 'No risks match.'])
<p class="form-hint">Score = how likely (1 to 5) x how serious (1 to 5). High is 12 or more, medium 5 to 11, low 4 or less.</p>
<div class="admin-pagination">{{ $risks->links() }}</div>
</div>
@if($canManage)@include('admin.risks._modal', ['risk' => null, 'full' => true])@endif
@foreach($risks as $r)@include('admin.risks._modal', ['risk' => $r, 'full' => $canManage])@endforeach
@endsection
