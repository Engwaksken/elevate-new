@extends('layouts.admin')
@section('title','Requisitions | ElevateHer360 Administration')
@section('content')
@php
    $user = auth()->user();
    $canApprove = \App\Support\FinanceAccess::canApprove($user);
    $canManage = \App\Support\FinanceAccess::canManage($user);
    $labels = ['draft' => 'Draft', 'submitted' => 'Awaiting approval', 'approved' => 'Approved', 'rejected' => 'Rejected', 'paid' => 'Paid'];
@endphp
<div class="admin-page-header">
    <div><span class="admin-eyebrow">Finance</span><h1>Requisitions</h1><p>Staff request money against an activity budget line. Approve within the available budget, then pay through a payment voucher.</p></div>
    <div class="admin-page-actions">@if($canManage)<button type="button" class="btn btn-primary" data-modal-open="newRequisition"><i class="fas fa-plus" aria-hidden="true"></i> New requisition</button>@endif</div>
</div>
@include('admin.finance.partials.nav')

<div class="admin-stats-grid compact">
    @foreach($labels as $k => $label)
        <a class="admin-stat" href="{{ route('admin.finance.requisitions.index', ['status' => $k]) }}" style="text-decoration:none;color:inherit"><span class="admin-stat-icon"><i class="fas fa-file-invoice-dollar" aria-hidden="true"></i></span><div><small>{{ $label }}</small><strong>{{ number_format($stats[$k] ?? 0) }}</strong></div></a>
    @endforeach
</div>

<div class="admin-panel">
<form method="GET" class="admin-toolbar" data-auto-filter>
    <div class="search-box"><i class="fas fa-magnifying-glass" aria-hidden="true"></i><input name="search" value="{{ request('search') }}" placeholder="Search number, purpose, payee or requester..." aria-label="Search"></div>
    <select name="status" aria-label="Status"><option value="">All statuses</option>@foreach($labels as $k => $label)<option value="{{ $k }}" @selected(request('status') === $k)>{{ $label }}</option>@endforeach</select>
    <select name="type" aria-label="Type"><option value="">All types</option>@foreach(\App\Models\FinanceRequisition::TYPES as $k => $label)<option value="{{ $k }}" @selected(request('type') === $k)>{{ $label }}</option>@endforeach</select>
    <button class="btn btn-primary btn-sm">Apply</button><a href="{{ route('admin.finance.requisitions.index') }}" class="btn btn-outline btn-sm">Reset</a>
</form>
<div class="admin-table-wrap"><table class="admin-table">
<thead><tr><th>Requisition</th><th>Requester</th><th>Activity / budget line</th><th>Amount</th><th>Status</th><th class="table-actions">Actions</th></tr></thead>
<tbody>
@forelse($requisitions as $requisition)
    @php $available = $requisition->budgetLine ? ($positions[$requisition->budget_line_id]['available'] ?? null) : null; @endphp
    <tr>
        <td><strong>{{ $requisition->requisition_number }}</strong><small class="admin-cell-hint">{{ \App\Models\FinanceRequisition::TYPES[$requisition->type] ?? $requisition->type }} · {{ \Illuminate\Support\Str::limit($requisition->purpose, 70) }}</small></td>
        <td>{{ $requisition->requester?->name }}<small class="admin-cell-hint">{{ optional($requisition->submitted_at ?? $requisition->created_at)->format('d M Y') }}@if($requisition->needed_by) · needed {{ $requisition->needed_by->format('d M') }}@endif</small></td>
        <td>{{ $requisition->activity?->title ?? '-' }}<small class="admin-cell-hint">{{ $requisition->budgetLine?->label() }}@if($available !== null) · {{ number_format($available, 0) }} available @endif</small></td>
        <td>{{ $requisition->currency }} {{ number_format((float) $requisition->amount, 2) }}</td>
        <td><span class="status-chip {{ $requisition->status === 'submitted' ? 'pending' : $requisition->status }}">{{ $labels[$requisition->status] ?? $requisition->status }}</span>@if($requisition->reviewer)<small class="admin-cell-hint">by {{ $requisition->reviewer->name }}</small>@endif</td>
        <td class="table-actions"><div class="action-group">
            <button type="button" class="btn-icon" data-modal-open="req{{ $requisition->id }}" aria-label="View {{ $requisition->requisition_number }}" title="View"><i class="fas fa-eye" aria-hidden="true"></i></button>
            @if($requisition->status === 'submitted' && $canApprove && \App\Support\FinanceAccess::isIndependent($user, $requisition->requester_user_id))
                <button type="button" class="btn btn-primary btn-sm" data-modal-open="req{{ $requisition->id }}">Review</button>
            @endif
            @if($requisition->status === 'approved' && $requisition->vouchers->where('status', '!=', 'cancelled')->isEmpty())
                <a class="btn btn-outline btn-sm" href="{{ route('admin.finance.vouchers.index', ['from_requisition' => $requisition->id]) }}">Pay</a>
            @endif
        </div></td>
    </tr>
@empty
    <tr><td colspan="6"><div class="admin-empty">No requisitions found.</div></td></tr>
@endforelse
</tbody></table></div>
<div class="admin-pagination">{{ $requisitions->links() }}</div>
</div>

@foreach($requisitions as $requisition)
<div class="eh-modal" id="req{{ $requisition->id }}" aria-hidden="true"><div class="eh-modal-dialog eh-modal-lg">
<div class="eh-modal-header"><div><h2>{{ $requisition->requisition_number }}</h2><p>{{ \App\Models\FinanceRequisition::TYPES[$requisition->type] ?? '' }} · {{ $requisition->requester?->name }}</p></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>
<div class="eh-modal-body">
    <p style="white-space:pre-line">{{ $requisition->purpose }}</p>
    <p><strong>Pay to:</strong> {{ $requisition->payee_name ?: $requisition->requester?->name }} · <strong>Budget line:</strong> {{ $requisition->budgetLine?->label() ?? '-' }}</p>
    @include('finance.partials.requisition-items')
    <p><strong>Total {{ $requisition->currency }} {{ number_format((float) $requisition->amount, 2) }}</strong></p>
    @if($requisition->review_notes)<p class="form-hint">Review notes: {{ $requisition->review_notes }}</p>@endif
    @if($requisition->status === 'submitted' && $canApprove && \App\Support\FinanceAccess::isIndependent($user, $requisition->requester_user_id))
        <form method="POST" action="{{ route('admin.finance.requisitions.decide', $requisition) }}">@csrf
            <div class="form-group"><label for="notes{{ $requisition->id }}">Notes (required to reject)</label><textarea id="notes{{ $requisition->id }}" name="review_notes" rows="2"></textarea></div>
            <div style="display:flex;gap:8px;justify-content:flex-end"><button class="btn btn-outline" name="decision" value="rejected">Reject</button><button class="btn btn-primary" name="decision" value="approved">Approve</button></div>
        </form>
    @endif
</div></div></div>
@endforeach

@if($canManage)
<div class="eh-modal" id="newRequisition" aria-hidden="true"><div class="eh-modal-dialog eh-modal-lg">
<div class="eh-modal-header"><div><h2>New requisition</h2><p>Raised in your name and submitted straight for approval.</p></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>
<form method="POST" action="{{ route('admin.finance.requisitions.store') }}">@csrf
<div class="eh-modal-body">@include('finance.partials.requisition-form', ['prefix' => 'fin-req'])</div>
<div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Cancel</button><button class="btn btn-primary">Submit</button></div>
</form></div></div>
@endif
@endsection
