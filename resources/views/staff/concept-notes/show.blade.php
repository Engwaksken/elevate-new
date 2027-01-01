{{-- One of my concept notes: a dialog over My Concept Notes (see partials/record-modal-host). --}}
@php
    $answer = in_array($note->status, ['returned', 'rejected'], true) ? $note->approvalActions->whereIn('action', ['returned', 'rejected'])->where('stage', '!=', 'department')->last() : null;
@endphp
<div class="eh-modal is-open is-wide" id="recordModal" data-record-modal role="dialog" aria-modal="true" aria-labelledby="recordModalTitle"><div class="eh-modal-dialog eh-modal-lg" tabindex="-1">
<div class="eh-modal-header"><div><h2 id="recordModalTitle">{{ $note->reference_number }}</h2><p>{{ $note->title }} · {{ $note->statusLabel() }}</p></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>
<div class="eh-modal-body">
@include('partials.record-modal-messages')
<x-form-tabs id="my-note-view" label="Concept note" :tabs="[
    'note' => ['label' => 'Concept note', 'icon' => 'fa-file-lines'],
    'progress' => ['label' => 'Progress', 'icon' => 'fa-clock-rotate-left'],
]">
<x-form-tab name="note">@include('finance.documents.concept-note-preview')</x-form-tab>
<x-form-tab name="progress">
    <p style="margin-top:0"><strong>{{ $note->statusLabel() }}</strong>@if($note->submitted_at). Submitted on {{ $note->submitted_at->format('d M Y') }}@endif</p>
    @if($answer)<div class="alert alert-info" role="status"><strong>{{ $answer->actor_name }}:</strong> {{ $answer->comments }}</div>@endif
    @if($note->review_notes)<div class="alert alert-info" role="status"><strong>{{ $note->reviewer?->name ?? 'Reviewer' }}:</strong> {{ $note->review_notes }}</div>@endif
    @foreach($note->requisitions as $r)<p>Requisition {{ $r->requisition_number }}: {{ \App\Models\FinanceRequisition::STATUS_LABELS[$r->status] ?? $r->status }}</p>@endforeach
    @if($note->approvalActions->isNotEmpty())@include('admin.authorizations.partials.history', ['record' => $note, 'requester' => true])@endif
</x-form-tab>
</x-form-tabs>
</div>
<div class="eh-modal-footer"><a class="btn btn-outline" style="margin-right:auto" href="{{ route('staff.concept-notes.pdf', $note) }}"><i class="fas fa-file-pdf" aria-hidden="true"></i> PDF</a><button type="button" class="btn btn-outline" data-modal-close>Close</button>@if($note->isEditable())<a class="btn btn-primary" href="{{ route('staff.concept-notes.edit', $note) }}" data-record-modal-link><i class="fas fa-pen" aria-hidden="true"></i> Edit</a>@endif</div>
</div></div>
