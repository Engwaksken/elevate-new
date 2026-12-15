@extends('layouts.admin')
@section('title','My Requisitions | ElevateHer360')
@section('content')
@php $labels = ['draft' => 'Draft', 'submitted' => 'Awaiting approval', 'approved' => 'Approved', 'rejected' => 'Rejected', 'paid' => 'Paid']; @endphp
<div class="admin-page-header">
    <div><span class="admin-eyebrow">Self-service</span><h1>My Requisitions</h1><p>Request a payment, cash advance or reimbursement against an activity budget line. Finance approves it, then pays it with a payment voucher.</p></div>
    <div class="admin-page-actions"><button type="button" class="btn btn-primary" data-modal-open="newRequisition"><i class="fas fa-plus" aria-hidden="true"></i> New requisition</button></div>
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
        <td><span class="status-chip {{ $requisition->status === 'submitted' ? 'pending' : $requisition->status }}">{{ $labels[$requisition->status] ?? $requisition->status }}</span>@if($requisition->review_notes)<small class="admin-cell-hint">{{ $requisition->review_notes }}</small>@endif</td>
        <td class="table-actions"><div class="action-group">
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

<div class="eh-modal" id="newRequisition" aria-hidden="true"><div class="eh-modal-dialog eh-modal-lg">
<div class="eh-modal-header"><div><h2>New requisition</h2><p>The amount must fit within what is left on the budget line.</p></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>
<form method="POST" action="{{ route('staff.requisitions.store') }}">@csrf
<div class="eh-modal-body">@include('finance.partials.requisition-form', ['prefix' => 'my-req'])</div>
<div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Cancel</button><button class="btn btn-outline" name="submit_now" value="0">Save draft</button><button class="btn btn-primary" name="submit_now" value="1">Submit for approval</button></div>
</form></div></div>
@if($errors->any())<script>document.addEventListener('DOMContentLoaded', () => document.querySelector('[data-modal-open="newRequisition"]')?.click());</script>@endif
@endsection
