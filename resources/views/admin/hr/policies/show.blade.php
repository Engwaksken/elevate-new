@extends('layouts.admin')
@section('title',$policy->title.' | Policies')
@section('content')
@php
    $canManage = auth()->user()->hasPermission('hr.manage');
    $total = $policy->assignments->count();
    $waiting = $counts['submitted'] ?? 0;
    $unsigned = ($counts['pending'] ?? 0) + ($counts['returned'] ?? 0);
    $canApprove = $canManage && $rows->contains('status', 'submitted');
@endphp
<div class="admin-page-header">
    <div>
        <span class="admin-eyebrow"><a href="{{ route('admin.hr.policies.index') }}">Policies</a></span>
        <h1>{{ $policy->title }}</h1>
        <p>{{ collect([$policy->category, $policy->version ? 'v'.$policy->version : null, $policy->effective_date ? 'Effective '.$policy->effective_date->format('d M Y') : null])->filter()->join(' · ') }}
            <span class="status-chip {{ $policy->is_active ? 'active' : 'inactive' }}">{{ $policy->is_active ? 'Active' : 'Archived' }}</span></p>
    </div>
    <div class="admin-page-actions">
        @if($policy->file_path)<a href="{{ route('admin.hr.policies.file', $policy) }}" class="btn btn-outline"><i class="fas fa-file-arrow-down" aria-hidden="true"></i> Document</a>@endif
        @if($canManage)<button type="button" class="btn btn-primary" data-modal-open="editPolicy"><i class="fas fa-pen" aria-hidden="true"></i> Edit</button>@endif
    </div>
</div>
@include('admin.hr.partials.nav')
@if($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif

@if(! $policy->requires_acknowledgement)
<div class="alert alert-info" role="status">This policy is for information: all staff can read it and nobody has to sign it.</div>
@else
<div class="admin-stats-grid compact">
    @foreach([['Staff', $total, 'fa-users'], ['Waiting for your approval', $waiting, 'fa-file-signature'], ['Approved', $counts['approved'] ?? 0, 'fa-circle-check'], ['Not signed yet', $unsigned, 'fa-hourglass-half'], ['Overdue', $policy->assignments->filter->isOverdue()->count(), 'fa-triangle-exclamation']] as [$label, $value, $icon])
    <div class="admin-stat"><span class="admin-stat-icon"><i class="fas {{ $icon }}" aria-hidden="true"></i></span><div><small>{{ $label }}</small><strong>{{ $value }}</strong></div></div>
    @endforeach
</div>

<div class="admin-panel">
    <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap">
        <nav class="admin-tab-nav" aria-label="Filter by status" style="margin:0">
            @foreach(['' => 'All', 'submitted' => 'To approve', 'pending' => 'Not signed', 'returned' => 'Sent back', 'approved' => 'Approved'] as $key => $label)
                <a href="{{ route('admin.hr.policies.show', array_filter([$policy, 'status' => $key])) }}" class="admin-tab-button {{ (string) $status === $key ? 'active' : '' }}" @if((string) $status === $key) aria-current="page" @endif style="text-decoration:none">{{ $label }} ({{ $key === '' ? $total : ($counts[$key] ?? 0) }})</a>
            @endforeach
        </nav>
        <div style="display:flex;gap:8px;flex-wrap:wrap">
            @if($canManage && $policy->is_active && $unsigned > 0)
                <form method="POST" action="{{ route('admin.hr.policies.remind', $policy) }}">@csrf<button class="btn btn-outline btn-sm"><i class="fas fa-bell" aria-hidden="true"></i> Remind {{ $unsigned }} who {{ $unsigned === 1 ? 'has' : 'have' }} not signed</button></form>
            @endif
            @if($canApprove)
                <form method="POST" action="{{ route('admin.hr.policies.review', $policy) }}" id="approvePolicies">@csrf<input type="hidden" name="decision" value="approve"><button class="btn btn-primary btn-sm"><i class="fas fa-check" aria-hidden="true"></i> Approve selected</button></form>
            @endif
        </div>
    </div>
    <div class="admin-table-wrap" style="margin-top:10px"><table class="admin-table">
        <thead><tr>@if($canApprove)<th style="width:34px"><input type="checkbox" aria-label="Select all waiting for approval" onclick="document.querySelectorAll('[form=approvePolicies]').forEach(c => c.checked = this.checked)"></th>@endif<th>Staff member</th><th>Status</th><th>Signed</th><th>Signed copy</th><th>Due</th><th>Reviewed</th>@if($canApprove)<th class="table-actions">Actions</th>@endif</tr></thead>
        <tbody>
        @forelse($rows as $a)
            <tr>
                @if($canApprove)<td>@if($a->status === 'submitted')<input type="checkbox" form="approvePolicies" name="assignment_ids[]" value="{{ $a->id }}" aria-label="Select {{ $a->user?->name }}">@endif</td>@endif
                <td><strong>{{ $a->user?->name ?? 'Removed user' }}</strong><small class="admin-cell-hint">{{ $a->user?->email }}</small></td>
                <td><span class="status-chip {{ $a->chip() }}">{{ $a->statusLabel() }}</span>@if($a->status === 'returned')<small class="admin-cell-hint">{{ $a->review_note }}</small>@elseif($a->status === 'pending')<small class="admin-cell-hint">{{ $a->viewed_at ? 'Opened '.$a->viewed_at->format('d M Y') : 'Not opened' }}{{ $a->reminders_sent ? ' · reminded '.$a->reminders_sent.'x' : '' }}</small>@endif</td>
                <td>{{ $a->acknowledged_at?->format('d M Y H:i') ?? '-' }}</td>
                <td>@if($a->signed_path)<a href="{{ route('admin.hr.policies.signed', [$policy, $a]) }}"><i class="fas fa-file-arrow-down" aria-hidden="true"></i> {{ $a->signed_name }}</a>@else - @endif</td>
                <td>{{ $a->due_date?->format('d M Y') ?? '-' }}@if($a->isOverdue())<small class="admin-cell-hint" style="color:#b42318">overdue</small>@endif</td>
                <td>@if($a->reviewed_at){{ $a->reviewed_at->format('d M Y') }}<small class="admin-cell-hint">{{ $a->reviewer?->name }}</small>@else - @endif</td>
                @if($canApprove)
                <td class="table-actions">@if($a->status === 'submitted')<div class="action-group">
                    <form method="POST" action="{{ route('admin.hr.policies.review', $policy) }}">@csrf<input type="hidden" name="decision" value="approve"><input type="hidden" name="assignment_ids[]" value="{{ $a->id }}"><button class="btn btn-primary btn-sm">Approve</button></form>
                    <button type="button" class="btn btn-outline btn-sm" data-modal-open="returnSigned" onclick="document.getElementById('ret-id').value='{{ $a->id }}';document.getElementById('ret-name').textContent=this.dataset.name" data-name="{{ $a->user?->name }}">Send back</button>
                </div>@endif</td>
                @endif
            </tr>
        @empty
            <tr><td colspan="8"><div class="admin-empty">{{ $status ? 'Nobody in this list.' : 'No active staff yet.' }}</div></td></tr>
        @endforelse
        </tbody>
    </table></div>
</div>
@endif

@if($policy->body)
<div class="admin-panel" data-no-collapse><h2 style="margin-top:0;font-size:1.05rem">Policy text</h2><div style="white-space:pre-line">{{ $policy->body }}</div></div>
@endif

@if($canApprove)
<div class="eh-modal" id="returnSigned" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="ret-title"><div class="eh-modal-dialog eh-modal-sm">
    <div class="eh-modal-header"><div><h2 id="ret-title">Send back to sign again</h2><p id="ret-name"></p></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>
    <form method="POST" action="{{ route('admin.hr.policies.review', $policy) }}">@csrf
        <input type="hidden" name="decision" value="return"><input type="hidden" name="assignment_ids[]" id="ret-id">
        <div class="eh-modal-body"><div class="form-group"><label for="ret-reason">What should they correct? *</label><textarea id="ret-reason" name="reason" rows="3" maxlength="1000" required placeholder="e.g. The last page is not signed"></textarea></div></div>
        <div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Cancel</button><button class="btn btn-primary">Send back</button></div>
    </form>
</div></div>
@endif

@if($canManage)
<div class="eh-modal" id="editPolicy" aria-hidden="true"><div class="eh-modal-dialog eh-modal-lg">
    <div class="eh-modal-header"><div><h2>Edit policy</h2></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>
    <form method="POST" action="{{ route('admin.hr.policies.update', $policy) }}" enctype="multipart/form-data">@csrf @method('PUT')
        <div class="eh-modal-body">@include('admin.hr.policies._fields', ['policy' => $policy])</div>
        <div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Cancel</button><button class="btn btn-primary">Save</button></div>
    </form>
</div></div>
@endif
@endsection
