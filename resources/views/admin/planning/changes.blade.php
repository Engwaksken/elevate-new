@extends('layouts.admin')
@section('title','Plan changes | ElevateHer360')
@section('content')
<div class="admin-page-header"><div><span class="admin-eyebrow">Planning &amp; Performance</span><h1>Plan changes</h1><p>Every change asked for after a plan was approved: what changes, why, and who decided. KPI changes are on the KPI pages.</p></div><div class="admin-page-actions"><x-export-buttons /></div></div>
@include('admin.planning._nav')
<div class="admin-panel">
<form method="GET" class="admin-toolbar" data-auto-filter><select name="status" aria-label="Status"><option value="">All changes</option>@foreach(\App\Models\PlanChange::STATUSES as $k => $l)<option value="{{ $k }}" @selected($status === $k)>{{ $l }}</option>@endforeach</select><button class="btn btn-primary btn-sm">Show</button></form>
@forelse($changes as $change)
<article class="pl-change"><div class="pl-head"><h2>{{ $change->heading() }}</h2><span class="status-chip {{ ['pending' => 'pending', 'approved' => 'approved', 'declined' => 'cancelled', 'withdrawn' => 'draft'][$change->status] }}">{{ \App\Models\PlanChange::STATUSES[$change->status] }}</span></div>
<div class="pl-meta"><span>Asked by {{ $change->requester?->name ?? 'a former user' }} on {{ $change->created_at->format('d M Y') }}</span>@if($change->decider)<span>Decided by {{ $change->decider->name }} on {{ $change->decided_at->format('d M Y') }}</span>@endif</div>
@include('admin.planning._diff')
<p class="pl-text"><strong>Reason:</strong> {{ $change->reason }}</p>@if($change->decision_comment)<p class="pl-text"><strong>Decision:</strong> {{ $change->decision_comment }}</p>@endif
@include('admin.planning._decide', ['decide' => $decidable->contains($change->id), 'mine' => $change->status === 'pending' && (int) $change->requested_by === auth()->id()])
</article>
@empty<div class="admin-empty">No changes to show.</div>@endforelse
<div class="admin-pagination">{{ $changes->links() }}</div></div>
@endsection
