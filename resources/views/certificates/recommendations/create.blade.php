@extends('layouts.admin')
@section('title','Recommend Certificates | ElevateHer360')
@section('content')

<div class="admin-page-header">
<div>
    <span class="admin-eyebrow">Certificates</span>
    <h1>{{ $canApprove ? 'Recommend or Issue Certificates' : 'Recommend Participants for Certificates' }}</h1>
    <p>Choose a course or event, select participants and {{ $canApprove ? 'issue certificates now or send them for review' : 'send them to administrators for approval' }}.</p>
</div>
<div class="admin-page-actions">
    <a href="{{ route('certificates.recommendations.index') }}" class="btn btn-outline"><i class="fas fa-list-check"></i> Track recommendations</a>
</div>
</div>

<div class="admin-panel">
<form method="GET" class="admin-toolbar cert-picker">
    <label class="cert-picker-field">
        <span>Course</span>
        <select name="course_id" onchange="this.form.event_id.value='';this.form.submit()">
            <option value="">Select a course</option>
            @foreach($courses as $course)
                <option value="{{ $course->id }}" @selected($target instanceof \App\Models\Course && $target->id === $course->id)>{{ $course->title }}</option>
            @endforeach
        </select>
    </label>
    <span class="cert-picker-or">or</span>
    <label class="cert-picker-field">
        <span>Event</span>
        <select name="event_id" onchange="this.form.course_id.value='';this.form.submit()">
            <option value="">Select an event</option>
            @foreach($events as $event)
                <option value="{{ $event->id }}" @selected($target instanceof \App\Models\Event && $target->id === $event->id)>{{ $event->title }}{{ $event->starts_at ? ' · '.$event->starts_at->format('d M Y') : '' }}</option>
            @endforeach
        </select>
    </label>
    <noscript><button class="btn btn-primary btn-sm">Load participants</button></noscript>
</form>

@if(! $target)
    <div class="admin-empty"><i class="fas fa-award"></i><strong>Choose a course or event</strong><span>{{ $courses->isEmpty() && $events->isEmpty() ? 'You have no courses or events assigned yet.' : 'Its participants will be listed here.' }}</span></div>
@else
@php
    $isEvent = $target instanceof \App\Models\Event;
    $targetKey = $isEvent ? 'event_id' : 'course_id';
    $isFiltered = collect($filters)->except(['per_page', 'date'])->isNotEmpty();
@endphp
<form method="GET" class="admin-toolbar" data-auto-filter aria-label="Filter participants">
    <input type="hidden" name="{{ $targetKey }}" value="{{ $target->id }}">
    <div class="search-box"><i class="fas fa-magnifying-glass" aria-hidden="true"></i><input name="search" value="{{ request('search') }}" placeholder="Search name, email, phone or ID..." aria-label="Search participants"></div>
    <select name="cohort_id" aria-label="Cohort">
        <option value="">All cohorts</option>
        @foreach($cohorts as $cohort)<option value="{{ $cohort->id }}" @selected((string) request('cohort_id') === (string) $cohort->id)>{{ $cohort->name }}</option>@endforeach
        <option value="none" @selected(request('cohort_id') === 'none')>No cohort</option>
    </select>
    @unless($isEvent)
    <select name="date" aria-label="Period applies to">
        <option value="">By enrolment date</option>
        <option value="completed" @selected(request('date') === 'completed')>By completion date</option>
    </select>
    @endunless
    <select name="period" aria-label="{{ $isEvent ? 'Registered' : 'Period' }}" data-period-select>
        @foreach(\App\Support\PeriodFilter::OPTIONS as $value => $label)<option value="{{ $value }}" @selected(request('period', '') === $value)>{{ $label }}</option>@endforeach
    </select>
    <input type="date" name="from" value="{{ request('from') }}" aria-label="From date" data-period-custom @unless(request('period') === 'custom') hidden @endunless>
    <input type="date" name="to" value="{{ request('to') }}" aria-label="To date" data-period-custom @unless(request('period') === 'custom') hidden @endunless>
    <select name="status" aria-label="Certificate status">
        <option value="">Any certificate status</option>
        @foreach(['open' => 'Can be recommended', 'pending' => 'Awaiting review', 'rejected' => 'Rejected', 'issued' => 'Certificate issued'] as $value => $label)<option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>@endforeach
    </select>
    <select name="per_page" aria-label="Participants per page">@foreach([10, 25, 50, 100] as $n)<option value="{{ $n }}" @selected($perPage === $n)>{{ $n }}/page</option>@endforeach</select>
    <button class="btn btn-primary btn-sm">Apply</button>
    <a href="{{ route('certificates.recommendations.create', [$targetKey => $target->id]) }}" class="btn btn-outline btn-sm">Reset</a>
</form>

@if($participants->isEmpty())
    <div class="admin-empty"><i class="fas fa-users-slash"></i><strong>No participants</strong><span>{{ $isFiltered ? 'Nobody matches these filters. Change them, or reset to see everyone.' : 'Nobody is enrolled in or registered for '.$target->title.' yet.' }}</span></div>
@endif
<form method="POST" action="{{ route('certificates.recommendations.store', $filters) }}" data-cert-form data-cert-key="{{ $targetKey }}-{{ $target->id }}" data-cert-done="{{ session('success') || session('error') ? 1 : '' }}" data-cert-all="{{ $selectable->join(',') }}" @if($participants->isEmpty()) hidden @endif>
    @csrf
    <input type="hidden" name="{{ $isEvent ? 'event_id' : 'course_id' }}" value="{{ $target->id }}">

    @if($errors->any())
        <div class="icm-notice" role="alert"><span><i class="fas fa-triangle-exclamation"></i> {{ $errors->first() }}</span></div>
    @endif

    <input type="hidden" name="selected_ids" data-cert-ids disabled>
    <div style="display:flex;flex-wrap:wrap;align-items:center;gap:8px 12px;margin-bottom:10px">
        <span class="admin-cell-hint" style="display:inline;margin:0">{{ $participants->total() }} {{ \Illuminate\Support\Str::plural('participant', $participants->total()) }}</span>
        <strong data-cert-count role="status" style="font-size:.82rem"></strong>
        @if($selectable->isNotEmpty())<button type="button" class="btn btn-outline btn-sm" data-cert-select-matching hidden>Select all {{ $selectable->count() }} who can be recommended</button>@endif
        <button type="button" class="btn btn-outline btn-sm" data-cert-clear hidden>Clear selection</button>
    </div>
    <div class="admin-table-wrap">
    <table class="admin-table">
    <thead>
    <tr>
        <th class="select-col" style="width:42px"><input type="checkbox" data-cert-page aria-label="Select everyone eligible on this page"></th>
        <th>No.</th>
        <th>Participant</th>
        <th>Cohort</th>
        <th>{{ $isEvent ? 'Registration & attendance' : 'Enrolment & progress' }}</th>
        <th>Certificate status</th>
    </tr>
    </thead>
    <tbody>
    @foreach($participants as $row)
    @php
        $recommendation = $row['recommendation'];
        $locked = $row['certificate'] || $recommendation?->isPending();
    @endphp
    <tr class="{{ $locked ? 'cert-row-locked' : '' }}">
        <td>
            <input type="checkbox" class="cert-participant-select" name="user_ids[]" value="{{ $row['user']->id }}" data-row-select
                   @disabled($locked)
                   @if($locked) title="{{ $row['certificate'] ? 'A certificate has already been issued' : 'A recommendation is awaiting review' }}" @endif
                   @checked(! $locked && in_array((string) $row['user']->id, array_map('strval', old('user_ids', [])), true))
                   aria-label="{{ $locked ? ($row['certificate'] ? 'Already certified: ' : 'Awaiting review: ') : 'Select ' }}{{ $row['user']->name }}">
        </td>
        <td>{{ $participants->firstItem() + $loop->index }}</td>
        <td><strong>{{ $row['user']->name }}</strong><small class="admin-cell-hint">{{ $row['user']->participant_code ?? '-' }} · {{ $row['user']->email }}</small></td>
        <td>{{ $row['cohort'] ?? '-' }}</td>
        <td>{{ $row['detail'] }}<small class="admin-cell-hint">{{ $row['dates'] }}</small></td>
        <td>
            @if($row['certificate'])
                <span class="cert-status cert-status-approved">Certificate issued</span>
            @elseif($recommendation)
                @include('certificates.recommendations._status', ['status' => $recommendation->status])
                <small class="admin-cell-hint">by {{ $recommendation->recommender?->name ?? '-' }} · {{ $recommendation->created_at?->format('d M Y') }}</small>
            @else
                <span class="cert-status">Not recommended</span>
            @endif
        </td>
    </tr>
    @endforeach
    </tbody>
    </table>
    </div>
    <div class="admin-pagination">{{ $participants->links() }}</div>

    <div class="cert-submit">
        <div class="form-group">
            <label for="cert-reason">Reason / notes for the reviewer</label>
            <textarea id="cert-reason" name="reason" rows="3" maxlength="2000" placeholder="e.g. Completed all modules and the final project; attended every session.">{{ old('reason') }}</textarea>
        </div>
        <div class="cert-submit-actions">
            <button type="button" class="btn btn-outline" data-modal-open="certificate-recommendation-preview"><i class="fas fa-eye"></i> Preview certificate</button>
            <button type="submit" class="btn btn-outline"><i class="fas fa-paper-plane"></i> Recommend selected</button>
            @if($canApprove)
                <button type="submit" name="issue_now" value="1" class="btn btn-primary"><i class="fas fa-award"></i> Issue certificates now</button>
            @endif
        </div>
    </div>
</form>
<div class="eh-modal" id="certificate-recommendation-preview" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="certificate-preview-title">
    <div class="eh-modal-dialog" style="max-width:850px">
        <div class="eh-modal-header"><div><h2 id="certificate-preview-title">Certificate preview</h2><p>This is a sample preview; the official certificate is created after approval or issuance.</p></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark"></i></button></div>
        <div class="eh-modal-body">
            <div style="border:10px double #b8860b;background:#fffdf4;padding:48px 24px;text-align:center;min-height:300px;display:flex;flex-direction:column;justify-content:center">
                <div style="font-size:12px;letter-spacing:4px;text-transform:uppercase;color:#8a6d1d">ElevateHer360 · Certificate of Achievement</div>
                <h2 style="font-family:Georgia,serif;font-size:34px;margin:24px 0 8px">This certificate is presented to</h2>
                <div id="certificatePreviewName" style="font-family:Georgia,serif;font-size:30px;color:#573887;border-bottom:1px solid #b8860b;max-width:560px;margin:0 auto 18px;padding:8px 20px">Participant name</div>
                <p style="font-size:16px">For successful completion of <strong>{{ $target->title }}</strong></p>
                <p style="font-size:12px;color:#666">Certificate number and issue date will appear after approval.</p>
            </div>
        </div>
        <div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Close preview</button></div>
    </div>
</div>
<script>
// Ticked people are remembered while filtering and paging, until they are sent or cleared.
document.addEventListener('DOMContentLoaded', function () {
    const form = document.querySelector('[data-cert-form]');
    if (!form) return;
    const key = 'cert-selection:' + form.dataset.certKey;
    const boxes = Array.from(form.querySelectorAll('[data-row-select]:not(:disabled)'));
    const pageBox = form.querySelector('[data-cert-page]');
    const matching = form.dataset.certAll ? form.dataset.certAll.split(',') : [];
    const count = form.querySelector('[data-cert-count]');
    const clear = form.querySelector('[data-cert-clear]');
    const selectMatching = form.querySelector('[data-cert-select-matching]');
    const reason = form.querySelector('[name="reason"]');
    const idsField = form.querySelector('[data-cert-ids]');
    const previewName = document.getElementById('certificatePreviewName');

    let saved = {};
    try {
        if (form.dataset.certDone) sessionStorage.removeItem(key);
        saved = JSON.parse(sessionStorage.getItem(key)) || {};
    } catch (e) { /* storage unavailable */ }
    const selected = new Set(saved.ids || []);
    if (saved.reason && !reason.value) reason.value = saved.reason;
    // Someone recommended in the meantime can no longer be ticked.
    form.querySelectorAll('[data-row-select]:disabled').forEach(function (box) { selected.delete(box.value); });

    const save = function () {
        try { sessionStorage.setItem(key, JSON.stringify({ ids: Array.from(selected), reason: reason.value })); } catch (e) { /* storage unavailable */ }
    };
    const render = function () {
        boxes.forEach(function (box) { box.checked = selected.has(box.value); });
        const here = boxes.filter(function (box) { return box.checked; });
        const elsewhere = selected.size - here.length;
        count.textContent = selected.size ? selected.size + ' selected' + (elsewhere ? ' (' + elsewhere + ' not on this page)' : '') : '';
        clear.hidden = !selected.size;
        if (selectMatching) selectMatching.hidden = matching.every(function (id) { return selected.has(id); });
        pageBox.disabled = !boxes.length;
        pageBox.checked = boxes.length > 0 && here.length === boxes.length;
        pageBox.indeterminate = here.length > 0 && here.length < boxes.length;
        if (previewName) previewName.textContent = here.length ? here[0].closest('tr').querySelector('td:nth-child(2) strong').textContent : 'Participant name';
    };
    const toggle = function (id, on) { if (on) selected.add(id); else selected.delete(id); };

    boxes.forEach(function (box) {
        if (box.checked) selected.add(box.value);
        box.addEventListener('change', function () { toggle(box.value, box.checked); save(); render(); });
    });
    pageBox.addEventListener('change', function () { boxes.forEach(function (box) { toggle(box.value, pageBox.checked); }); save(); render(); });
    clear.addEventListener('click', function () { selected.clear(); save(); render(); });
    if (selectMatching) selectMatching.addEventListener('click', function () { matching.forEach(function (id) { selected.add(id); }); save(); render(); });
    reason.addEventListener('input', save);
    form.addEventListener('submit', function () {
        idsField.disabled = selected.size === 0;
        idsField.value = Array.from(selected).join(',');
    });
    render();
});
</script>
@endif
</div>
@endsection
