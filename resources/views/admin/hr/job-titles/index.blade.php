@extends('layouts.admin')
@section('title','Job Titles | ElevateHer360 Administration')
@section('content')
<div class="admin-page-header">
    <div><span class="admin-eyebrow">HR</span><h1>Job Titles</h1><p>The posts staff hold, such as Programme Officer or M&amp;E Officer. They are chosen on each employee record in the Employee Directory.</p></div>
    <div class="admin-page-actions"><x-export-buttons /><button type="button" class="btn btn-primary" data-modal-open="jobTitleCreate"><i class="fas fa-plus" aria-hidden="true"></i> Add Job Title</button></div>
</div>

@if($blankStaff)
<div class="alert alert-info" role="status" style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap">
    <span><strong>{{ number_format($blankStaff) }}</strong> staff member(s) have no job title. Staff with a role that matches a post (HR, Finance, Program Officer...) can be given that title.</span>
    <form method="POST" action="{{ route('admin.hr.job-titles.fill-from-roles') }}">@csrf<button class="btn btn-primary btn-sm"><i class="fas fa-wand-magic-sparkles" aria-hidden="true"></i> Fill blanks from roles</button></form>
</div>
@endif
<div class="admin-stats-grid compact">
@foreach([['total','Job titles','fa-user-tie'],['active','Active','fa-circle-check'],['unused','Not held by anyone','fa-user-slash'],['staff','Staff with a job title','fa-id-badge']] as [$key,$label,$icon])
<div class="admin-stat" data-no-link><span class="admin-stat-icon"><i class="fas {{ $icon }}" aria-hidden="true"></i></span><div><small>{{ $label }}</small><strong>{{ number_format($stats[$key]) }}</strong></div></div>
@endforeach
</div>

<div class="admin-panel">
<form method="GET" class="admin-toolbar" role="search" data-auto-filter>
    <div class="search-box"><i class="fas fa-magnifying-glass" aria-hidden="true"></i><input name="search" value="{{ request('search') }}" placeholder="Search job title, grade or description..." aria-label="Search job titles"></div>
    <select name="department" aria-label="Department"><option value="">All departments</option>@foreach($departments as $d)<option value="{{ $d->id }}" @selected((int) request('department') === $d->id)>{{ $d->name }}</option>@endforeach</select>
    <select name="status" aria-label="Status"><option value="">All statuses</option><option value="active" @selected(request('status')==='active')>Active</option><option value="inactive" @selected(request('status')==='inactive')>Inactive</option></select>
    <select name="usage" aria-label="Usage"><option value="">Held or not</option><option value="unused" @selected(request('usage')==='unused')>Not held by anyone</option></select>
    <select name="per_page" aria-label="Rows per page">@foreach([10,20,25,50,100] as $n)<option value="{{ $n }}" @selected((int)request('per_page',25)===$n)>{{ $n }}/page</option>@endforeach</select>
    <button class="btn btn-primary btn-sm">Apply</button><a href="{{ route('admin.hr.job-titles.index') }}" class="btn btn-outline btn-sm">Reset</a>
</form>

<div class="admin-table-wrap"><table class="admin-table">
<thead><tr><th>Job title</th><th>Department</th><th>Grade</th><th>Staff</th><th>Status</th><th class="table-actions">Actions</th></tr></thead>
<tbody>
@forelse($titles as $title)
<tr>
    <td><strong>{{ $title->title }}</strong>@if($title->description)<small class="admin-cell-hint">{{ \Illuminate\Support\Str::limit($title->description, 90) }}</small>@endif</td>
    <td>{{ $title->department?->name ?: 'Any' }}</td>
    <td>{{ $title->grade ?: '-' }}</td>
    <td>@if($title->employees_count)<a href="{{ route('admin.hr.employees.index', ['search' => $title->title]) }}">{{ number_format($title->employees_count) }}</a>@else<span class="admin-cell-hint">None</span>@endif</td>
    <td><span class="status-chip {{ $title->is_active ? 'active' : 'inactive' }}">{{ $title->is_active ? 'Active' : 'Inactive' }}</span></td>
    <td class="table-actions"><div class="action-group">
        <button class="btn-icon" type="button" data-modal-open="jobTitle{{ $title->id }}" aria-label="Edit {{ $title->title }}" title="Edit"><i class="fas fa-pen" aria-hidden="true"></i></button>
        <form method="POST" action="{{ route('admin.hr.job-titles.toggle', $title) }}">@csrf @method('PATCH')
            <button class="btn-icon" type="submit" aria-label="{{ $title->is_active ? 'Deactivate' : 'Activate' }} {{ $title->title }}" title="{{ $title->is_active ? 'Deactivate' : 'Activate' }}"><i class="fas {{ $title->is_active ? 'fa-circle-pause' : 'fa-circle-play' }}" aria-hidden="true"></i></button>
        </form>
        <button class="btn-icon" type="button" data-modal-open="jobTitleMerge{{ $title->id }}" aria-label="Merge {{ $title->title }} into another title" title="Merge into another title"><i class="fas fa-code-merge" aria-hidden="true"></i></button>
        @if($title->employees_count)
        <button class="btn-icon danger" type="button" disabled aria-label="{{ $title->title }} is held by staff and cannot be deleted" title="Held by staff - deactivate or merge instead"><i class="fas fa-trash" aria-hidden="true"></i></button>
        @else
        <form method="POST" action="{{ route('admin.hr.job-titles.destroy', $title) }}" onsubmit="return confirm('Delete the job title {{ addslashes($title->title) }}?')">@csrf @method('DELETE')
            <button class="btn-icon danger" type="submit" aria-label="Delete {{ $title->title }}" title="Delete"><i class="fas fa-trash" aria-hidden="true"></i></button>
        </form>
        @endif
    </div></td>
</tr>
@empty
<tr><td colspan="6"><div class="admin-empty">No job titles found. Use “Add Job Title”, or choose “+ New job title...” when editing an employee.</div></td></tr>
@endforelse
</tbody></table></div>
<div class="admin-pagination">{{ $titles->links() }}</div>
</div>

@foreach(collect([null])->concat($titles) as $title)
@php
    $mid = $title ? 'jobTitle'.$title->id : 'jobTitleCreate';
    $isOpen = old('_modal') === $mid;
@endphp
<div class="eh-modal" id="{{ $mid }}" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="{{ $mid }}-title"><div class="eh-modal-dialog">
<div class="eh-modal-header"><div><h2 id="{{ $mid }}-title">{{ $title ? 'Edit job title' : 'Add job title' }}</h2>@if($title)<p>Held by {{ $title->employees_count }} staff member(s). A new name shows on their records straight away.</p>@endif</div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>
<form method="POST" action="{{ $title ? route('admin.hr.job-titles.update', $title) : route('admin.hr.job-titles.store') }}">@csrf @if($title) @method('PUT') @endif
<input type="hidden" name="_modal" value="{{ $mid }}">
<div class="eh-modal-body"><div class="modal-grid">
    <div class="form-group full"><label for="{{ $mid }}-name">Job title *</label><input id="{{ $mid }}-name" name="title" value="{{ $isOpen ? old('title') : $title?->title }}" maxlength="150" required placeholder="e.g. Programme Officer"></div>
    <div class="form-group"><label for="{{ $mid }}-dept">Department</label><select id="{{ $mid }}-dept" name="department_id"><option value="">Any department</option>@foreach($departments as $d)<option value="{{ $d->id }}" @selected((int) ($isOpen ? old('department_id') : $title?->department_id) === $d->id)>{{ $d->name }}</option>@endforeach</select></div>
    <div class="form-group"><label for="{{ $mid }}-grade">Grade</label><input id="{{ $mid }}-grade" name="grade" value="{{ $isOpen ? old('grade') : $title?->grade }}" maxlength="50" placeholder="e.g. G5"></div>
    <div class="form-group full"><label for="{{ $mid }}-desc">Description</label><textarea id="{{ $mid }}-desc" name="description" rows="3" maxlength="2000" placeholder="Main responsibilities (optional)">{{ $isOpen ? old('description') : $title?->description }}</textarea></div>
    @if($title)<input type="hidden" name="is_active" value="{{ $title->is_active ? 1 : 0 }}">@endif
</div></div>
<div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Cancel</button><button class="btn btn-primary">{{ $title ? 'Save' : 'Add job title' }}</button></div>
</form></div></div>

@if($title)
<div class="eh-modal" id="jobTitleMerge{{ $title->id }}" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="jobTitleMerge{{ $title->id }}-title"><div class="eh-modal-dialog eh-modal-sm">
<div class="eh-modal-header"><div><h2 id="jobTitleMerge{{ $title->id }}-title">Merge job title</h2><p>{{ $title->title }}</p></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>
<form method="POST" action="{{ route('admin.hr.job-titles.merge', $title) }}">@csrf
<div class="eh-modal-body">
    <p>Use this for duplicates such as “Prog. Officer” and “Programme Officer”. The {{ $title->employees_count }} staff member(s) with <strong>{{ $title->title }}</strong> move to the title you choose, and <strong>{{ $title->title }}</strong> is deleted.</p>
    <div class="form-group"><label for="merge-{{ $title->id }}">Keep this job title *</label><select id="merge-{{ $title->id }}" name="target_id" required><option value="">Choose...</option>@foreach($allTitles as $other)@continue($other->id === $title->id)<option value="{{ $other->id }}">{{ $other->title }}{{ $other->is_active ? '' : ' (inactive)' }}</option>@endforeach</select></div>
</div>
<div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Cancel</button><button class="btn btn-primary"><i class="fas fa-code-merge" aria-hidden="true"></i> Merge</button></div>
</form></div></div>
@endif
@endforeach
@if(old('_modal'))
<script>document.addEventListener('DOMContentLoaded', () => document.querySelector('[data-modal-open="{{ old('_modal') }}"]')?.click());</script>
@endif
@endsection
