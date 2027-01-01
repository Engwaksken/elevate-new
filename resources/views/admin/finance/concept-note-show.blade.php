@extends('layouts.admin')
@section('title',$note->reference_number.' | Concept notes')
@section('content')
@php
    $user = auth()->user();
    $canDecide = $note->status === 'submitted' && $user->hasPermission('concept_notes.approve') && \App\Support\FinanceAccess::isIndependent($user, $note->author_user_id)
        && ! ($note->usesAuthorization() && (\App\Support\FinanceRoles::isExecutive($user) || (int) $note->author_user_id === (int) $user->id));
    $inBudget = $note->activity_id && \App\Models\BudgetLine::where('activity_id', $note->activity_id)->where('notes', 'like', 'From concept note '.$note->reference_number.'%')->exists();
@endphp
<style>
.cn-doc{background:#fff;max-width:840px;margin:0 auto;padding:40px 56px;box-shadow:0 1px 4px rgba(16,24,40,.12);font-family:"Times New Roman",Georgia,serif;font-size:15px;line-height:1.5;color:#000}
.cn-doc .cn-title{text-align:center;color:#00b0f0;font-weight:bold;font-size:17px;margin:22px 0 10px}
.cn-doc .cn-sub{text-align:center;font-style:italic;font-weight:bold;font-size:16px;margin:0 0 6px}
.cn-doc .cn-sub2{text-align:center;font-style:italic;margin:0 0 18px}
.cn-doc h2{color:#4a6fa5;font-size:15.5px;margin:18px 0 3px}
.cn-doc p,.cn-doc li{text-align:justify}
.cn-doc table.grid{width:100%;border-collapse:collapse}
.cn-doc table.grid th,.cn-doc table.grid td{border:1px solid #000;padding:3px 6px;vertical-align:top;text-align:left}
.cn-doc .num{text-align:right}
.cn-doc .approval{margin-top:24px;font-size:12px;color:#333;border-top:1px solid #999;padding-top:6px}
</style>
<div class="admin-page-header">
    <div><span class="admin-eyebrow">@if(\App\Http\Controllers\Admin\Finance\ConceptNoteController::seesAll($user))<a href="{{ route('admin.finance.concept-notes.index') }}">Concept notes</a>@else<a href="{{ route('admin.procurement.dashboard') }}">Procurement dashboard</a>@endif</span><h1>{{ $note->reference_number }}</h1>
        <p>By {{ $note->author?->name }} · {{ $note->statusLabel() }}@if($note->reviewer) · {{ $note->status === 'approved' && ! $note->usesAuthorization() ? 'approved' : 'reviewed' }} by {{ $note->reviewer->name }}@endif</p></div>
    <div class="admin-page-actions">
        <x-export-buttons :formats="[]"><a href="{{ route('admin.finance.concept-notes.pdf', $note) }}"><i class="fas fa-file-pdf" aria-hidden="true"></i> Export PDF</a></x-export-buttons>
        @if($note->status === 'approved' && $note->activity_id && ! $inBudget && \App\Support\FinanceAccess::canManage($user) && $note->budgetItems->isNotEmpty())
            <form method="POST" action="{{ route('admin.finance.concept-notes.add-to-budget', $note) }}" onsubmit="return confirm('Add {{ $note->budgetItems->count() }} budget line(s) to {{ addslashes($note->activity?->title) }}?')">@csrf<button class="btn btn-primary"><i class="fas fa-scale-unbalanced" aria-hidden="true"></i> Add to activity budget</button></form>
        @elseif($inBudget)<span class="status-chip active">In activity budget</span>@endif
    </div>
</div>
@if($errors->any())<div class="alert alert-danger" role="alert">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif

@if($canDecide)
<div class="admin-panel" style="margin-bottom:16px">
    <form method="POST" action="{{ route('admin.finance.concept-notes.decide', $note) }}">@csrf
        <div class="form-group"><label for="cn-notes">Comments (required to return)</label><textarea id="cn-notes" name="review_notes" rows="2"></textarea></div>
        <div style="display:flex;gap:8px;justify-content:flex-end"><button class="btn btn-outline" name="decision" value="returned">Return for changes</button><button class="btn btn-primary" name="decision" value="approved">{{ $note->usesAuthorization() ? 'Recommend to Finance' : 'Approve' }}</button></div>
    </form>
</div>
@elseif($note->review_notes)
<div class="alert alert-info" role="status"><strong>Comments:</strong> {{ $note->review_notes }}</div>
@endif

@if(\App\Support\FinanceAccess::canView($user) && $note->requisitions->isNotEmpty())
<div class="admin-panel" style="margin-bottom:16px"><strong>Requisitions:</strong> @foreach($note->requisitions as $r)<a href="{{ route('admin.finance.requisitions.index', ['search' => $r->requisition_number]) }}">{{ $r->requisition_number }}</a> ({{ \App\Models\FinanceRequisition::STATUS_LABELS[$r->status] ?? $r->status }})@if(! $loop->last), @endif @endforeach</div>
@endif

@if($note->usesAuthorization() && $note->status !== 'submitted' && ($note->authorizationStage() || $note->isAuthorized()))@include('admin.authorizations.partials.decision', ['record' => $note])@elseif($note->status === 'approved' && ! $note->usesAuthorization())<div class="alert alert-info" role="status">Approved before the Executive Director's authorization was required.</div>@endif

<div class="cn-doc">@include('finance.documents.concept-note-body')</div>
@if($note->usesAuthorization())<div style="margin-top:16px">@include('admin.authorizations.partials.discussion', ['record' => $note])@include('admin.authorizations.partials.history', ['record' => $note])</div>@endif
@endsection
