@extends('layouts.admin')
@section('title','Concept notes | ElevateHer360 Administration')
@section('content')
@php $chip = ['draft' => 'draft', 'submitted' => 'pending', 'approved' => 'approved', 'returned' => 'rejected', 'rejected' => 'rejected', 'reviewed' => 'pending', 'finance_reviewed' => 'pending', 'finance_approved' => 'pending']; @endphp
<div class="admin-page-header">
    <div><span class="admin-eyebrow">Finance</span><h1>Concept notes</h1><p>Concept notes submitted by staff. Approvers approve them or return them with comments; approved notes can be turned into requisitions and activity budget lines.</p></div>
</div>
@include('admin.finance.partials.nav')
<div class="admin-stats-grid compact">
    @foreach(\App\Models\ConceptNote::STATUS_LABELS as $k => $label)
        @continue($k === 'draft')
        <a class="admin-stat" href="{{ route('admin.finance.concept-notes.index', ['status' => $k]) }}" style="text-decoration:none;color:inherit"><span class="admin-stat-icon"><i class="fas fa-file-lines" aria-hidden="true"></i></span><div><small>{{ $label }}</small><strong>{{ number_format($stats[$k] ?? 0) }}</strong></div></a>
    @endforeach
</div>
<div class="admin-panel">
<form method="GET" action="{{ route('admin.finance.concept-notes.index') }}" class="admin-toolbar" data-auto-filter>
    <div class="search-box"><i class="fas fa-magnifying-glass" aria-hidden="true"></i><input name="search" value="{{ request('search') }}" placeholder="Search title, reference or author..." aria-label="Search"></div>
    <select name="status" aria-label="Status"><option value="">All submitted</option>@foreach(\App\Models\ConceptNote::STATUS_LABELS as $k => $label)@continue($k === 'draft')<option value="{{ $k }}" @selected(request('status') === $k)>{{ $label }}</option>@endforeach</select>
    <button class="btn btn-primary btn-sm">Apply</button><a href="{{ route('admin.finance.concept-notes.index') }}" class="btn btn-outline btn-sm">Reset</a>
</form>
<div class="admin-table-wrap"><table class="admin-table">
<thead><tr><th>Concept note</th><th>Author</th><th>Activity</th><th>Budget</th><th>Status</th><th class="table-actions"></th></tr></thead>
<tbody>
@forelse($notes as $note)
    <tr>
        <td><strong>{{ $note->title }}</strong><small class="admin-cell-hint">{{ $note->reference_number }}{{ $note->subtitle() ? ' · '.$note->subtitle() : '' }}</small></td>
        <td>{{ $note->author?->name }}<small class="admin-cell-hint">{{ $note->submitted_at?->format('d M Y') }}</small></td>
        <td>{{ $note->activity?->title ?? '-' }}</td>
        <td>{{ $note->currency }} {{ number_format((float) $note->total_amount, 0) }}</td>
        <td><span class="status-chip {{ $chip[$note->status] ?? $note->status }}">{{ $note->statusLabel() }}</span>@if($note->reviewer)<small class="admin-cell-hint">by {{ $note->reviewer->name }}</small>@endif</td>
        <td class="table-actions"><div class="action-group">
            <a class="btn-icon" href="{{ route('admin.finance.concept-notes.pdf', $note) }}" title="PDF" aria-label="PDF of {{ $note->reference_number }}"><i class="fas fa-file-pdf" aria-hidden="true"></i></a>
            <a class="btn {{ $note->status === 'submitted' ? 'btn-primary' : 'btn-outline' }} btn-sm" href="{{ route('admin.finance.concept-notes.show', $note) }}" data-record-modal-link>{{ $note->status === 'submitted' && auth()->user()->hasPermission('concept_notes.approve') ? 'Review' : 'Open' }}</a>
        </div></td>
    </tr>
@empty
    <tr><td colspan="6"><div class="admin-empty">No concept notes found.</div></td></tr>
@endforelse
</tbody></table></div>
<div class="admin-pagination">{{ $notes->links() }}</div>
</div>
@include('partials.record-modal-host', ['view' => $dialog, 'data' => $dialogData, 'listUrl' => $dialog ? route('admin.finance.concept-notes.index') : null])
@endsection
