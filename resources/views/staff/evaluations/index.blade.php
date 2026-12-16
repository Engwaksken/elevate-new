@extends('layouts.admin')
@section('title','My Evaluations | ElevateHer360')
@section('content')
<div class="admin-page-header"><div><span class="admin-eyebrow">Self-service</span><h1>My Evaluations</h1><p>Quotation evaluations you were invited to. Score each quotation independently, then sign and submit before the due date.</p></div></div>
<div class="admin-panel">
<div class="admin-table-wrap"><table class="admin-table">
<thead><tr><th>Evaluation</th><th>Request</th><th>Due</th><th>Status</th><th class="table-actions"></th></tr></thead>
<tbody>
@forelse($invitations as $invitation)
    @php
        $evaluation = $invitation->evaluation;
        $state = $invitation->hasSigned() ? ['Signed', 'active'] : ($invitation->hasSubmitted() ? ['To sign', 'draft'] : ($evaluation->isOpen() ? ['To do', 'draft'] : ['Closed', 'inactive']));
        $act = in_array($state[0], ['To do', 'To sign'], true);
    @endphp
    <tr>
        <td><strong>{{ $evaluation->title }}</strong><small class="admin-cell-hint">Invited {{ optional($invitation->invited_at)->format('d M Y') }}</small></td>
        <td>{{ $evaluation->purchaseRequest?->request_number }}<small class="admin-cell-hint">{{ \Illuminate\Support\Str::limit($evaluation->purchaseRequest?->justification, 60) }}</small></td>
        <td>{{ optional($evaluation->due_date)->format('d M Y') ?: '-' }}@if($evaluation->due_date && $evaluation->due_date->isPast() && ! $invitation->hasSubmitted() && $evaluation->isOpen())<small class="admin-cell-hint" style="color:#b42318">Overdue</small>@endif</td>
        <td><span class="status-chip {{ $state[1] }}">{{ $state[0] }}</span></td>
        <td class="table-actions"><a class="btn {{ $act ? 'btn-primary' : 'btn-outline' }} btn-sm" href="{{ route('staff.evaluations.show', $invitation) }}">{{ ['To do' => 'Score quotations', 'To sign' => 'Sign'][$state[0]] ?? 'View' }}</a>@if($invitation->hasSigned() && $evaluation->report_ready_at) <a class="btn btn-outline btn-sm" href="{{ route('staff.evaluations.report', $invitation) }}"><i class="fas fa-file-pdf" aria-hidden="true"></i> Report</a>@endif</td>
    </tr>
@empty
    <tr><td colspan="5"><div class="admin-empty">You have not been invited to any evaluations.</div></td></tr>
@endforelse
</tbody></table></div>
</div>
@endsection
