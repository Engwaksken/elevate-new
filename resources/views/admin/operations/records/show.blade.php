@extends('layouts.admin')
@section('title', $record->reference.' | Operations')
@section('content')
@include('admin.operations._nav')
@php
    use App\Models\OperationsRecord;
    $money = fn ($v) => $v === null ? null : $record->currency.' '.number_format((float) $v, 0);
    $handles = $record->handledBy($me);
    $owns = (int) $record->owner_user_id === (int) $me->id;
    $asked = (int) $record->requester_user_id === (int) $me->id;
    // action => [button, needs an owner, needs a date, note label (null: none), note required, takes a file and cost]
    $actions = array_filter([
        'approve' => $record->canDecide($me) ? [$record->needs_approval ? 'Approve and assign' : 'Accept and assign', true, false, 'Note', false, false] : null,
        'return' => $record->canDecide($me) ? ['Return for changes', false, false, 'What to change', true, false] : null,
        'reject' => $record->canDecide($me) ? ['Reject', false, false, 'Reason', true, false] : null,
        'complete' => $record->canWork($me) ? ['Complete', false, false, 'What was done', true, true] : null,
        'verify' => $record->canVerify($me) ? ['Check and close', false, false, 'Note', false, false] : null,
        'reopen' => $record->canVerify($me) ? ['Send back', false, false, 'What is missing', true, false] : null,
        'assign' => $record->status === 'in_progress' && $handles ? ['Change owner', true, false, 'Note', false, false] : null,
        'reschedule' => $record->isOpen() && ($handles || $owns) ? ['Reschedule', false, true, 'Reason', true, false] : null,
        'note' => $record->canNote($me) ? ['Add note or file', false, false, 'Note', true, true] : null,
        'cancel' => $record->isOpen() && ($handles || ($asked && $record->status !== 'in_progress')) ? ['Cancel record', false, false, 'Reason', true, false] : null,
    ]);
    $openAction = $errors->any() ? old('action') : null;
@endphp
<div class="admin-page-header"><div><span class="admin-eyebrow">{{ $record->kindLabel() }} · {{ $record->reference }}</span><h1>{{ $record->title }}</h1><p>@include('admin.operations.records._status', ['label' => $record->statusLabel()]) Due {{ $record->due_date->format('D d M Y') }}</p></div>
<div class="admin-page-actions">
    @if($asked && in_array($record->status, ['submitted', 'returned'], true))<button type="button" class="btn {{ $record->status === 'returned' ? 'btn-primary' : 'btn-outline' }}" data-modal-open="record-edit">{{ $record->status === 'returned' ? 'Correct and send again' : 'Edit request' }}</button>@endif
    @if($record->canLink($me))<button type="button" class="btn btn-outline" data-modal-open="act-link">Decision and work plan</button>@endif
    @foreach($actions as $key => $a)<button type="button" class="btn {{ $loop->first && ! in_array($key, ['note', 'cancel', 'reschedule'], true) ? 'btn-primary' : 'btn-outline' }}" data-modal-open="act-{{ $key }}">{{ $a[0] }}</button>@endforeach
</div></div>
@if($record->status === 'submitted' && $asked && $record->needs_approval && $handles)<div class="alert alert-info" role="status">Somebody else has to approve this, because you asked for it.</div>@endif

<div class="od-split">
    <section class="admin-panel">
        <div class="admin-panel-head"><div><h2>Details</h2></div></div>
        <ul>
            @foreach(array_filter([
                'Category' => $record->category, 'Priority' => OperationsRecord::PRIORITIES[$record->priority] ?? $record->priority,
                'Owner' => $record->owner?->name ?? 'Not assigned', 'Requested by' => $record->requester?->name ?? 'Former staff member',
                'Branch' => $record->branch?->name ?? 'Whole organisation', 'Department' => $record->department?->name, 'Source' => $record->source,
                'Destination' => $record->destination, 'Travel dates' => $record->travel_from ? $record->travel_from->format('d M Y').' to '.$record->travel_to?->format('d M Y') : null,
                'Estimated cost' => $money($record->estimated_cost), 'Actual cost' => $money($record->actual_cost), 'Repeats' => $record->recurrence ? ucfirst($record->recurrence) : null,
                'Result' => $record->check_result ? ucfirst($record->check_result) : null, 'Downtime' => $record->downtime_minutes === null ? null : number_format($record->downtime_minutes).' minutes',
            ]) as $label => $value)<li><span>{{ $label }}</span><strong>{{ $value }}</strong></li>@endforeach
            @if($record->meeting && \App\Models\StaffMeeting::visibleTo($me)->whereKey($record->meeting->id)->exists())<li><span>Meeting</span><strong><a href="{{ route('admin.meetings.show', $record->meeting) }}">{{ $record->meeting->title }}</a></strong></li>@endif
        </ul>
        @if($record->deliverable)<p><strong>Work plan deliverable:</strong> @if(\App\Support\PlanningAccess::canViewPlan($me, $record->deliverable->workplan))<a href="{{ route('admin.planning.workplans.show', $record->deliverable->workplan) }}">{{ $record->deliverable->label() }}</a>@else{{ $record->deliverable->label() }}@endif</p>@endif
        @if($record->decision)<p style="white-space:pre-line"><strong>Decision:</strong> {{ $record->decision }}</p>@endif
        @if($record->description)<p style="white-space:pre-line">{{ $record->description }}</p>@endif
    </section>
    <section class="admin-panel">
        <div class="admin-panel-head"><div><h2>History</h2></div></div>
        <ul>@foreach($record->events as $e)<li style="display:block"><strong>{{ $e->action }}</strong> <small class="admin-cell-hint">{{ $e->user?->name ?? 'System' }} · {{ $e->created_at->format('d M Y, H:i') }}</small>@if($e->note)<div style="white-space:pre-line">{{ $e->note }}</div>@endif @if($e->file_path)<a href="{{ route('admin.operations.records.file', $e) }}"><i class="fas fa-paperclip" aria-hidden="true"></i> {{ $e->file_name }}</a>@include('partials.more-files', ['record' => $e, 'url' => route('admin.operations.records.file', $e)])@endif</li>@endforeach</ul>
    </section>
</div>

@foreach($actions as $key => [$label, $owner, $date, $note, $required, $files])
@php $again = $openAction === $key; @endphp
<div class="eh-modal" id="act-{{ $key }}" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="act-{{ $key }}-h" @if($again) data-modal-autoopen @endif><div class="eh-modal-dialog">
<div class="eh-modal-header"><div><h2 id="act-{{ $key }}-h">{{ $label }}</h2><p>{{ $record->reference }}</p></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>
<form method="POST" action="{{ route('admin.operations.records.act', $record) }}" enctype="multipart/form-data">@csrf<input type="hidden" name="action" value="{{ $key }}">
<div class="eh-modal-body">
    @if($again)<div class="icm-notice" role="alert"><span>{{ $errors->first() }}</span></div>@endif
    @if($owner)<div class="form-group"><label for="{{ $key }}-o">Owner *</label><select id="{{ $key }}-o" name="owner_user_id" required><option value="">Choose...</option>@foreach($staff as $s)<option value="{{ $s->id }}" @selected((int) ($again ? old('owner_user_id') : $record->owner_user_id) === $s->id)>{{ $s->name }}</option>@endforeach</select></div>@endif
    @if($date)<div class="form-group"><label for="{{ $key }}-d">New due date *</label><input id="{{ $key }}-d" type="date" name="due_date" min="{{ today()->toDateString() }}" value="{{ $again ? old('due_date') : '' }}" required></div>@endif
    <div class="form-group"><label for="{{ $key }}-n">{{ $note }}{{ $required ? ' *' : '' }}</label><textarea id="{{ $key }}-n" name="note" rows="4" maxlength="5000" @required($required)>{{ $again ? old('note') : '' }}</textarea></div>
    @if($key === 'complete' && $record->kind === 'admin')<div class="form-group"><label for="{{ $key }}-c">Actual cost ({{ $record->currency }})</label><input id="{{ $key }}-c" type="number" min="0" step="0.01" name="actual_cost" value="{{ $again ? old('actual_cost') : '' }}"></div>@endif
    @if($files)<div class="form-group"><label for="{{ $key }}-f">Evidence</label><x-many-files name="evidence" :id="$key.'-f'" accept=".pdf,.jpg,.jpeg,.png,.doc,.docx,.xls,.xlsx" /><small class="form-hint">{{ $key === 'complete' && $record->kind === 'obligation' ? 'Needed for an obligation, unless it is already attached.' : 'Optional.' }} You can choose several, up to 10 MB each.</small></div>@endif
</div>
<div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Back</button><button class="btn btn-primary">{{ $label }}</button></div>
</form></div></div>
@endforeach

@if($record->canLink($me))
@php $again = $openAction === 'link'; @endphp
<div class="eh-modal" id="act-link" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="act-link-h" @if($again) data-modal-autoopen @endif><div class="eh-modal-dialog">
<div class="eh-modal-header"><div><h2 id="act-link-h">Decision and work plan</h2><p>{{ $record->reference }}</p></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>
<form method="POST" action="{{ route('admin.operations.records.act', $record) }}">@csrf<input type="hidden" name="action" value="link">
<div class="eh-modal-body">@if($again)<div class="icm-notice" role="alert"><span>{{ $errors->first() }}</span></div>@endif
@include('admin.operations.records._plan-fields', ['id' => 'link', 'decision' => $again ? old('decision') : $record->decision, 'chosen' => $again ? old('activity_id') : $record->activity_id])</div>
<div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Back</button><button class="btn btn-primary">Save</button></div>
</form></div></div>
@endif

@if($asked && in_array($record->status, ['submitted', 'returned'], true))
@php $again = $errors->any() && old('_modal') === 'record-edit'; $v = fn ($f, $d) => $again ? old($f) : $d; @endphp
<div class="eh-modal" id="record-edit" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="record-edit-h" @if($again) data-modal-autoopen @endif><div class="eh-modal-dialog eh-modal-lg">
<div class="eh-modal-header"><div><h2 id="record-edit-h">Edit request</h2><p>It goes back for a decision when you save.</p></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>
<form method="POST" action="{{ route('admin.operations.records.update', $record) }}">@csrf @method('PUT')<input type="hidden" name="_modal" value="record-edit">
<div class="eh-modal-body">
@if($again)<div class="icm-notice" role="alert"><span>{{ $errors->first() }}</span></div>@endif
<div class="modal-grid">
    <div class="form-group full"><label for="re-t">Title *</label><input id="re-t" name="title" value="{{ $v('title', $record->title) }}" maxlength="255" required></div>
    <div class="form-group"><label for="re-c">Category *</label><select id="re-c" name="category" required>@foreach(OperationsRecord::KINDS[$record->kind][2] as $c)<option @selected($v('category', $record->category) === $c)>{{ $c }}</option>@endforeach</select></div>
    <div class="form-group"><label for="re-p">Priority *</label><select id="re-p" name="priority" required>@foreach(OperationsRecord::PRIORITIES as $key => $label)<option value="{{ $key }}" @selected($v('priority', $record->priority) === $key)>{{ $label }}</option>@endforeach</select></div>
    <div class="form-group"><label for="re-d">Needed by *</label><input id="re-d" type="date" name="due_date" value="{{ $v('due_date', $record->due_date->toDateString()) }}" required></div>
    <div class="form-group"><label for="re-e">Estimated cost (UGX)</label><input id="re-e" type="number" min="0" step="0.01" name="estimated_cost" value="{{ $v('estimated_cost', $record->estimated_cost) }}"></div>
    <div class="form-group full"><label for="re-de">Destination (travel)</label><input id="re-de" name="destination" value="{{ $v('destination', $record->destination) }}" maxlength="255"></div>
    <div class="form-group"><label for="re-tf">Leaving on (travel)</label><input id="re-tf" type="date" name="travel_from" value="{{ $v('travel_from', $record->travel_from?->toDateString()) }}"></div>
    <div class="form-group"><label for="re-tt">Back on (travel)</label><input id="re-tt" type="date" name="travel_to" value="{{ $v('travel_to', $record->travel_to?->toDateString()) }}"></div>
    <div class="form-group full"><label for="re-x">Details</label><textarea id="re-x" name="description" rows="4" maxlength="10000">{{ $v('description', $record->description) }}</textarea></div>
</div></div>
<div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Back</button><button class="btn btn-primary">Send again</button></div>
</form></div></div>
@endif
@include('admin.operations._style')
@endsection
