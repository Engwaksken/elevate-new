@extends('layouts.admin')
@section('title','Learning Dashboard | ElevateHer360 Administration')
@section('content')
@php
    $pct = fn ($v) => $v === null ? '—' : rtrim(rtrim(number_format($v, 1), '0'), '.').'%';
    $attTone = fn ($v) => $v === null ? 'none' : ($v >= 75 ? 'good' : ($v >= 50 ? 'mid' : 'low'));
    $dropTone = fn ($v) => $v === null ? 'none' : ($v <= 10 ? 'good' : ($v <= 25 ? 'mid' : 'low'));
    $s = $summary;
    $link = fn ($route, $params = []) => Route::has($route) ? route($route, $params) : null;
@endphp
<style>
.ld-cards{display:grid;grid-template-columns:repeat(auto-fill,minmax(190px,1fr));gap:12px;margin-bottom:16px}
.ld-card{border:1px solid var(--ad-border,#e4e7ec);border-radius:12px;padding:14px;background:#fff}
.ld-card small{display:block;color:#667085;font-size:.78rem;text-transform:uppercase;letter-spacing:.03em}
.ld-card strong{display:block;font-size:1.6rem;line-height:1.2;margin-top:4px}
.ld-card span{color:#667085;font-size:.8rem}
.ld-card.good strong{color:#027a48}.ld-card.mid strong{color:#b54708}.ld-card.low strong{color:#b42318}
.ld-bar{height:8px;border-radius:99px;background:#eef0f3;overflow:hidden;min-width:70px}
.ld-bar i{display:block;height:100%;border-radius:99px;background:#98a2b3}
.ld-bar.good i{background:#12b76a}.ld-bar.mid i{background:#f79009}.ld-bar.low i{background:#f04438}
.ld-funnel{display:flex;height:14px;border-radius:99px;overflow:hidden;background:#eef0f3;margin:6px 0 8px}
.ld-funnel i{display:block;height:100%}
.ld-legend{display:flex;flex-wrap:wrap;gap:14px;font-size:.82rem;color:#475467}
.ld-legend b{display:inline-block;width:10px;height:10px;border-radius:3px;margin-right:5px;vertical-align:-1px}
.ld-muted{color:#667085;font-size:.85rem}
.ld-filters{display:flex;flex-wrap:wrap;gap:10px;align-items:end}
.ld-filters .form-group{margin:0;min-width:170px}
.ld-months{display:grid;grid-template-columns:repeat(6,1fr);gap:10px;align-items:end}
.ld-month{text-align:center;font-size:.78rem;color:#475467}
.ld-month .ld-cols{display:flex;justify-content:center;align-items:flex-end;gap:4px;height:110px;border-bottom:1px solid #eaecf0;margin-bottom:6px}
.ld-month .ld-cols i{display:block;width:16px;border-radius:4px 4px 0 0;min-height:2px}
@media(max-width:720px){.ld-months{grid-template-columns:repeat(3,1fr)}}
</style>

<div class="admin-page-header">
    <div><span class="admin-eyebrow">Learning</span><h1>Learning Dashboard</h1>
        <p>Attendance and dropouts measured against enrolment, by course and cohort.</p></div>
    <div class="admin-page-actions">
        @if($u = $link('admin.workspace.learning'))<a href="{{ $u }}" class="btn btn-outline"><i class="fas fa-graduation-cap"></i> Learning workspace</a>@endif
        @if($u = $link('admin.course-attendance-report.index'))<a href="{{ $u }}" class="btn btn-outline"><i class="fas fa-clipboard-check"></i> Attendance report</a>@endif
    </div>
</div>

<section class="admin-panel">
    <form method="GET" class="ld-filters" action="{{ route('admin.learning.dashboard') }}">
        <div class="form-group"><label for="ld-course">Course</label><select id="ld-course" name="course_id"><option value="">All courses</option>@foreach($courseOptions as $id => $title)<option value="{{ $id }}" @selected((int) ($filters['course_id'] ?? 0) === (int) $id)>{{ $title }}</option>@endforeach</select></div>
        <div class="form-group"><label for="ld-cohort">Cohort</label><select id="ld-cohort" name="cohort_id"><option value="">All cohorts</option>@foreach($cohortOptions as $id => $name)<option value="{{ $id }}" @selected((int) ($filters['cohort_id'] ?? 0) === (int) $id)>{{ $name }}</option>@endforeach</select></div>
        <div class="form-group"><label for="ld-from">Enrolled / held from</label><input id="ld-from" type="date" name="from" value="{{ $filters['from'] ?? '' }}"></div>
        <div class="form-group"><label for="ld-to">To</label><input id="ld-to" type="date" name="to" value="{{ $filters['to'] ?? '' }}"></div>
        <button class="btn btn-primary"><i class="fas fa-filter"></i> Apply</button>
        @if(array_filter($filters))<a href="{{ route('admin.learning.dashboard') }}" class="btn btn-outline">Clear</a>@endif
    </form>
</section>

@if(! $s)
    <section class="admin-panel"><div class="admin-empty">Enrolment data is not available yet.</div></section>
@else
<div class="ld-cards">
    <div class="ld-card"><small>Enrolled</small><strong>{{ number_format($s['enrolled']) }}</strong><span>{{ number_format($s['active']) }} still learning</span></div>
    <div class="ld-card {{ $attTone($s['attendance_rate']) }}"><small>Attendance rate</small><strong>{{ $pct($s['attendance_rate']) }}</strong><span>{{ number_format($s['attended']) }} of {{ number_format($s['expected']) }} expected</span></div>
    <div class="ld-card {{ $dropTone($s['dropout_rate']) }}"><small>Dropout rate</small><strong>{{ $pct($s['dropout_rate']) }}</strong><span>{{ number_format($s['dropped']) }} of {{ number_format($s['enrolled']) }} enrolled</span></div>
    <div class="ld-card"><small>Completion rate</small><strong>{{ $pct($s['completion_rate']) }}</strong><span>{{ number_format($s['completed']) }} completed</span></div>
    <div class="ld-card"><small>Sessions held</small><strong>{{ number_format($s['sessions']) }}</strong><span>{{ number_format($s['absent']) }} absences · {{ number_format($s['excused']) }} excused</span></div>
    <div class="ld-card {{ $at_risk->isEmpty() ? 'good' : 'low' }}"><small>Low attendance</small><strong>{{ $at_risk->count() }}</strong><span>Learners under 50%</span></div>
</div>

<section class="admin-panel">
    <h2 style="font-size:1.05rem;margin:0 0 4px">Where enrolled learners are now</h2>
    @php
        $funnel = [
            ['Still learning', $s['active'], '#2e90fa'],
            ['Completed', $s['completed'], '#12b76a'],
            ['Failed', $s['failed'], '#f79009'],
            ['Dropped out', $s['dropped'], '#f04438'],
        ];
        $other = max(0, $s['enrolled'] - $s['active'] - $s['completed'] - $s['failed'] - $s['dropped']);
        if ($other) { $funnel[] = ['Other', $other, '#98a2b3']; }
    @endphp
    <div class="ld-funnel" role="img" aria-label="Enrolment status breakdown">
        @foreach($funnel as [$label, $n, $colour])@if($n && $s['enrolled'])<i style="width:{{ $n / $s['enrolled'] * 100 }}%;background:{{ $colour }}" title="{{ $label }}: {{ $n }}"></i>@endif @endforeach
    </div>
    <div class="ld-legend">@foreach($funnel as [$label, $n, $colour])<span><b style="background:{{ $colour }}"></b>{{ $label }} {{ number_format($n) }}@if($s['enrolled']) ({{ $pct($n / $s['enrolled'] * 100) }})@endif</span>@endforeach</div>
    <p class="ld-muted" style="margin:10px 0 0">Attendance rate = present or late marks ÷ (sessions held × learners still enrolled). A learner with no mark for a session counts as absent. Dropouts are withdrawn or cancelled enrolments.</p>
</section>

<section class="admin-panel">
    <h2 style="font-size:1.05rem;margin:0 0 10px">Last six months</h2>
    @php($monthMax = max(1, $months->max('enrolled'), $months->max('dropped')))
    <div class="ld-months">
        @foreach($months as $m)
            <div class="ld-month">
                <div class="ld-cols">
                    <i style="height:{{ $m['enrolled'] / $monthMax * 100 }}%;background:#2e90fa" title="New enrolments: {{ $m['enrolled'] }}"></i>
                    <i style="height:{{ $m['dropped'] / $monthMax * 100 }}%;background:#f04438" title="Dropouts: {{ $m['dropped'] }}"></i>
                </div>
                <strong>{{ $m['label'] }}</strong><br>
                {{ $m['enrolled'] }} in · {{ $m['dropped'] }} out<br>
                <span class="ld-muted">Attendance {{ $pct($m['attendance_rate']) }}</span>
            </div>
        @endforeach
    </div>
    <div class="ld-legend" style="margin-top:10px"><span><b style="background:#2e90fa"></b>New enrolments</span><span><b style="background:#f04438"></b>Dropouts</span><span class="ld-muted">Monthly attendance is of the marks recorded that month.</span></div>
</section>

<section class="admin-panel">
<x-form-tabs id="learning" label="Learning dashboard sections" :tabs="[
    'courses' => ['label' => 'By course', 'icon' => 'fa-book-open'],
    'cohorts' => ['label' => 'By cohort', 'icon' => 'fa-users'],
    'risk' => ['label' => 'Low attendance', 'icon' => 'fa-triangle-exclamation'],
]">
@foreach(['courses' => $courses, 'cohorts' => $cohorts] as $tab => $rows)
<x-form-tab :name="$tab">
    <div style="display:flex;justify-content:flex-end;margin-bottom:8px"><x-export-buttons :params="['list' => $tab]" /></div>
    <div class="admin-table-wrap"><table class="admin-table">
        <thead><tr><th>{{ $tab === 'courses' ? 'Course' : 'Cohort' }}</th><th>Enrolled</th><th>Still learning</th><th>Completed</th><th>Dropped out</th><th style="min-width:130px">Dropout rate</th><th>Sessions</th><th>Attended / expected</th><th style="min-width:130px">Attendance rate</th></tr></thead>
        <tbody>
        @forelse($rows as $r)
            <tr>
                <td><strong>{{ $r['name'] }}</strong></td>
                <td>{{ number_format($r['enrolled']) }}</td>
                <td>{{ number_format($r['active']) }}</td>
                <td>{{ number_format($r['completed']) }}</td>
                <td>{{ number_format($r['dropped']) }}</td>
                <td><div class="ld-bar {{ $dropTone($r['dropout_rate']) }}"><i style="width:{{ min(100, (float) $r['dropout_rate']) }}%"></i></div><small>{{ $pct($r['dropout_rate']) }}</small></td>
                <td>{{ number_format($r['sessions']) }}</td>
                <td>{{ number_format($r['attended']) }} / {{ number_format($r['expected']) }}</td>
                <td><div class="ld-bar {{ $attTone($r['attendance_rate']) }}"><i style="width:{{ min(100, (float) $r['attendance_rate']) }}%"></i></div><small>{{ $r['attendance_rate'] === null ? 'No sessions' : $pct($r['attendance_rate']) }}</small></td>
            </tr>
        @empty
            <tr><td colspan="9"><div class="admin-empty">No enrolments match these filters.</div></td></tr>
        @endforelse
        </tbody>
    </table></div>
</x-form-tab>
@endforeach
<x-form-tab name="risk">
    <div style="display:flex;justify-content:space-between;gap:10px;align-items:center;margin-bottom:8px"><p class="ld-muted" style="margin:0">Learners still enrolled who attended under half the sessions of a course that has held at least three.</p><x-export-buttons :params="['list' => 'at-risk']" /></div>
    <div class="admin-table-wrap"><table class="admin-table">
        <thead><tr><th>Learner</th><th>Course</th><th>Attended</th><th style="min-width:130px">Attendance</th><th>Course progress</th></tr></thead>
        <tbody>
        @forelse($at_risk as $r)
            <tr>
                <td><strong>{{ $r['name'] ?? 'Learner' }}</strong><br><small class="ld-muted">{{ $r['email'] }}</small></td>
                <td>{{ $r['course'] }}</td>
                <td>{{ $r['attended'] }} of {{ $r['sessions'] }}</td>
                <td><div class="ld-bar {{ $attTone($r['rate']) }}"><i style="width:{{ min(100, (float) $r['rate']) }}%"></i></div><small>{{ $pct($r['rate']) }}</small></td>
                <td>{{ $pct($r['progress']) }}</td>
            </tr>
        @empty
            <tr><td colspan="5"><div class="admin-empty">No learners below 50% attendance.</div></td></tr>
        @endforelse
        </tbody>
    </table></div>
</x-form-tab>
</x-form-tabs>
</section>
@endif
@endsection
