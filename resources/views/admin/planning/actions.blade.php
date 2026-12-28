@extends('layouts.admin')
@section('title','Management Action Tracker | ElevateHer360')
@section('content')
@php use App\Models\OperationsRecord; use App\Http\Controllers\Admin\Planning\ActionTrackerController; $link = fn ($s) => route('admin.planning.actions.index', ['status' => $s]); @endphp
<div class="admin-page-header"><div><span class="admin-eyebrow">Planning &amp; Performance</span><h1>Management Action Tracker</h1><p>What was decided, who does it and by when. Owners are reminded before the due date, and late actions go to their lead.</p></div>
<div class="admin-page-actions"><x-export-buttons />@if($kinds)<button type="button" class="btn btn-primary" data-modal-open="new-action"><i class="fas fa-plus" aria-hidden="true"></i> Add action</button>@endif</div></div>
@include('admin.planning._nav')
<div class="admin-stats-grid"><x-stat-card label="Open" :value="$figures['open']" icon="fa-list-check" :href="$link('open')" /><x-stat-card label="Overdue" :value="$figures['overdue']" icon="fa-triangle-exclamation" :tone="$figures['overdue'] ? 'danger' : 'success'" :href="$link('overdue')" /><x-stat-card label="Awaiting check" :value="$figures['check']" icon="fa-clipboard-check" :href="$link('completed')" /><x-stat-card label="Closed this year" :value="$figures['closed']" icon="fa-circle-check" :hint="$figures['closed'] ? $figures['onTime'].' on time' : null" :href="$link('closed')" /></div>
<div class="admin-panel">
<form method="GET" class="admin-toolbar" role="search" data-auto-filter>
    <div class="search-box"><i class="fas fa-magnifying-glass" aria-hidden="true"></i><input name="search" value="{{ request('search') }}" placeholder="Search action, decision or reference..." aria-label="Search actions"></div>
    <select name="status" aria-label="Status"><option value="open">All open</option><option value="overdue" @selected($status === 'overdue')>Overdue</option>@foreach(OperationsRecord::STATUSES as $key => $label)<option value="{{ $key }}" @selected($status === $key)>{{ $label }}</option>@endforeach<option value="all" @selected($status === 'all')>All, with closed</option></select>
    <select name="department" aria-label="Department"><option value="">All departments</option>@foreach($departments as $d)<option value="{{ $d->id }}" @selected((int) request('department') === $d->id)>{{ $d->name }}</option>@endforeach</select>
    <select name="owner" aria-label="Owner"><option value="">All owners</option>@foreach($owners as $p)<option value="{{ $p->id }}" @selected((int) request('owner') === $p->id)>{{ $p->name }}</option>@endforeach</select>
    @if(request('deliverable'))<input type="hidden" name="deliverable" value="{{ (int) request('deliverable') }}">@endif
    <button class="btn btn-primary btn-sm">Apply</button><a href="{{ route('admin.planning.actions.index') }}" class="btn btn-outline btn-sm">Reset</a>
</form>
<div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>What needs doing</th><th>Decision</th><th>Work plan deliverable</th><th>Owner</th><th>Due</th><th>Latest update</th><th>Status</th></tr></thead><tbody>
@forelse($actions as $r)<tr>
<td><a href="{{ route('admin.operations.records.show', $r) }}"><strong>{{ $r->title }}</strong></a><small class="admin-cell-hint">{{ $r->reference }} · {{ $r->source ?: $r->category }}</small></td>
<td>{{ $r->decision ? Str::limit($r->decision, 120) : '-' }}</td>
<td>{{ $r->deliverable?->label() ?? 'Not linked' }}</td>
<td>{{ $r->owner?->name ?? 'Not assigned' }}@if($r->department)<small class="admin-cell-hint">{{ $r->department->name }}</small>@endif</td>
<td class="{{ $r->isOverdue() ? 'pl-late' : '' }}" style="white-space:nowrap">{{ $r->due_date->format('d M Y') }}</td>
<td>{{ Str::limit((string) ActionTrackerController::latest($r), 120) ?: '-' }}</td>
<td>@include('admin.operations.records._status', ['label' => $r->statusLabel()])</td></tr>
@empty<tr><td colspan="7"><div class="admin-empty">No actions match.</div></td></tr>@endforelse
</tbody></table></div>
<div class="admin-pagination">{{ $actions->links() }}</div></div>
@if($kinds)@include('admin.operations.records._new')@endif
@endsection
