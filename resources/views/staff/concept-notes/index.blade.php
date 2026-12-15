@extends('layouts.admin')
@section('title','My Concept Notes | ElevateHer360')
@section('content')
<div class="admin-page-header">
    <div><span class="admin-eyebrow">Self-service</span><h1>My Concept Notes</h1><p>Write concept notes in the WITU format, submit them for approval, then raise a requisition from the approved budget.</p></div>
    <div class="admin-page-actions"><a class="btn btn-primary" href="{{ route('staff.concept-notes.create') }}"><i class="fas fa-plus" aria-hidden="true"></i> New concept note</a></div>
</div>
@if($errors->any())<div class="alert alert-danger" role="alert">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
<div class="admin-panel">
<div class="admin-table-wrap"><table class="admin-table">
<thead><tr><th>Concept note</th><th>Activity</th><th>Budget</th><th>Status</th><th class="table-actions"></th></tr></thead>
<tbody>
@forelse($notes as $note)
    <tr>
        <td><strong>{{ $note->title }}</strong><small class="admin-cell-hint">{{ $note->reference_number }}{{ $note->subtitle() ? ' · '.$note->subtitle() : '' }}</small></td>
        <td>{{ $note->activity ? trim(($note->activity->activity_code ? $note->activity->activity_code.' ' : '').$note->activity->title) : '-' }}</td>
        <td>{{ $note->currency }} {{ number_format((float) $note->total_amount, 0) }}</td>
        <td><span class="status-chip {{ ['draft' => 'draft', 'submitted' => 'pending', 'approved' => 'approved', 'returned' => 'rejected'][$note->status] ?? $note->status }}">{{ \App\Models\ConceptNote::STATUS_LABELS[$note->status] ?? $note->status }}</span>
            @if($note->review_notes)<small class="admin-cell-hint">{{ $note->review_notes }}</small>@endif
            @foreach($note->requisitions as $r)<small class="admin-cell-hint">{{ $r->requisition_number }} · {{ \App\Models\FinanceRequisition::STATUS_LABELS[$r->status] ?? $r->status }}</small>@endforeach</td>
        <td class="table-actions"><div class="action-group">
            <a class="btn-icon" href="{{ route('staff.concept-notes.pdf', $note) }}" title="PDF" aria-label="PDF of {{ $note->reference_number }}"><i class="fas fa-file-pdf" aria-hidden="true"></i></a>
            @if($note->isEditable())<a class="btn btn-outline btn-sm" href="{{ route('staff.concept-notes.edit', $note) }}">Edit</a>@endif
            @if($note->status === 'approved')<button type="button" class="btn btn-primary btn-sm" data-modal-open="cnReq{{ $note->id }}">Raise requisition</button>@endif
            @if($note->status === 'draft')<form method="POST" action="{{ route('staff.concept-notes.destroy', $note) }}" onsubmit="return confirm('Delete this draft?')">@csrf @method('DELETE')<button class="btn-icon danger" title="Delete" aria-label="Delete {{ $note->reference_number }}"><i class="fas fa-trash" aria-hidden="true"></i></button></form>@endif
        </div></td>
    </tr>
@empty
    <tr><td colspan="5"><div class="admin-empty">No concept notes yet.</div></td></tr>
@endforelse
</tbody></table></div>
<div class="admin-pagination">{{ $notes->links() }}</div>
</div>

@foreach($notes as $note)
    @continue($note->status !== 'approved')
    <div class="eh-modal" id="cnReq{{ $note->id }}" aria-hidden="true"><div class="eh-modal-dialog">
    <div class="eh-modal-header"><div><h2>Raise requisition</h2><p>{{ $note->reference_number }} · lines come from the concept note budget ({{ $note->currency }} {{ number_format((float) $note->total_amount, 0) }}).</p></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>
    <form method="POST" action="{{ route('staff.concept-notes.requisition', $note) }}">@csrf<div class="eh-modal-body"><div class="modal-grid">
        <div class="form-group full"><label for="cnr-line{{ $note->id }}">Budget line *</label>@include('finance.partials.budget-line-select', ['id' => 'cnr-line'.$note->id, 'required' => true, 'selected' => \App\Models\BudgetLine::where('activity_id', $note->activity_id)->value('id')])</div>
        <div class="form-group"><label for="cnr-type{{ $note->id }}">Type *</label><select id="cnr-type{{ $note->id }}" name="type">@foreach(\App\Models\FinanceRequisition::TYPES as $k => $label)<option value="{{ $k }}" @selected($k === 'cash_advance')>{{ $label }}</option>@endforeach</select></div>
        <div class="form-group"><label for="cnr-need{{ $note->id }}">Needed by</label><input id="cnr-need{{ $note->id }}" type="date" name="needed_by" value="{{ $note->start_date?->format('Y-m-d') }}"></div>
        <div class="form-group"><label for="cnr-proj{{ $note->id }}">Project code</label><input id="cnr-proj{{ $note->id }}" name="project_code"></div>
        <div class="form-group"><label for="cnr-donor{{ $note->id }}">Donor code(s)</label><input id="cnr-donor{{ $note->id }}" name="donor_code"></div>
        <div class="form-group"><label for="cnr-gl{{ $note->id }}">GL code(s)</label><input id="cnr-gl{{ $note->id }}" name="gl_code"></div>
    </div></div>
    <div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Cancel</button><button class="btn btn-outline" name="submit_now" value="0">Save as draft</button><button class="btn btn-primary" name="submit_now" value="1">Submit</button></div></form>
    </div></div>
@endforeach
@endsection
