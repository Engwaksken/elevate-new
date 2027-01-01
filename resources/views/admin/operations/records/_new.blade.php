{{-- One "new record" window per kind the person may create. Needs: $kinds, $branches, $departments, $staff, $mayAssign; optional $meeting. --}}
@php use App\Models\OperationsRecord; $meeting ??= null; @endphp
@foreach($kinds as $kind)
@php
    [$kindLabel, , $categories] = OperationsRecord::KINDS[$kind];
    $id = 'new-'.$kind;
    $useOld = $errors->any() && old('_modal') === $id;
    $o = fn (string $f, $default = null) => $useOld ? old($f) : $default;
    $it = $kind === 'it';
    $assign = $mayAssign || $meeting;
@endphp
<div class="eh-modal" id="{{ $id }}" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="{{ $id }}-h" @if($useOld) data-modal-autoopen @endif><div class="eh-modal-dialog eh-modal-lg">
<div class="eh-modal-header"><div><h2 id="{{ $id }}-h">{{ $it ? 'Log an IT check' : 'New '.lcfirst($kindLabel) }}</h2><p>{{ ['admin' => 'Travel, and anything with a cost, is approved first. Report HR, safeguarding and privacy matters through their own confidential pages, not here.', 'obligation' => 'Permits, returns, reports and renewals the organisation has to meet.', 'action' => 'The owner is told as soon as you save.', 'it' => 'Backups, restore tests and outages. A passed check closes at once.'][$kind] }}</p></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>
<form method="POST" action="{{ route('admin.operations.records.store') }}" enctype="multipart/form-data">@csrf
<input type="hidden" name="_modal" value="{{ $id }}"><input type="hidden" name="kind" value="{{ $kind }}">
@if($meeting)<input type="hidden" name="staff_meeting_id" value="{{ $meeting->id }}"><input type="hidden" name="source" value="{{ Str::limit($meeting->title, 200) }}">@endif
<div class="eh-modal-body">
@if($useOld)<div class="icm-notice" role="alert"><span><i class="fas fa-triangle-exclamation" aria-hidden="true"></i> {{ $errors->first() }}</span></div>@endif
<div class="modal-grid">
    <div class="form-group full"><label for="{{ $id }}-t">{{ $kind === 'action' ? 'What needs to be done' : 'Title' }} *</label><input id="{{ $id }}-t" name="title" value="{{ $o('title') }}" maxlength="255" required></div>
    <div class="form-group"><label for="{{ $id }}-c">Category *</label><select id="{{ $id }}-c" name="category" required>@foreach($categories as $c)<option @selected($o('category', $meeting ? 'Meeting action' : $categories[0]) === $c)>{{ $c }}</option>@endforeach</select></div>
    <div class="form-group"><label for="{{ $id }}-p">Priority *</label><select id="{{ $id }}-p" name="priority" required>@foreach(OperationsRecord::PRIORITIES as $key => $label)<option value="{{ $key }}" @selected($o('priority', 'normal') === $key)>{{ $label }}</option>@endforeach</select></div>
    <div class="form-group"><label for="{{ $id }}-d">{{ $it ? 'Date of the check' : 'Needed by' }} *</label><input id="{{ $id }}-d" type="date" name="due_date" value="{{ $o('due_date', $it ? today()->toDateString() : null) }}" {{ $it ? 'max' : 'min' }}="{{ today()->toDateString() }}" required></div>
    @if($assign)
    <div class="form-group"><label for="{{ $id }}-o">Owner{{ in_array($kind, ['obligation', 'action'], true) ? ' *' : '' }}</label><select id="{{ $id }}-o" name="owner_user_id" @required(in_array($kind, ['obligation', 'action'], true))><option value="">{{ in_array($kind, ['obligation', 'action'], true) ? 'Choose...' : 'Decide later' }}</option>@foreach($staff as $s)<option value="{{ $s->id }}" @selected((int) $o('owner_user_id') === $s->id)>{{ $s->name }}</option>@endforeach</select></div>
    @endif
    <div class="form-group"><label for="{{ $id }}-b">Branch</label><select id="{{ $id }}-b" name="branch_id"><option value="">Whole organisation</option>@foreach($branches as $b)<option value="{{ $b->id }}" @selected((int) $o('branch_id') === $b->id)>{{ $b->name }}</option>@endforeach</select></div>
    <div class="form-group"><label for="{{ $id }}-dep">Department</label><select id="{{ $id }}-dep" name="department_id"><option value="">My department</option>@foreach($departments as $d)<option value="{{ $d->id }}" @selected((int) $o('department_id') === $d->id)>{{ $d->name }}</option>@endforeach</select></div>
    @if($kind === 'admin')
    <div class="form-group"><label for="{{ $id }}-e">Estimated cost (UGX)</label><input id="{{ $id }}-e" type="number" min="0" step="0.01" name="estimated_cost" value="{{ $o('estimated_cost') }}"><small class="form-hint">Leave empty if it costs nothing.</small></div>
    <div class="full" data-travel-fields><div class="modal-grid">
        <div class="form-group full"><label for="{{ $id }}-de">Destination</label><input id="{{ $id }}-de" name="destination" value="{{ $o('destination') }}" maxlength="255"><small class="form-hint">Travel only, with both dates.</small></div>
        <div class="form-group"><label for="{{ $id }}-tf">Leaving on</label><input id="{{ $id }}-tf" type="date" name="travel_from" value="{{ $o('travel_from') }}"></div>
        <div class="form-group"><label for="{{ $id }}-tt">Back on</label><input id="{{ $id }}-tt" type="date" name="travel_to" value="{{ $o('travel_to') }}"></div>
    </div></div>
    @elseif($kind === 'obligation')
    <div class="form-group"><label for="{{ $id }}-s">Who requires it</label><input id="{{ $id }}-s" name="source" value="{{ $o('source') }}" maxlength="255" placeholder="e.g. URSB, URA, NGO Bureau, a donor"></div>
    <div class="form-group"><label for="{{ $id }}-r">Repeats</label><select id="{{ $id }}-r" name="recurrence"><option value="">Once</option>@foreach(array_keys(OperationsRecord::RECURRENCE) as $r)<option value="{{ $r }}" @selected($o('recurrence') === $r)>{{ ucfirst($r) }}</option>@endforeach</select><small class="form-hint">The next one is created when this one is closed.</small></div>
    @elseif($kind === 'action')
    @include('admin.operations.records._plan-fields', ['id' => $id, 'decision' => $o('decision'), 'chosen' => $o('activity_id'), 'deliverables' => $deliverables ?? collect()])
    @if(! $meeting)
    <div class="form-group full"><label for="{{ $id }}-s">Where it comes from</label><input id="{{ $id }}-s" name="source" value="{{ $o('source') }}" maxlength="255" placeholder="e.g. Board meeting, audit report, RISK-2026-001"></div>
    @endif
    @elseif($it)
    <div class="form-group"><label for="{{ $id }}-cr">Result</label><select id="{{ $id }}-cr" name="check_result"><option value="">Not a check (outage)</option><option value="passed" @selected($o('check_result') === 'passed')>Passed</option><option value="failed" @selected($o('check_result') === 'failed')>Failed</option></select></div>
    <div class="form-group"><label for="{{ $id }}-dm">Minutes of downtime</label><input id="{{ $id }}-dm" type="number" min="0" name="downtime_minutes" value="{{ $o('downtime_minutes') }}"><small class="form-hint">Outages only.</small></div>
    @endif
    <div class="form-group full"><label for="{{ $id }}-x">Details</label><textarea id="{{ $id }}-x" name="description" rows="4" maxlength="10000">{{ $o('description') }}</textarea></div>
    <div class="form-group full"><label for="{{ $id }}-f">Files</label><x-many-files name="evidence" :id="$id.'-f'" accept=".pdf,.jpg,.jpeg,.png,.doc,.docx,.xls,.xlsx" /><small class="form-hint">Optional. You can choose several, up to 10 MB each.</small></div>
</div></div>
<div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Cancel</button><button class="btn btn-primary">{{ $kind === 'admin' ? 'Submit' : 'Save' }}</button></div>
</form></div></div>
@endforeach
@once
<script>
// Travel fields only show for a travel request.
document.addEventListener('DOMContentLoaded', () => document.querySelectorAll('[data-travel-fields]').forEach((box) => {
    const category = box.closest('form').elements.namedItem('category');
    const sync = () => {
        const on = category.value === 'Travel';
        box.hidden = !on;
        box.querySelectorAll('input').forEach((i) => { i.disabled = !on; i.required = on; });
    };
    category.addEventListener('change', sync);
    sync();
}));
</script>
@endonce
