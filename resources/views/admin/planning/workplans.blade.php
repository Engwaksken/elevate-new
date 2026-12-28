@extends('layouts.admin')
@section('title','Work plans '.$year.' | ElevateHer360')
@section('content')
@php $label = fn ($p) => \App\Http\Controllers\Admin\Planning\PlanningWorkplanController::statusLabel($p); @endphp
<div class="admin-page-header"><div><span class="admin-eyebrow">Planning &amp; Performance</span><h1>Work plans {{ $year }}</h1><p>The organizational work plan carries out the strategic plan. Each department's plan carries out its share of it.</p></div>
    <div class="admin-page-actions"><x-export-buttons />
    @if($canStartOrganization)<button type="button" class="btn btn-primary" data-modal-open="planOrganization"><i class="fas fa-plus" aria-hidden="true"></i> Organizational work plan</button>@endif
    @if($myDepartments->isNotEmpty())<button type="button" class="btn btn-primary" data-modal-open="planDepartment"><i class="fas fa-plus" aria-hidden="true"></i> Departmental work plan</button>@endif</div></div>
@include('admin.planning._nav')
<div class="admin-panel">
<form method="GET" class="admin-toolbar" data-auto-filter><select name="year" aria-label="Year">@foreach($years as $y)<option @selected($y === $year)>{{ $y }}</option>@endforeach</select><button class="btn btn-primary btn-sm">Show</button></form>
<div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Work plan</th><th>Lead</th><th>Deliverables</th><th>Progress</th><th>Overdue</th><th>Status</th><th class="table-actions">Actions</th></tr></thead><tbody>
@forelse($plans as $p)
@php $live = $p->activities->where('status', '!=', 'cancelled'); @endphp
<tr><td><strong><a href="{{ route('admin.planning.workplans.show', $p) }}">{{ $p->title }}</a></strong><small class="admin-cell-hint">{{ \App\Models\Workplan::LEVELS[$p->level] }}</small></td>
<td>{{ $p->level === 'department' ? ($p->department?->head?->name ?? 'Not set') : 'Organization' }}</td>
<td>{{ $live->where('status', 'completed')->count() }} of {{ $live->count() }} completed</td>
<td><strong>{{ number_format((float) $p->progress_percent) }}%</strong><span class="pl-bar"><span style="width:{{ min(100, (float) $p->progress_percent) }}%"></span></span></td>
<td>@if($late[$p->id])<span class="pl-late">{{ $late[$p->id] }}</span>@else 0 @endif</td>
<td><span class="status-chip {{ $p->status }}">{{ $label($p) }}</span></td>
<td class="table-actions"><a class="btn btn-outline btn-sm" href="{{ route('admin.planning.workplans.show', $p) }}">Open<span class="sr-only"> {{ $p->title }}</span></a></td></tr>
@empty<tr><td colspan="7"><div class="admin-empty">No work plans for {{ $year }} yet.</div></td></tr>@endforelse
</tbody></table></div></div>
@if($missing->isNotEmpty())
<div class="admin-panel"><h2 style="font-size:1.02rem;margin-top:0">Departments without a {{ $year }} work plan</h2><ul class="pl-diff">@foreach($missing as $d)<li>{{ $d->name }} · {{ $d->head ? 'Lead: '.$d->head->name : 'No lead set. Choose one under Departments, so that somebody can write the plan.' }}</li>@endforeach</ul></div>
@endif
@foreach(['organization' => $canStartOrganization, 'department' => $myDepartments->isNotEmpty()] as $level => $open)@if($open)
@php $id = 'plan'.ucfirst($level); @endphp
<div class="eh-modal" id="{{ $id }}" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="{{ $id }}-h"><div class="eh-modal-dialog eh-modal-sm"><form method="POST" action="{{ route('admin.planning.workplans.store') }}">@csrf<input type="hidden" name="level" value="{{ $level }}">
<div class="eh-modal-header"><div><h2 id="{{ $id }}-h">{{ \App\Models\Workplan::LEVELS[$level] }}</h2></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark"></i></button></div>
<div class="eh-modal-body"><div class="modal-grid">
@if($level === 'department')<div class="form-group full"><label for="{{ $id }}-dep">Department *</label><select id="{{ $id }}-dep" name="department_id" required>@foreach($myDepartments as $d)<option value="{{ $d->id }}">{{ $d->name }}</option>@endforeach</select></div>@endif
<div class="form-group full"><label for="{{ $id }}-y">Year *</label><input id="{{ $id }}-y" type="number" name="financial_year" min="2020" max="2100" value="{{ $year }}" required></div>
<div class="form-group full"><label for="{{ $id }}-d">Priorities for the year</label><textarea id="{{ $id }}-d" name="description" rows="3"></textarea></div>
</div></div><div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Cancel</button><button class="btn btn-primary">Start plan</button></div></form></div></div>
@endif @endforeach
@endsection
