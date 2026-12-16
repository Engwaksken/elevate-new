@extends('layouts.admin')
@section('title','Project Overview | ElevateHer360 Administration')
@section('content')
@include('admin.dashboard._tabs')
<div class="admin-page-header"><div><span class="admin-eyebrow">Programmes &amp; Projects</span><h1>Project Overview</h1><p>Project owners, delivery progress and activities needing follow-up.</p></div><div class="admin-page-actions"><a class="btn btn-outline" href="{{ route('admin.projects.index') }}">Manage projects</a></div></div>
<div class="admin-stats-grid compact">
@foreach([['total','All projects','fa-diagram-project'],['active','Active projects','fa-play'],['follow_up','Activities needing follow-up','fa-bell']] as [$key,$label,$icon])
<div class="admin-stat"><span class="admin-stat-icon"><i class="fas {{ $icon }}"></i></span><div><small>{{ $label }}</small><strong>{{ number_format($stats[$key]) }}</strong></div></div>
@endforeach
</div>
<section class="admin-panel"><div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Project</th><th>Programme</th><th>Status</th><th>Activities / progress</th><th>Responsible</th><th>Follow-up</th></tr></thead><tbody>
@forelse($projects as $project)
    @php($activities = $project->activities)
    <tr><td><strong>{{ $project->name }}</strong><small class="admin-cell-hint">{{ $project->code }}</small></td><td>{{ $project->programme?->name ?? '—' }}</td><td>{{ str_replace('_',' ',ucfirst($project->status)) }}</td>
    <td>{{ $activities->count() }} activities @if($activities->isNotEmpty()) · {{ round((float)$activities->avg('progress_percent')) }}% avg. @endif</td>
    <td>{{ $activities->pluck('responsible.name')->filter()->unique()->join(', ') ?: 'Not assigned' }}</td>
    <td>@php($followUps = $activities->filter(fn($a) => filled($a->next_action) || ($a->end_date && $a->end_date->isPast() && !in_array($a->status,['completed','cancelled'],true))))
        @forelse($followUps->take(3) as $activity)<div><strong>{{ $activity->title }}</strong><small class="admin-cell-hint">{{ $activity->next_action ?: 'Overdue' }}{{ $activity->responsible?->name ? ' · '.$activity->responsible->name : '' }}</small></div>@empty<span class="admin-cell-hint">No follow-up flagged</span>@endforelse
    </td></tr>
@empty<tr><td colspan="6" class="admin-empty">No projects found.</td></tr>@endforelse
</tbody></table></div></section>
@endsection
