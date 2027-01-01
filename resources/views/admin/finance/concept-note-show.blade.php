{{-- A concept note for approvers and Finance: a dialog over the list (see partials/record-modal-host). --}}
@php
    $user = auth()->user();
    $canDecide = $note->status === 'submitted' && $user->hasPermission('concept_notes.approve') && \App\Support\FinanceAccess::isIndependent($user, $note->author_user_id)
        && ! ($note->usesAuthorization() && (\App\Support\FinanceRoles::isExecutive($user) || (int) $note->author_user_id === (int) $user->id));
    $inBudget = $note->activity_id && \App\Models\BudgetLine::where('activity_id', $note->activity_id)->where('notes', 'like', 'From concept note '.$note->reference_number.'%')->exists();
    $tabs = array_filter([
        'note' => ['label' => 'Concept note', 'icon' => 'fa-file-lines'],
        'decision' => ['label' => 'Approval', 'icon' => 'fa-stamp', 'fields' => ['decision', 'review_notes', 'comments', 'version']],
        'talk' => $note->usesAuthorization() && $note->discussableBy($user) ? ['label' => 'Discussion', 'icon' => 'fa-comments', 'fields' => ['body', 'parent_id', 'files', 'files.*', 'mentions', 'mentions.*']] : null,
        'history' => $note->usesAuthorization() && $note->approvalActions->isNotEmpty() ? ['label' => 'History', 'icon' => 'fa-clock-rotate-left'] : null,
    ]);
@endphp
<div class="eh-modal is-open is-wide" id="recordModal" data-record-modal role="dialog" aria-modal="true" aria-labelledby="recordModalTitle"><div class="eh-modal-dialog eh-modal-lg" tabindex="-1">
<div class="eh-modal-header"><div><h2 id="recordModalTitle">{{ $note->reference_number }}</h2><p>{{ $note->title }} · {{ $note->author?->name }} · {{ $note->statusLabel() }}</p></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>
<div class="eh-modal-body">
@include('partials.record-modal-messages')
<x-form-tabs id="concept-note-view" label="Concept note" :tabs="$tabs">
<x-form-tab name="note">@include('finance.documents.concept-note-preview')</x-form-tab>
<x-form-tab name="decision">
@if($note->reviewer)<p style="margin-top:0">{{ $note->status === 'approved' && ! $note->usesAuthorization() ? 'Approved' : 'Reviewed' }} by {{ $note->reviewer->name }}@if($note->reviewed_at) on {{ $note->reviewed_at->format('d M Y') }}@endif.</p>@endif
@if($canDecide)
    <form method="POST" action="{{ route('admin.finance.concept-notes.decide', $note) }}">@csrf
        <div class="form-group"><label for="cn-notes">Comments (required to return)</label><textarea id="cn-notes" name="review_notes" rows="3" maxlength="3000" placeholder="e.g. Add the number of learners and a quotation for transport">{{ old('review_notes') }}</textarea><small class="form-hint">The author sees this.</small></div>
        <div style="display:flex;gap:8px;justify-content:flex-end"><button class="btn btn-outline" name="decision" value="returned">Return for changes</button><button class="btn btn-primary" name="decision" value="approved">{{ $note->usesAuthorization() ? 'Recommend to Finance' : 'Approve' }}</button></div>
    </form>
@elseif($note->review_notes)
<div class="alert alert-info" role="status"><strong>Comments:</strong> {{ $note->review_notes }}</div>
@elseif($note->status === 'submitted')
<p>Waiting for the first review.</p>
@endif
@if($note->usesAuthorization() && $note->status !== 'submitted' && ($note->authorizationStage() || $note->isAuthorized()))@include('admin.authorizations.partials.decision', ['record' => $note])@elseif($note->status === 'approved' && ! $note->usesAuthorization())<div class="alert alert-info" role="status">Approved before the Executive Director's authorization was required.</div>@endif
@if(\App\Support\FinanceAccess::canView($user) && $note->requisitions->isNotEmpty())
<p><strong>Requisitions:</strong> @foreach($note->requisitions as $r)<a href="{{ route('admin.finance.requisitions.index', ['search' => $r->requisition_number]) }}">{{ $r->requisition_number }}</a> ({{ \App\Models\FinanceRequisition::STATUS_LABELS[$r->status] ?? $r->status }})@if(! $loop->last), @endif @endforeach</p>
@endif
@if($inBudget)<p><span class="status-chip active">In activity budget</span></p>@endif
</x-form-tab>
@isset($tabs['talk'])<x-form-tab name="talk">@include('admin.authorizations.partials.discussion', ['record' => $note])</x-form-tab>@endisset
@isset($tabs['history'])<x-form-tab name="history">@include('admin.authorizations.partials.history', ['record' => $note])</x-form-tab>@endisset
</x-form-tabs>
</div>
<div class="eh-modal-footer"><a class="btn btn-outline" style="margin-right:auto" href="{{ route('admin.finance.concept-notes.pdf', $note) }}"><i class="fas fa-file-pdf" aria-hidden="true"></i> PDF</a><button type="button" class="btn btn-outline" data-modal-close>Close</button>
@if($note->status === 'approved' && $note->activity_id && ! $inBudget && \App\Support\FinanceAccess::canManage($user) && $note->budgetItems->isNotEmpty())
<form style="margin:0" method="POST" action="{{ route('admin.finance.concept-notes.add-to-budget', $note) }}" onsubmit="return confirm('Add {{ $note->budgetItems->count() }} budget line(s) to {{ addslashes($note->activity?->title) }}?')">@csrf<button class="btn btn-primary"><i class="fas fa-scale-unbalanced" aria-hidden="true"></i> Add to activity budget</button></form>
@endif
</div>
</div></div>
