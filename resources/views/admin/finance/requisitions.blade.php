@extends('layouts.admin')
@section('title','Requisitions | ElevateHer360 Administration')
@section('content')
@php
    $user = auth()->user();
    $canApprove = \App\Support\FinanceAccess::canApprove($user);
    $canManage = \App\Support\FinanceAccess::canManage($user);
    $labels = \App\Models\FinanceRequisition::STATUS_LABELS;
    // Who can act on a requisition at its current step (prepared -> reviewed -> approved).
    $canAct = fn ($r) => \App\Support\FinanceAccess::isIndependent($user, $r->requester_user_id) && (
        ($r->status === 'submitted' && $user->hasPermission('finance.manage'))
        || ($r->status === 'reviewed' && $canApprove && \App\Support\FinanceAccess::isIndependent($user, $r->reviewed_by)));
@endphp
<div class="admin-page-header">
    <div><span class="admin-eyebrow">Finance</span><h1>Requisitions</h1><p>Staff request money against an activity budget line. Finance reviews it, an approver approves it, then it is paid through a payment voucher. Cash advances are accounted for with signed acknowledgement forms.</p></div>
    <div class="admin-page-actions"><a class="btn btn-outline" href="{{ route('admin.finance.acknowledgements.blank') }}"><i class="fas fa-file-signature" aria-hidden="true"></i> Blank acknowledgement form</a>@if($canManage)<button type="button" class="btn btn-primary" data-modal-open="newRequisition"><i class="fas fa-plus" aria-hidden="true"></i> New requisition</button>@endif</div>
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
        <td><strong>{{ $requisition->requisition_number }}</strong><small class="admin-cell-hint">{{ \App\Models\FinanceRequisition::TYPES[$requisition->type] ?? $requisition->type }} · {{ \Illuminate\Support\Str::limit($requisition->purpose, 70) }}@if($requisition->conceptNote) · {{ $requisition->conceptNote->reference_number }}@endif</small></td>
        <td>{{ $requisition->requester?->name }}<small class="admin-cell-hint">{{ optional($requisition->submitted_at ?? $requisition->created_at)->format('d M Y') }}@if($requisition->needed_by) · needed {{ $requisition->needed_by->format('d M') }}@endif</small></td>
        <td>{{ $requisition->activity?->title ?? '-' }}<small class="admin-cell-hint">{{ $requisition->budgetLine?->label() }}@if($available !== null) · {{ number_format($available, 0) }} available @endif</small></td>
        <td>{{ $requisition->currency }} {{ number_format((float) $requisition->amount, 2) }}</td>
        <td><span class="status-chip {{ in_array($requisition->status, ['submitted', 'reviewed'], true) ? 'pending' : $requisition->status }}">{{ $labels[$requisition->status] ?? $requisition->status }}</span>
            @if($requisition->reviewer)<small class="admin-cell-hint">Reviewed: {{ $requisition->reviewer->name }}@if($requisition->approver) · Approved: {{ $requisition->approver->name }}@endif</small>@endif
            @if(in_array($requisition->status, ['approved', 'paid'], true) && $requisition->type !== 'payment')
                @php $accounted = (float) $requisition->acknowledgements->where('status', 'verified')->sum('amount'); @endphp
                <small class="admin-cell-hint">Accounted {{ number_format($accounted, 0) }} / {{ number_format((float) $requisition->amount, 0) }}</small>
            @endif</td>
        <td class="table-actions"><div class="action-group">
            <button type="button" class="btn-icon" data-modal-open="req{{ $requisition->id }}" aria-label="View {{ $requisition->requisition_number }}" title="View"><i class="fas fa-eye" aria-hidden="true"></i></button>
            <a class="btn-icon" href="{{ route('admin.finance.requisitions.pdf', $requisition) }}" title="Requisition form (PDF)" aria-label="Requisition form for {{ $requisition->requisition_number }}"><i class="fas fa-file-pdf" aria-hidden="true"></i></a>
            @if($canAct($requisition))
                <button type="button" class="btn btn-primary btn-sm" data-modal-open="req{{ $requisition->id }}">{{ $requisition->status === 'submitted' ? 'Review' : 'Approve' }}</button>
            @endif
            @if(in_array($requisition->status, ['approved', 'paid'], true))
                <a class="btn btn-outline btn-sm" href="{{ route('admin.finance.acknowledgements.index', ['requisition' => $requisition->id]) }}">Acknowledgements ({{ $requisition->acknowledgements->count() }})</a>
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
    <p><strong>Project code:</strong> {{ $requisition->project_code ?: '-' }} · <strong>Donor code:</strong> {{ $requisition->donor_code ?: '-' }} · <strong>GL code:</strong> {{ $requisition->gl_code ?: '-' }}</p>
    @include('finance.partials.requisition-items')
    <p><strong>Total {{ $requisition->currency }} {{ number_format((float) $requisition->amount, 2) }}</strong></p>
    @if($requisition->review_notes)<p class="form-hint">Review notes: {{ $requisition->review_notes }}</p>@endif
    @if($canAct($requisition))
        <form method="POST" action="{{ route('admin.finance.requisitions.decide', $requisition) }}">@csrf
            <p class="form-hint">{{ $requisition->status === 'submitted' ? 'Step 2 of 3: check codes, amounts and budget, then pass it to an approver.' : 'Step 3 of 3: reviewed by '.$requisition->reviewer?->name.'. Approve to release funds.' }}</p>
            <div class="form-group"><label for="notes{{ $requisition->id }}">Notes (required to reject)</label><textarea id="notes{{ $requisition->id }}" name="review_notes" rows="2"></textarea></div>
            <div style="display:flex;gap:8px;justify-content:flex-end"><button class="btn btn-outline" name="decision" value="rejected">Reject</button><button class="btn btn-primary" name="decision" value="approved">{{ $requisition->status === 'submitted' ? 'Mark reviewed' : 'Approve' }}</button></div>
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
