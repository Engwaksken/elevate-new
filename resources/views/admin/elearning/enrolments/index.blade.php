@extends('layouts.admin')
@section('title','Enrolments | ElevateHer360 Administration')
@section('content')
<div class="admin-page-header">
<div><span class="admin-eyebrow">Programme Delivery</span><h1>Course Enrolments</h1><p>Manage participant enrolments by course, cohort and status.</p></div>
<div class="admin-page-actions"><x-export-buttons /><button class="btn btn-primary" type="button" data-modal-open="addEnrolment"><i class="fas fa-user-plus"></i> Add Enrolment</button></div>
</div>

@if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
@if($errors->any())<div class="alert alert-error">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif

<div class="admin-stats-grid compact">
@foreach([['total','Total','fa-users'],['active','Active','fa-user-check'],['completed','Completed','fa-circle-check'],['withdrawn','Withdrawn','fa-user-xmark']] as [$k,$l,$i])
<div class="admin-stat"><span class="admin-stat-icon"><i class="fas {{ $i }}"></i></span><div><small>{{ $l }}</small><strong>{{ number_format($stats[$k]??0) }}</strong></div></div>
@endforeach
</div>

<div class="admin-panel">
<form method="GET" class="admin-toolbar" data-auto-filter>
<div class="search-box"><i class="fas fa-search"></i><input name="search" value="{{ request('search') }}" placeholder="Search learner name, email or ID..."></div>
<select name="course_id"><option value="">All courses</option>@foreach($courses as $course)<option value="{{ $course->id }}" @selected((string)request('course_id')===(string)$course->id)>{{ $course->title }}</option>@endforeach</select>
<select name="cohort_id"><option value="">All cohorts</option>@foreach($cohorts as $cohort)<option value="{{ $cohort->id }}" @selected((string)request('cohort_id')===(string)$cohort->id)>{{ $cohort->name }}</option>@endforeach</select>
<select name="status"><option value="">All statuses</option>@foreach(['enrolled','in_progress','completed','withdrawn','failed'] as $status)<option value="{{ $status }}" @selected(request('status')===$status)>{{ ucwords(str_replace('_',' ',$status)) }}</option>@endforeach</select>
<button class="btn btn-primary btn-sm">Apply</button><a href="{{ route('admin.elearning.enrolments.index') }}" class="btn btn-outline btn-sm">Reset</a>
</form>

@php
$bulkRoute = route('admin.elearning.enrolments.bulk-destroy');
$bulkTableId = 'enrolmentsTable';
@endphp
@include('partials.admin-bulk-bar', ['bulkRoute' => $bulkRoute, 'bulkTableId' => $bulkTableId])

<div class="admin-table-wrap"><table class="admin-table" id="{{ $bulkTableId }}"><thead><tr><th style="width:34px"><input type="checkbox" data-select-all data-bulk-target="#{{ $bulkTableId }}-bar" aria-label="Select all"></th><th>No.</th><th>Learner</th><th>Course</th><th>Cohort</th><th>Status</th><th>Enrolled</th><th class="table-actions">Actions</th></tr></thead><tbody>
@forelse($enrolments as $enrolment)
<tr>
<td><input type="checkbox" data-row-select value="{{ $enrolment->id }}" aria-label="Select {{ $enrolment->user?->name ?: 'enrolment' }}"></td>
<td>{{ $enrolments->firstItem() + $loop->index }}</td>
<td><strong>{{ $enrolment->user?->name ?: '-' }}</strong><small class="admin-cell-hint">{{ $enrolment->user?->email }}</small><small class="admin-cell-hint">Participant ID: {{ $enrolment->enrolment_code }}</small></td>
<td>{{ $enrolment->course?->title ?: '-' }}</td>
<td>{{ $enrolment->cohort?->name ?: '-' }}</td>
<td><span class="status-chip {{ in_array($enrolment->status,['completed','enrolled','in_progress']) ? 'active':'inactive' }}">{{ ucwords(str_replace('_',' ',$enrolment->status)) }}</span></td>
<td>{{ optional($enrolment->enrolled_at)->format('d M Y') ?: '-' }}</td>
<td class="table-actions"><div class="action-group">
<button type="button" class="btn-icon" data-modal-open="editEnrolment{{ $enrolment->id }}"><i class="fas fa-pen"></i></button>
<button type="button" class="btn-icon danger" data-modal-open="deleteEnrolment{{ $enrolment->id }}"><i class="fas fa-trash"></i></button>
</div></td>
</tr>
@empty<tr><td colspan="8"><div class="admin-empty">No enrolments found.</div></td></tr>@endforelse
</tbody></table></div><div class="admin-pagination">{{ $enrolments->links() }}</div>
</div>

<div class="eh-modal" id="addEnrolment" aria-hidden="true"><div class="eh-modal-dialog">
<div class="eh-modal-header"><div><h2>Add Enrolment</h2><p>Assign a participant to a course and optional cohort.</p></div><button type="button" class="eh-modal-close" data-modal-close><i class="fas fa-xmark"></i></button></div>
<form method="POST" action="{{ route('admin.elearning.enrolments.store') }}">@csrf
<div class="eh-modal-body"><div class="modal-grid">
<div class="form-group full"><label>Learner *</label><select name="user_id" required><option value="">Select participant</option>@foreach($learners as $learner)<option value="{{ $learner->id }}">{{ $learner->name }} · {{ $learner->email }}</option>@endforeach</select></div>
<div class="form-group"><label>Course *</label><select name="course_id" required><option value="">Select course</option>@foreach($courses as $course)<option value="{{ $course->id }}">{{ $course->title }}</option>@endforeach</select></div>
<div class="form-group"><label>Cohort</label><select name="cohort_id"><option value="">No cohort</option>@foreach($cohorts as $cohort)<option value="{{ $cohort->id }}">{{ $cohort->name }}</option>@endforeach</select></div>
<div class="form-group"><label>Status</label><select name="status">@foreach(['enrolled','in_progress','completed','withdrawn','failed'] as $status)<option value="{{ $status }}">{{ ucwords(str_replace('_',' ',$status)) }}</option>@endforeach</select></div>
</div></div>
<div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Cancel</button><button class="btn btn-primary">Save Enrolment</button></div></form></div></div>

@foreach($enrolments as $enrolment)
<div class="eh-modal" id="editEnrolment{{ $enrolment->id }}" aria-hidden="true"><div class="eh-modal-dialog">
<div class="eh-modal-header"><div><h2>Edit Enrolment</h2><p>{{ $enrolment->user?->name }} · {{ $enrolment->course?->title }}</p></div><button type="button" class="eh-modal-close" data-modal-close><i class="fas fa-xmark"></i></button></div>
<form method="POST" action="{{ route('admin.elearning.enrolments.update',$enrolment) }}">@csrf @method('PUT')
<div class="eh-modal-body"><div class="modal-grid">
<div class="form-group full"><label>Course</label><select name="course_id">@foreach($courses as $course)<option value="{{ $course->id }}" @selected((string)$enrolment->course_id===(string)$course->id)>{{ $course->title }}</option>@endforeach</select><small class="form-hint">Choosing another course moves the participant: the current enrolment is kept as withdrawn and a new one is created.</small></div>
<div class="form-group"><label>Cohort</label><select name="cohort_id"><option value="">No cohort</option>@foreach($cohorts as $cohort)<option value="{{ $cohort->id }}" @selected((string)$enrolment->cohort_id===(string)$cohort->id)>{{ $cohort->name }}</option>@endforeach</select></div>
<div class="form-group"><label>Status *</label><select name="status" required>@foreach(['enrolled','in_progress','completed','withdrawn','failed'] as $status)<option value="{{ $status }}" @selected($enrolment->status===$status)>{{ ucwords(str_replace('_',' ',$status)) }}</option>@endforeach</select></div>
</div></div>
<div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Cancel</button><button class="btn btn-primary">Save Changes</button></div></form></div></div>

<div class="eh-modal" id="deleteEnrolment{{ $enrolment->id }}" aria-hidden="true"><div class="eh-modal-dialog eh-modal-sm">
<div class="eh-modal-header"><div><h2>Remove Enrolment?</h2><p>{{ $enrolment->user?->name }}</p></div><button type="button" class="eh-modal-close" data-modal-close><i class="fas fa-xmark"></i></button></div>
<div class="eh-modal-body"><p>This removes the enrolment record. Use Withdrawn instead when history should remain.</p></div>
<div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Cancel</button><form method="POST" action="{{ route('admin.elearning.enrolments.destroy',$enrolment) }}">@csrf @method('DELETE')<button class="btn btn-danger">Remove</button></form></div>
</div></div>
@endforeach
@endsection
