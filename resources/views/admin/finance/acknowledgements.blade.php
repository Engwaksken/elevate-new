@extends('layouts.admin')
@section('title','Acknowledgements | ElevateHer360 Administration')
@section('content')
@php
    $user = auth()->user();
    $canCheck = $user->hasAnyPermission(['finance.manage', 'finance.approve']);
    $chip = ['pending' => 'pending', 'received' => 'submitted', 'verified' => 'active', 'queried' => 'rejected'];
@endphp
<div class="admin-page-header">
    <div><span class="admin-eyebrow">Finance</span><h1>Acknowledgement forms</h1><p>Payees sign an acknowledgement form for money received from an advance. Check each signed form against its amount; checked forms account for the advance.</p></div>
    <div class="admin-page-actions"><a class="btn btn-outline" href="{{ route('admin.finance.acknowledgements.blank') }}"><i class="fas fa-file-signature" aria-hidden="true"></i> Blank form</a>@if(\App\Support\FinanceAccess::canManage($user))<button type="button" class="btn btn-primary" data-modal-open="newAcks"><i class="fas fa-plus" aria-hidden="true"></i> Record forms</button>@endif</div>
</div>
@include('admin.finance.partials.nav')
@if($errors->any())<div class="alert alert-danger" role="alert">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif

<div class="admin-stats-grid compact">
    @foreach(\App\Models\PaymentAcknowledgement::STATUS_LABELS as $k => $label)
        <a class="admin-stat" href="{{ route('admin.finance.acknowledgements.index', ['status' => $k]) }}" style="text-decoration:none;color:inherit"><span class="admin-stat-icon"><i class="fas fa-file-signature" aria-hidden="true"></i></span><div><small>{{ $label }}</small><strong>{{ number_format($stats[$k] ?? 0) }}</strong></div></a>
    @endforeach
</div>

@if($filterRequisition)
<div class="admin-panel" style="margin-bottom:16px">
    <h2 style="margin-top:0;font-size:1.05rem">{{ $filterRequisition->requisition_number }} · {{ \Illuminate\Support\Str::limit($filterRequisition->purpose, 90) }}</h2>
    @include('finance.partials.acknowledgements-panel', ['requisition' => $filterRequisition->load('acknowledgements', 'requester:id,name', 'conceptNote', 'activity:id,title')])
</div>
@endif

<div class="admin-panel">
<form method="GET" class="admin-toolbar" data-auto-filter>
    <div class="search-box"><i class="fas fa-magnifying-glass" aria-hidden="true"></i><input name="search" value="{{ request('search') }}" placeholder="Search payee, event or reference..." aria-label="Search"></div>
    <select name="status" aria-label="Status"><option value="">All statuses</option>@foreach(\App\Models\PaymentAcknowledgement::STATUS_LABELS as $k => $label)<option value="{{ $k }}" @selected(request('status') === $k)>{{ $label }}</option>@endforeach</select>
    @if(request('requisition'))<input type="hidden" name="requisition" value="{{ request('requisition') }}">@endif
    <button class="btn btn-primary btn-sm">Apply</button><a href="{{ route('admin.finance.acknowledgements.index') }}" class="btn btn-outline btn-sm">Reset</a>
</form>
<div class="admin-table-wrap"><table class="admin-table">
<thead><tr><th>Form</th><th>Payee</th><th>Event</th><th>Amount</th><th>Requisition</th><th>Status</th><th class="table-actions">Check</th></tr></thead>
<tbody>
@forelse($acknowledgements as $ack)
    @php $independent = \App\Support\FinanceAccess::isIndependent($user, $ack->created_by) && \App\Support\FinanceAccess::isIndependent($user, $ack->requisition?->requester_user_id); @endphp
    <tr>
        <td><strong>{{ $ack->reference_number }}</strong><small class="admin-cell-hint"><a href="{{ route('admin.finance.acknowledgements.pdf', $ack) }}">Form PDF</a>@if($ack->signed_document_path) · <a href="{{ route('admin.finance.acknowledgements.document', $ack) }}">Signed copy</a>@endif</small></td>
        <td>{{ $ack->payee_name }}<small class="admin-cell-hint">{{ $ack->payee_phone ?: $ack->payee_address }}</small></td>
        <td>{{ $ack->event_name }}<small class="admin-cell-hint">{{ $ack->location }}{{ $ack->event_date ? ' · '.$ack->event_date->format('d M Y') : '' }}</small></td>
        <td>{{ $ack->currency }} {{ number_format((float) $ack->amount, 0) }}</td>
        <td>@if($ack->requisition)<a href="{{ route('admin.finance.acknowledgements.index', ['requisition' => $ack->finance_requisition_id]) }}">{{ $ack->requisition->requisition_number }}</a><small class="admin-cell-hint">{{ $ack->requisition->requester?->name }}</small>@else - @endif</td>
        <td><span class="status-chip {{ $chip[$ack->status] ?? $ack->status }}">{{ \App\Models\PaymentAcknowledgement::STATUS_LABELS[$ack->status] ?? $ack->status }}</span>@if($ack->checker)<small class="admin-cell-hint">by {{ $ack->checker->name }}</small>@endif @if($ack->check_notes)<small class="admin-cell-hint">{{ $ack->check_notes }}</small>@endif</td>
        <td class="table-actions">
            @if($canCheck && $ack->signed_document_path && in_array($ack->status, ['received', 'queried'], true) && $independent)
                <form method="POST" action="{{ route('admin.finance.acknowledgements.check', $ack) }}" style="display:flex;gap:4px;align-items:center;flex-wrap:wrap">@csrf
                    <input name="check_notes" placeholder="Note (required to query)" aria-label="Check note for {{ $ack->payee_name }}" style="max-width:170px">
                    <button class="btn btn-primary btn-sm" name="outcome" value="verified">Checked</button>
                    <button class="btn btn-outline btn-sm" name="outcome" value="queried">Query</button>
                </form>
            @elseif($ack->status === 'pending')<span class="admin-cell-hint">Waiting for signed copy</span>
            @elseif(! $independent && $ack->status !== 'verified')<span class="admin-cell-hint">Another person must check</span>@endif
        </td>
    </tr>
@empty
    <tr><td colspan="7"><div class="admin-empty">No acknowledgement forms yet.</div></td></tr>
@endforelse
</tbody></table></div>
<div class="admin-pagination">{{ $acknowledgements->links() }}</div>
</div>

@if(\App\Support\FinanceAccess::canManage($user))
<div class="eh-modal" id="newAcks" aria-hidden="true"><div class="eh-modal-dialog">
<div class="eh-modal-header"><div><h2>Record acknowledgement forms</h2><p>Choose the approved requisition the payments came from.</p></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>
<form method="GET" action="{{ route('admin.finance.acknowledgements.index') }}"><div class="eh-modal-body">
    <div class="form-group"><label for="pick-req">Requisition</label><select id="pick-req" name="requisition" required><option value="">Choose...</option>@foreach($advances as $r)<option value="{{ $r->id }}">{{ $r->requisition_number }} · {{ $r->requester?->name }} · {{ $r->currency }} {{ number_format((float) $r->amount, 0) }} ({{ $r->acknowledgements->count() }} forms)</option>@endforeach</select></div>
</div><div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Cancel</button><button class="btn btn-primary">Continue</button></div></form>
</div></div>
@endif
@endsection
