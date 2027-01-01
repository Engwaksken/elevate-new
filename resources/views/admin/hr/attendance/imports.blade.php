@extends('layouts.admin')
@section('title','Clock files | ElevateHer360 Administration')
@section('content')
<div class="admin-page-header"><div><span class="admin-eyebrow">Staff Attendance</span><h1>Clock files</h1><p>Upload the CSV file exported from the clocking device. A timecard report is imported straight away and shows who clocked in. Other files ask you to check the columns first.</p></div>
<div class="admin-page-actions"><x-export-buttons :formats="[]"><a href="{{ route('admin.hr.attendance.imports.template') }}"><i class="fas fa-download" aria-hidden="true"></i> Example file</a></x-export-buttons>@if($manages && $imports->total())<button type="button" class="btn btn-danger" data-modal-open="delete-uploads"><i class="fas fa-trash" aria-hidden="true"></i> Delete all uploads</button>@endif</div></div>
@include('admin.hr.attendance._nav')
@if($errors->any())<div class="alert alert-danger" role="alert">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
<section class="admin-panel" style="margin-bottom:16px"><form method="POST" action="{{ route('admin.hr.attendance.imports.store') }}" enctype="multipart/form-data">@csrf
    <div class="form-group"><label for="clock-file">Clock files *</label><x-many-files name="file" id="clock-file" accept=".csv,.txt" required /><small class="form-hint">You can choose several. CSV, each up to 5 MB and {{ number_format(\App\Services\Attendance\AttendanceImporter::MAX_ROWS) }} rows. Do not include fingerprint or face data: only the columns you choose are kept.</small><small class="form-hint">Both kinds of file work: the NGTeco "Timecard Report" saved as CSV, or a plain table with one row for each clock time or day.</small></div>
    <button class="btn btn-primary">Upload</button></form></section>
@if($unmatched)<div class="alert alert-warning" role="status">{{ $unmatched }} people on the device are not matched to a staff member yet. <a href="{{ route('admin.hr.attendance.numbers') }}">Match them</a>.</div>@endif
<div class="admin-panel">@if($manages)@include('partials.admin-bulk-bar', ['bulkRoute' => route('admin.hr.attendance.imports.destroy-selected'), 'bulkTableId' => 'clockFiles', 'bulkConfirm' => 'Delete {count} clock file(s) and the clock times that came from them? This cannot be undone.'])@endif
<div class="admin-table-wrap"><table class="admin-table" id="clockFiles"><thead><tr>@if($manages)<th style="width:34px"><input type="checkbox" data-select-all data-bulk-target="#clockFiles-bar" aria-label="Select all files on this page"></th>@endif<th>File</th><th>Days</th><th>New</th><th>Duplicate</th><th>Not usable</th><th>Status</th><th class="table-actions">Action</th></tr></thead><tbody>
@forelse($imports as $i)<tr>@if($manages)<td><input type="checkbox" data-row-select value="{{ $i->id }}" aria-label="Select {{ $i->file_name }}"></td>@endif<td><strong>{{ $i->file_name }}</strong><small class="admin-cell-hint">{{ $i->user?->name }}, {{ $i->created_at->format('d M Y H:i') }}</small></td><td>{{ $i->period_start ? $i->period_start->format('d M').' to '.$i->period_end->format('d M Y') : '-' }}</td><td>{{ $i->rows_accepted }}</td><td>{{ $i->rows_duplicate }}</td><td>{{ $i->rows_rejected }}</td>
<td><span class="status-chip {{ $i->status === 'imported' ? 'approved' : 'pending' }}">{{ \App\Models\AttendanceImport::STATUS_LABELS[$i->status] }}</span></td><td class="table-actions"><a class="btn {{ $i->status === 'imported' ? 'btn-outline' : 'btn-primary' }} btn-sm" href="{{ route('admin.hr.attendance.imports.show', $i) }}">{{ $i->status === 'imported' ? 'View attendance' : 'Continue' }}</a></td></tr>
@empty<tr><td colspan="{{ $manages ? 8 : 7 }}"><div class="admin-empty">No files yet.</div></td></tr>@endforelse
</tbody></table></div><div class="admin-pagination">{{ $imports->links() }}</div></div>
@if($manages && $imports->total())
<div class="eh-modal" id="delete-uploads" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="delete-uploads-title"><div class="eh-modal-dialog"><div class="eh-modal-header"><div><h2 id="delete-uploads-title">Delete all uploaded attendance</h2><p>This cannot be undone.</p></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>
<form method="POST" action="{{ route('admin.hr.attendance.imports.destroy-all') }}">@csrf @method('DELETE')<div class="eh-modal-body">
    <p>This deletes, for every staff member, all clock files and {{ number_format($times) }} clock time(s). Draft reports made from them are deleted too.</p>
    <p>Kept: verified and released reports, device numbers, corrections and settings.</p>
    <div class="form-group"><label for="delete-confirm">Type DELETE to confirm *</label><input id="delete-confirm" name="confirm" required pattern="DELETE" autocomplete="off" placeholder="DELETE"><small class="form-hint">In capital letters.</small></div>
</div><div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Cancel</button><button class="btn btn-danger">Delete all</button></div></form></div></div>
@endif
@endsection
