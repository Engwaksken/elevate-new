@extends('layouts.admin')
@section('title','My Requisitions | ElevateHer360')
@section('content')
@php $labels = \App\Models\FinanceRequisition::STATUS_LABELS; @endphp
<div class="admin-page-header">
    <div><span class="admin-eyebrow">Self-service</span><h1>My Requisitions</h1><p>Request a payment, cash advance or reimbursement against an activity budget line. Finance reviews it, an approver approves it, then it is paid. Account for advances with signed acknowledgement forms.</p></div>
    <div class="admin-page-actions"><a class="btn btn-outline" href="{{ route('staff.concept-notes.index') }}"><i class="fas fa-file-lines" aria-hidden="true"></i> My concept notes</a><a class="btn btn-outline" href="{{ route('admin.finance.acknowledgements.blank') }}"><i class="fas fa-file-signature" aria-hidden="true"></i> Blank acknowledgement form</a><button type="button" class="btn btn-primary" data-modal-open="newRequisition"><i class="fas fa-plus" aria-hidden="true"></i> New requisition</button></div>
</div>
@if($errors->any())<div class="alert alert-danger" role="alert">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
<div class="admin-stats-grid compact">
    @foreach(['draft' => 'Drafts', 'submitted' => 'Awaiting approval', 'approved' => 'Approved or paid', 'rejected' => 'Rejected'] as $k => $label)
        <div class="admin-stat"><span class="admin-stat-icon"><i class="fas fa-money-check-dollar" aria-hidden="true"></i></span><div><small>{{ $label }}</small><strong>{{ $stats[$k] }}</strong></div></div>
    @endforeach
</div>
<div class="admin-panel">
<div class="admin-table-wrap"><table class="admin-table">
<thead><tr><th>Requisition</th><th>Budget line</th><th>Amount</th><th>Status</th><th class="table-actions"></th></tr></thead>
<tbody>
@forelse($requisitions as $requisition)
    <tr>
        <td><strong>{{ $requisition->requisition_number }}</strong><small class="admin-cell-hint">{{ \App\Models\FinanceRequisition::TYPES[$requisition->type] ?? '' }} · {{ \Illuminate\Support\Str::limit($requisition->purpose, 70) }}</small></td>
        <td>{{ $requisition->budgetLine?->activity?->title }}<small class="admin-cell-hint">{{ $requisition->budgetLine?->label() }}</small></td>
        <td>{{ $requisition->currency }} {{ number_format((float) $requisition->amount, 2) }}</td>
        <td><span class="status-chip {{ in_array($requisition->status, ['submitted', 'reviewed'], true) ? 'pending' : $requisition->status }}">{{ $labels[$requisition->status] ?? $requisition->status }}</span>@if($requisition->review_notes)<small class="admin-cell-hint">{{ $requisition->review_notes }}</small>@endif</td>
        <td class="table-actions"><div class="action-group">
            <a class="btn-icon" href="{{ route('admin.finance.requisitions.pdf', $requisition) }}" title="Requisition form (PDF)" aria-label="Requisition form for {{ $requisition->requisition_number }}"><i class="fas fa-file-pdf" aria-hidden="true"></i></a>
            @if(in_array($requisition->status, ['approved', 'paid'], true))
                <button type="button" class="btn btn-outline btn-sm" data-modal-open="acks{{ $requisition->id }}">Acknowledgements ({{ $requisition->acknowledgements->count() }})</button>
            @endif
            @if($requisition->status === 'draft')
                <form method="POST" action="{{ route('staff.requisitions.submit', $requisition) }}">@csrf<button class="btn btn-primary btn-sm">Submit</button></form>
                <form method="POST" action="{{ route('staff.requisitions.destroy', $requisition) }}" onsubmit="return confirm('Delete this draft?')">@csrf @method('DELETE')<button class="btn-icon danger" aria-label="Delete draft {{ $requisition->requisition_number }}" title="Delete"><i class="fas fa-trash" aria-hidden="true"></i></button></form>
            @endif
        </div></td>
    </tr>
@empty
    <tr><td colspan="5"><div class="admin-empty">You have no requisitions yet.</div></td></tr>
@endforelse
</tbody></table></div>
<div class="admin-pagination">{{ $requisitions->links() }}</div>
</div>

@foreach($requisitions as $requisition)
    @if(in_array($requisition->status, ['approved', 'paid'], true))
    <div class="eh-modal" id="acks{{ $requisition->id }}" aria-hidden="true"><div class="eh-modal-dialog eh-modal-lg">
    <div class="eh-modal-header"><div><h2>Acknowledgement forms</h2><p>{{ $requisition->requisition_number }} · each payee signs a form; upload the signed copies for finance to check.</p></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>
    <div class="eh-modal-body">@include('finance.partials.acknowledgements-panel')</div>
    </div></div>
    @endif
@endforeach

<div class="eh-modal" id="newRequisition" aria-hidden="true"><div class="eh-modal-dialog eh-modal-lg">
<div class="eh-modal-header"><div><h2>New requisition</h2><p>The amount must fit within what is left on the budget line.</p></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>
<form method="POST" action="{{ route('staff.requisitions.store') }}">@csrf
<div class="eh-modal-body">@include('finance.partials.requisition-form', ['prefix' => 'my-req'])</div>
<div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Cancel</button><button class="btn btn-outline" name="submit_now" value="0">Save draft</button><button class="btn btn-primary" name="submit_now" value="1">Submit for approval</button></div>
</form></div></div>
@if($errors->any())<script>document.addEventListener('DOMContentLoaded', () => document.querySelector('[data-modal-open="newRequisition"]')?.click());</script>@endif
@endsection
