@extends('layouts.admin')
@section('title','My Evaluations | ElevateHer360')
@section('content')
<div class="admin-page-header"><div><span class="admin-eyebrow">Self-service</span><h1>My Evaluations</h1><p>Quotation evaluations you were invited to. Score each quotation independently, then sign and submit before the due date.</p></div></div>
@php
    $toDo = $invitations->filter(fn ($i) => ! $i->hasSubmitted() && $i->evaluation->isOpen());
    $overdue = $toDo->filter(fn ($i) => $i->evaluation->due_date?->isPast())->count();
    $nextDue = $toDo->pluck('evaluation.due_date')->filter()->sort()->first();
    $toSign = $invitations->filter(fn ($i) => $i->hasSubmitted() && ! $i->hasSigned())->count();
    $signed = $invitations->filter->hasSigned()->count();
@endphp
<div class="admin-stats-grid">
    <x-stat-card label="Invitations" :value="$invitations->count()" icon="fa-envelope-open-text" hint="Evaluations you were asked to score" />
    <x-stat-card label="To score" :value="$toDo->count()" icon="fa-list-check" :hint="$overdue ? $overdue.' overdue' : ($nextDue ? 'Next due '.$nextDue->format('d M Y') : ($toDo->isEmpty() ? 'Nothing waiting' : 'No due date'))" :tone="$overdue ? 'danger' : ($toDo->isNotEmpty() ? 'warning' : null)" />
    <x-stat-card label="To sign" :value="$toSign" icon="fa-signature" :hint="$toSign ? 'Scored, signature missing' : 'Nothing to sign'" :tone="$toSign ? 'warning' : null" />
    <x-stat-card label="Signed" :value="$signed" icon="fa-circle-check" hint="Finished" :tone="$signed ? 'success' : null" />
    <x-stat-card label="Closed without your scores" :value="$invitations->count() - $toDo->count() - $toSign - $signed" icon="fa-lock" hint="No longer open" />
</div>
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
