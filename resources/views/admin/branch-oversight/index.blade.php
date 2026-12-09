@extends('layouts.admin')
@section('title','Branch Oversight | ElevateHer360 Administration')
@section('content')
@php($fmt = fn ($n) => number_format((int) $n))

<div class="admin-page-header">
<div>
    <span class="admin-eyebrow">Programme Management</span>
    <h1>Branch Oversight</h1>
    <p>{{ $limited ? 'Participants, cohorts and instructor activity at the branches assigned to you.' : 'Participants, cohorts and instructor activity at every branch.' }}</p>
</div>
<div class="admin-page-actions">
    @if(auth()->user()?->hasPermission('users.view'))
    <a href="{{ route('admin.participants.index', array_filter(['branch_id' => $selected?->id])) }}" class="btn btn-outline"><i class="fas fa-user-graduate"></i> Participants</a>
    @endif
</div>
</div>
@include('admin.shared.feedback')

@if($limited && $branches->isEmpty())
<div class="admin-panel"><div class="admin-empty"><i class="fas fa-code-branch"></i><strong>No branch assigned yet</strong><span>A Program Officer works with the branches on their account. Ask an administrator to add your branches under Users → Assignments.</span></div></div>
@else

<div class="admin-panel">
<form method="GET" class="admin-toolbar" data-auto-filter>
    @if($selected)<input type="hidden" name="branch_id" value="{{ $selected->id }}">@endif
    <div class="search-box"><i class="fas fa-magnifying-glass"></i><input type="search" name="search" value="{{ $search }}" placeholder="Filter branches..." aria-label="Filter branches" data-bo-search></div>
    <select name="days" aria-label="Activity period">
        @foreach(\App\Http\Controllers\Admin\ProgrammeManagement\BranchOversightController::RANGES as $range)
            <option value="{{ $range }}" @selected($days === $range)>Last {{ $range }} days</option>
        @endforeach
    </select>
    <button class="btn btn-primary btn-sm">Apply</button>
</form>

<div class="bo-cards">
@foreach($summaries as $row)
    @php($branch = $row['branch'])
    <a class="bo-card {{ $selected?->id === $branch->id ? 'is-selected' : '' }}" href="{{ route('admin.branch-oversight.index', ['branch_id' => $branch->id, 'days' => $days]) }}" data-bo-card data-bo-text="{{ strtolower($branch->name.' '.$branch->code.' '.$branch->district) }}">
        <div class="bo-card-top"><strong>{{ $branch->name }}</strong>@unless($branch->is_active)<span class="status-chip inactive">Inactive</span>@endunless</div>
        @if($branch->district)<small>{{ $branch->district }}</small>@endif
        <dl>
            <div><dt>Participants</dt><dd>{{ $fmt($row['participants']) }}</dd></div>
            <div><dt>Active ({{ $days }}d)</dt><dd>{{ $fmt($row['active_participants']) }}</dd></div>
            <div><dt>Running cohorts</dt><dd>{{ $fmt($row['cohorts']) }}</dd></div>
            <div><dt>Instructors</dt><dd>{{ $fmt($row['instructors']) }}</dd></div>
            <div><dt>Sessions ({{ $days }}d)</dt><dd>{{ $fmt($row['sessions']) }}</dd></div>
        </dl>
    </a>
@endforeach
<p class="admin-cell-hint" data-bo-empty hidden>No branches match your filter.</p>
</div>
</div>

@if($selected && $detail)
<div class="bo-detail-head">
    <h2>{{ $selected->name }}</h2>
    <div>
        <span class="status-chip approved">{{ $fmt($detail['enrolment_counts']['active']) }} active enrolments</span>
        <span class="status-chip in_progress">{{ $fmt($detail['enrolment_counts']['completed']) }} completed</span>
        <span class="status-chip cancelled">{{ $fmt($detail['enrolment_counts']['withdrawn']) }} withdrawn / failed</span>
    </div>
    <div class="bo-toggle-all">
        <button type="button" class="btn btn-outline btn-sm" data-bo-expand-all><i class="fas fa-angles-down"></i> Expand all</button>
        <button type="button" class="btn btn-outline btn-sm" data-bo-collapse-all><i class="fas fa-angles-up"></i> Collapse all</button>
    </div>
</div>

<section class="admin-panel bo-section" data-bo-section>
    <button type="button" class="bo-section-toggle" aria-expanded="true" aria-controls="bo-instructors"><i class="fas fa-chevron-right bo-chevron"></i> <h3>Instructor activity <small>(last {{ $days }} days)</small></h3><span class="bo-count">{{ $detail['instructors']->count() }}</span></button>
    <div id="bo-instructors" class="bo-section-body">
    <div class="admin-table-wrap"><table class="admin-table">
        <thead><tr><th>Instructor</th><th>Courses</th><th>Submissions graded</th><th>Awaiting grading</th><th>Announcements</th><th>Last sign-in</th></tr></thead>
        <tbody>
        @forelse($detail['instructors'] as $row)
            <tr>
                <td><strong>{{ $row['user']->name }}</strong><small class="admin-cell-hint">{{ $row['user']->email }}</small></td>
                <td>{{ $row['courses']->pluck('title')->implode(', ') ?: '—' }}</td>
                <td>{{ $fmt($row['graded']) }}</td>
                <td>@if($row['awaiting'] > 0)<span class="status-chip pending">{{ $fmt($row['awaiting']) }}</span>@else 0 @endif</td>
                <td>{{ $fmt($row['announcements']) }}</td>
                <td>{{ $row['last_login'] ? $row['last_login']->diffForHumans() : 'Never' }}</td>
            </tr>
        @empty
            <tr><td colspan="6"><div class="admin-empty">No instructors are assigned to this branch.</div></td></tr>
        @endforelse
        </tbody>
    </table></div>
    <p class="admin-cell-hint">“Awaiting grading” counts this branch’s participants’ submitted work in the instructor’s courses that has no grade yet.</p>
    </div>
</section>

<section class="admin-panel bo-section" data-bo-section>
    <button type="button" class="bo-section-toggle" aria-expanded="true" aria-controls="bo-sessions"><i class="fas fa-chevron-right bo-chevron"></i> <h3>Recent class sessions</h3><span class="bo-count">{{ $detail['sessions']->count() }}</span></button>
    <div id="bo-sessions" class="bo-section-body">
    <div class="admin-table-wrap"><table class="admin-table">
        <thead><tr><th>Date</th><th>Session</th><th>Course</th><th>Cohort</th><th>Present / recorded</th></tr></thead>
        <tbody>
        @forelse($detail['sessions'] as $session)
            <tr>
                <td>{{ optional($session->session_date)->format('d M Y') ?? '—' }}</td>
                <td>{{ $session->title ?: 'Session' }}@if($session->venue)<small class="admin-cell-hint">{{ $session->venue }}</small>@endif</td>
                <td>{{ $session->course?->title ?? '—' }}</td>
                <td>{{ $session->cohort?->name ?? '—' }}</td>
                <td>{{ $fmt($session->present_count) }} / {{ $fmt($session->records_count) }}</td>
            </tr>
        @empty
            <tr><td colspan="5"><div class="admin-empty">No attendance has been taken for this branch’s cohorts yet.</div></td></tr>
        @endforelse
        </tbody>
    </table></div>
    </div>
</section>

<section class="admin-panel bo-section" data-bo-section>
    <button type="button" class="bo-section-toggle" aria-expanded="false" aria-controls="bo-cohorts"><i class="fas fa-chevron-right bo-chevron"></i> <h3>Cohorts</h3><span class="bo-count">{{ $detail['cohorts']->count() }}</span></button>
    <div id="bo-cohorts" class="bo-section-body" hidden>
    <div class="admin-table-wrap"><table class="admin-table">
        <thead><tr><th>Cohort</th><th>Status</th><th>Dates</th></tr></thead>
        <tbody>
        @forelse($detail['cohorts'] as $cohort)
            <tr>
                <td><strong>{{ $cohort->name }}</strong>@if($cohort->code)<small class="admin-cell-hint">{{ $cohort->code }}</small>@endif</td>
                <td><span class="status-chip {{ $cohort->status }}">{{ ucfirst($cohort->status) }}</span></td>
                <td>{{ optional($cohort->start_date)->format('d M Y') ?? '—' }} – {{ optional($cohort->end_date)->format('d M Y') ?? '—' }}</td>
            </tr>
        @empty
            <tr><td colspan="3"><div class="admin-empty">No cohorts run at this branch.</div></td></tr>
        @endforelse
        </tbody>
    </table></div>
    </div>
</section>

<section class="admin-panel bo-section" data-bo-section>
    <button type="button" class="bo-section-toggle" aria-expanded="false" aria-controls="bo-followup"><i class="fas fa-chevron-right bo-chevron"></i> <h3>Participants to follow up <small>(no sign-in in {{ $days }} days)</small></h3><span class="bo-count">{{ $detail['inactive_participants']->count() }}</span></button>
    <div id="bo-followup" class="bo-section-body" hidden>
    <div class="admin-table-wrap"><table class="admin-table">
        <thead><tr><th>Participant</th><th>Code</th><th>Last sign-in</th></tr></thead>
        <tbody>
        @forelse($detail['inactive_participants'] as $participant)
            <tr>
                <td><strong>{{ $participant->name }}</strong><small class="admin-cell-hint">{{ $participant->email }}</small></td>
                <td>{{ $participant->participant_code ?: '—' }}</td>
                <td>{{ $participant->last_login_at ? $participant->last_login_at->diffForHumans() : 'Never' }}</td>
            </tr>
        @empty
            <tr><td colspan="3"><div class="admin-empty">Every active participant has signed in recently.</div></td></tr>
        @endforelse
        </tbody>
    </table></div>
    <p class="admin-cell-hint">Shows up to 10, longest without signing in first.</p>
    </div>
</section>
@elseif($branches->isNotEmpty())
<div class="admin-panel"><div class="admin-empty"><i class="fas fa-hand-pointer"></i><strong>Choose a branch</strong><span>Open a branch above to see its instructors’ activity, class sessions, cohorts and participants to follow up.</span></div></div>
@endif
@endif

<style>
.bo-cards{display:grid;grid-template-columns:repeat(auto-fill,minmax(230px,1fr));gap:10px;margin-top:10px}
.bo-card{display:flex;flex-direction:column;gap:4px;padding:12px 14px;border:1px solid #e4e7ec;border-radius:10px;background:#fff;color:inherit;text-decoration:none}
.bo-card:hover{border-color:#800000}
.bo-card.is-selected{border-color:#800000;box-shadow:0 0 0 2px rgba(128,0,0,.12)}
.bo-card[hidden],.bo-section-body[hidden],[data-bo-empty][hidden]{display:none!important}
.bo-card-top{display:flex;justify-content:space-between;align-items:center;gap:6px}
.bo-card small{color:#667085;font-size:.72rem}
.bo-card dl{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:4px 10px;margin:6px 0 0}
.bo-card dt{color:#667085;font-size:.68rem}
.bo-card dd{margin:0;font-weight:700;color:#172033}
.bo-detail-head{display:flex;flex-wrap:wrap;align-items:center;gap:10px;margin:18px 0 10px}
.bo-detail-head h2{margin:0;font-size:1.1rem}
.bo-detail-head > div{display:flex;flex-wrap:wrap;gap:6px}
.bo-toggle-all{margin-left:auto}
.bo-section{margin-bottom:12px}
.bo-section-toggle{display:flex;align-items:center;gap:8px;width:100%;padding:0;border:0;background:transparent;font:inherit;color:inherit;text-align:left;cursor:pointer}
.bo-section-toggle h3{margin:0;font-size:.95rem}
.bo-section-toggle h3 small{color:#667085;font-weight:400}
.bo-chevron{width:12px;font-size:.75rem;color:#667085;transition:transform .15s ease}
.bo-section-toggle[aria-expanded="true"] .bo-chevron{transform:rotate(90deg)}
.bo-count{margin-left:auto;padding:1px 9px;border-radius:999px;background:#eef0f3;color:#475467;font-size:.72rem;font-weight:700}
.bo-section-body{margin-top:10px}
</style>
<script>
document.addEventListener('DOMContentLoaded', function () {
    var search = document.querySelector('[data-bo-search]');
    function filterCards() {
        var term = (search?.value || '').trim().toLowerCase(), any = false;
        document.querySelectorAll('[data-bo-card]').forEach(function (card) {
            var show = term === '' || card.dataset.boText.indexOf(term) !== -1;
            card.hidden = !show; if (show) any = true;
        });
        var empty = document.querySelector('[data-bo-empty]');
        if (empty) empty.hidden = any;
    }
    search?.addEventListener('input', filterCards);
    filterCards();

    function setOpen(button, open) {
        button.setAttribute('aria-expanded', open ? 'true' : 'false');
        var body = document.getElementById(button.getAttribute('aria-controls'));
        if (body) body.hidden = !open;
    }
    document.querySelectorAll('.bo-section-toggle').forEach(function (button) {
        button.addEventListener('click', function () { setOpen(button, button.getAttribute('aria-expanded') !== 'true'); });
    });
    document.querySelector('[data-bo-expand-all]')?.addEventListener('click', function () { document.querySelectorAll('.bo-section-toggle').forEach(function (b) { setOpen(b, true); }); });
    document.querySelector('[data-bo-collapse-all]')?.addEventListener('click', function () { document.querySelectorAll('.bo-section-toggle').forEach(function (b) { setOpen(b, false); }); });
});
</script>
@endsection
