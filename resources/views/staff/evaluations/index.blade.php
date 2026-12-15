@extends('layouts.admin')
@section('title','My Evaluations | ElevateHer360')
@section('content')
<div class="admin-page-header"><div><span class="admin-eyebrow">Self-service</span><h1>My Evaluations</h1><p>Quotation evaluations you were invited to. Score each quotation independently and submit before the due date.</p></div></div>
<div class="admin-panel">
<div class="admin-table-wrap"><table class="admin-table">
<thead><tr><th>Evaluation</th><th>Request</th><th>Due</th><th>Status</th><th class="table-actions"></th></tr></thead>
<tbody>
@forelse($invitations as $invitation)
    @php
        $evaluation = $invitation->evaluation;
        $state = $invitation->hasSubmitted() ? ['Submitted', 'active'] : ($evaluation->isOpen() ? ['To do', 'draft'] : ['Closed', 'inactive']);
    @endphp
    <tr>
        <td><strong>{{ $evaluation->title }}</strong><small class="admin-cell-hint">Invited {{ optional($invitation->invited_at)->format('d M Y') }}</small></td>
        <td>{{ $evaluation->purchaseRequest?->request_number }}<small class="admin-cell-hint">{{ \Illuminate\Support\Str::limit($evaluation->purchaseRequest?->justification, 60) }}</small></td>
        <td>{{ optional($evaluation->due_date)->format('d M Y') ?: '-' }}@if($evaluation->due_date && $evaluation->due_date->isPast() && ! $invitation->hasSubmitted() && $evaluation->isOpen())<small class="admin-cell-hint" style="color:#b42318">Overdue</small>@endif</td>
        <td><span class="status-chip {{ $state[1] }}">{{ $state[0] }}</span></td>
        <td class="table-actions"><a class="btn {{ $state[0] === 'To do' ? 'btn-primary' : 'btn-outline' }} btn-sm" href="{{ route('staff.evaluations.show', $invitation) }}">{{ $state[0] === 'To do' ? 'Score quotations' : 'View' }}</a></td>
    </tr>
@empty
    <tr><td colspan="5"><div class="admin-empty">You have not been invited to any evaluations.</div></td></tr>
@endforelse
</tbody></table></div>
</div>
@endsection
