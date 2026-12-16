@extends('layouts.admin')
@section('title','MEAL Dashboard | ElevateHer360 Administration')
@section('content')
@php
    $statLink = fn (string $name) => \Illuminate\Support\Facades\Route::has($name) ? route($name) : '';
    $pct = fn ($v) => $v === null ? '—' : rtrim(rtrim(number_format($v, 1), '0'), '.').'%';
    $num = fn ($v) => $v === null ? '—' : rtrim(rtrim(number_format((float) $v, 2), '0'), '.');
    $tone = fn ($v) => $v === null ? 'none' : ($v >= 75 ? 'good' : ($v >= 40 ? 'mid' : 'low'));
    $date = fn ($d) => $d ? \Illuminate\Support\Carbon::parse($d)->format('d M Y') : '—';
    $period = fn ($from, $to) => ($from || $to) ? $date($from).' – '.$date($to) : '—';
    $levelLabels = ['impact' => 'Impact', 'outcome' => 'Outcome', 'output' => 'Output', 'activity' => 'Activity'];
    $link = fn ($route, $params = []) => Route::has($route) ? route($route, $params) : null;
@endphp
<style>
.meal-bar{height:8px;border-radius:99px;background:#eef0f3;overflow:hidden;min-width:80px}
.meal-bar i{display:block;height:100%;border-radius:99px;background:#98a2b3}
.meal-bar.good i{background:#12b76a}.meal-bar.mid i{background:#f79009}.meal-bar.low i{background:#f04438}
.meal-split{display:grid;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:16px}
.meal-h{font-size:1rem;margin:4px 0 10px}
.meal-muted{color:#667085;font-size:.85rem}
.meal-level{display:inline-block;font-size:.7rem;font-weight:700;text-transform:uppercase;letter-spacing:.04em;padding:2px 8px;border-radius:99px;background:#f2f4f7;color:#344054}
.meal-level.impact{background:#f4ebff;color:#6941c6}.meal-level.outcome{background:#eff8ff;color:#175cd3}.meal-level.output{background:#ecfdf3;color:#027a48}.meal-level.activity{background:#fffaeb;color:#b54708}
.meal-tree{list-style:none;margin:0;padding:0}
.meal-tree .meal-tree{margin-left:22px;border-left:2px solid #eaecf0;padding-left:14px}
.meal-node{border:1px solid var(--ad-border,#e4e7ec);border-radius:10px;padding:10px 12px;margin:8px 0;background:#fff}
.meal-node h4{margin:4px 0 2px;font-size:.95rem}
.meal-ind{display:grid;grid-template-columns:minmax(160px,2fr) repeat(3,minmax(60px,auto)) minmax(110px,1fr);gap:8px;align-items:center;font-size:.83rem;padding:6px 0;border-top:1px dashed #eaecf0}
@media(max-width:720px){.meal-ind{grid-template-columns:1fr 1fr}}
</style>

@include('admin.dashboard._tabs')
<div class="admin-page-header">
    <div><span class="admin-eyebrow">Monitoring, Evaluation, Accountability & Learning</span><h1>MEAL Dashboard</h1>
        <p>Overall impact, programme and project performance, reports, surveys and the results framework.</p></div>
    <div class="admin-page-actions">
        @if($u = $link('admin.meal.reports.index'))<a href="{{ $u }}" class="btn btn-outline"><i class="fas fa-file-lines"></i> Reports</a>@endif
        @if($u = $link('admin.learning.dashboard'))<a href="{{ $u }}" class="btn btn-outline"><i class="fas fa-user-graduate"></i> Learning dashboard</a>@endif
        @if($u = $link('admin.indicators.index'))<a href="{{ $u }}" class="btn btn-primary"><i class="fas fa-chart-line"></i> Indicators</a>@endif
    </div>
</div>

<section class="admin-panel">
<x-form-tabs id="meal" label="MEAL dashboard sections" :tabs="[
    'impact' => ['label' => 'Overall Impact', 'icon' => 'fa-bullseye'],
    'programmes' => ['label' => 'Programs', 'icon' => 'fa-diagram-project'],
    'projects' => ['label' => 'Projects', 'icon' => 'fa-folder-tree'],
    'reports' => ['label' => 'Reports', 'icon' => 'fa-chart-column'],
    'surveys' => ['label' => 'Surveys', 'icon' => 'fa-square-poll-vertical'],
    'frameworks' => ['label' => 'Main Frameworks', 'icon' => 'fa-layer-group'],
    'results' => ['label' => 'Results Framework', 'icon' => 'fa-sitemap'],
]">

{{-- ============================================================ Overall impact --}}
<x-form-tab name="impact">
    <div class="admin-stats-grid">
        <div class="admin-stat" data-href="{{ $statLink('admin.participants.index') }}"><div><small>Participants reached</small><strong>{{ number_format($overview['participants']) }}</strong><span class="admin-stat-hint">Registered participants</span></div></div>
        <div class="admin-stat" data-href="{{ $statLink('admin.elearning.enrolments.index') }}"><div><small>Enrolments</small><strong>{{ number_format($overview['enrolments']) }}</strong><span class="admin-stat-hint">{{ number_format($overview['completed']) }} completed</span></div></div>
        <div class="admin-stat" data-href="{{ $statLink('admin.elearning.enrolments.index') }}"><div><small>Completion rate</small><strong>{{ $pct($overview['completion_rate']) }}</strong><span class="admin-stat-hint">Of all enrolments</span></div></div>
        <div class="admin-stat" data-href="{{ $statLink('admin.elearning.enrolments.index') }}"><div><small>Dropout rate</small><strong>{{ $pct($overview['dropout_rate']) }}</strong><span class="admin-stat-hint">Withdrawn or cancelled</span></div></div>
        <div class="admin-stat" data-href="{{ $statLink('admin.elearning.certificates.index') }}"><div><small>Certificates</small><strong>{{ number_format($overview['certificates']) }}</strong><span class="admin-stat-hint">Issued</span></div></div>
        <div class="admin-stat" data-href="{{ $statLink('admin.jobs.outcomes.index') }}"><div><small>Verified outcomes</small><strong>{{ number_format($overview['verified_outcomes']) }}</strong><span class="admin-stat-hint">Jobs, income and more</span></div></div>
        <div class="admin-stat" data-href="{{ $statLink('admin.mentorship.matches.index') }}"><div><small>Active mentorships</small><strong>{{ number_format($overview['active_mentorships']) }}</strong><span class="admin-stat-hint">Mentor matches</span></div></div>
        <div class="admin-stat" data-href="{{ $statLink('admin.indicators.index') }}"><div><small>Indicators on track</small><strong>{{ $overview['indicators_on_track'] }} / {{ $overview['indicators'] }}</strong><span class="admin-stat-hint">{{ $overview['indicators_behind'] }} behind · {{ $overview['indicators_no_data'] }} without data</span></div></div>
    </div>
    <div class="meal-split">
        <div>
            <h3 class="meal-h">Impact indicators</h3>
            @forelse($overview['impact'] as $i)
                @include('admin.me.partials.indicator-row', ['i' => $i])
            @empty
                <p class="meal-muted">No impact-level indicators yet. Add them under Indicators with the result level "Impact".</p>
            @endforelse
            <h3 class="meal-h" style="margin-top:16px">Outcome indicators</h3>
            @forelse($overview['outcome'] as $i)
                @include('admin.me.partials.indicator-row', ['i' => $i])
            @empty
                <p class="meal-muted">No outcome-level indicators yet.</p>
            @endforelse
        </div>
        <div>
            <h3 class="meal-h">Verified participant outcomes</h3>
            @php($outcomeMax = max(1, ...array_values($overview['outcomes_by_type'] ?: [0])))
            @forelse($overview['outcomes_by_type'] as $type => $n)
                <div style="display:flex;gap:10px;align-items:center;margin-bottom:8px"><span style="flex:0 0 45%">{{ $type }}</span><div class="meal-bar good" style="flex:1"><i style="width:{{ $n / $outcomeMax * 100 }}%"></i></div><strong style="min-width:36px;text-align:right">{{ $n }}</strong></div>
            @empty
                <p class="meal-muted">No verified outcomes yet.</p>
            @endforelse
            <h3 class="meal-h" style="margin-top:16px">At a glance</h3>
            @foreach([['Active programmes', $overview['programmes_active']], ['Active projects', $overview['projects_active']], ['Survey responses submitted', $overview['survey_responses']]] as [$label, $n])
                <div style="display:flex;justify-content:space-between;gap:8px;padding:8px 0;border-bottom:1px solid #f2f4f7"><span>{{ $label }}</span><strong>{{ number_format($n) }}</strong></div>
            @endforeach
        </div>
    </div>
</x-form-tab>

{{-- ================================================================ Programmes --}}
<x-form-tab name="programmes">
    <div style="display:flex;justify-content:space-between;gap:10px;align-items:center;margin-bottom:10px"><p class="meal-muted" style="margin:0">Enrolments come from each programme's courses (or cohorts).</p>@if($u = $link('admin.programmes.index'))<a href="{{ $u }}" class="btn btn-outline btn-sm">Manage programmes</a>@endif</div>
    <div class="admin-table-wrap"><table class="admin-table">
        <thead><tr><th>Programme</th><th>Status</th><th>Period</th><th>Projects</th><th>Cohorts</th><th>Enrolled</th><th>Completed</th><th>Dropped out</th><th>Targets met</th><th>Indicators</th><th style="min-width:140px">Progress</th></tr></thead>
        <tbody>
        @forelse($programmes as $p)
            <tr>
                <td><strong>{{ $p['name'] }}</strong>@if($p['code'])<br><small class="meal-muted">{{ $p['code'] }}</small>@endif</td>
                <td><span class="status-chip {{ $p['status'] }}">{{ ucfirst((string) $p['status']) }}</span></td>
                <td><small>{{ $period($p['start_date'], $p['end_date']) }}</small></td>
                <td>{{ $p['projects'] }}</td><td>{{ $p['cohorts'] }}</td>
                <td>{{ number_format($p['enrolled']) }}</td><td>{{ number_format($p['completed']) }}</td>
                <td>{{ number_format($p['dropped']) }}@if($p['enrolled'])<br><small class="meal-muted">{{ $pct($p['dropped'] / $p['enrolled'] * 100) }}</small>@endif</td>
                <td>{{ $p['targets_achieved'] }} / {{ $p['targets'] }}</td>
                <td>{{ $p['indicators'] }}</td>
                <td><div class="meal-bar {{ $tone($p['progress']) }}"><i style="width:{{ min(100, $p['progress']) }}%"></i></div><small>{{ $pct($p['progress']) }}</small></td>
            </tr>
        @empty
            <tr><td colspan="11"><div class="admin-empty">No programmes yet.</div></td></tr>
        @endforelse
        </tbody>
    </table></div>
</x-form-tab>

{{-- ================================================================== Projects --}}
<x-form-tab name="projects">
    <div style="display:flex;justify-content:space-between;gap:10px;align-items:center;margin-bottom:10px"><p class="meal-muted" style="margin:0">Progress is the average of each project's workplan activities.</p>@if($u = $link('admin.projects.index'))<a href="{{ $u }}" class="btn btn-outline btn-sm">Manage projects</a>@endif</div>
    <div class="admin-table-wrap"><table class="admin-table">
        <thead><tr><th>Project</th><th>Programme</th><th>Status</th><th>Period</th><th>Activities done</th><th>Enrolled</th><th>Completed</th><th>Indicators on track</th><th style="min-width:140px">Progress</th></tr></thead>
        <tbody>
        @forelse($projects as $p)
            <tr>
                <td><strong>{{ $p['name'] }}</strong>@if($p['code'])<br><small class="meal-muted">{{ $p['code'] }}</small>@endif</td>
                <td>{{ $p['programme'] ?? '—' }}</td>
                <td><span class="status-chip {{ $p['status'] }}">{{ ucfirst((string) $p['status']) }}</span></td>
                <td><small>{{ $period($p['start_date'], $p['end_date']) }}</small></td>
                <td>{{ $p['activities_done'] }} / {{ $p['activities'] }}</td>
                <td>{{ number_format($p['enrolled']) }}</td><td>{{ number_format($p['completed']) }}</td>
                <td>{{ $p['indicators_on_track'] }} / {{ $p['indicators'] }}</td>
                <td><div class="meal-bar {{ $tone($p['progress']) }}"><i style="width:{{ min(100, (float) $p['progress']) }}%"></i></div><small>{{ $pct($p['progress']) }}</small></td>
            </tr>
        @empty
            <tr><td colspan="9"><div class="admin-empty">No projects yet.</div></td></tr>
        @endforelse
        </tbody>
    </table></div>
</x-form-tab>

{{-- =================================================================== Reports --}}
<x-form-tab name="reports">
    <div class="admin-stats-grid">
        <div class="admin-stat" data-href="{{ $statLink('admin.indicators.index') }}"><div><small>Results to verify</small><strong>{{ $reports['counts']['pending_results'] }}</strong><span class="admin-stat-hint">Indicator results submitted</span></div></div>
        <div class="admin-stat" data-href="{{ $statLink('admin.indicators.index') }}"><div><small>Verified results</small><strong>{{ $reports['counts']['verified_results'] }}</strong><span class="admin-stat-hint">All periods</span></div></div>
        <div class="admin-stat" data-href="{{ $statLink('admin.jobs.outcomes.index') }}"><div><small>Outcomes to verify</small><strong>{{ $reports['pending_outcomes'] }}</strong><span class="admin-stat-hint">Participant outcomes</span></div></div>
        <div class="admin-stat" data-href="{{ $statLink('admin.attendance-analytics.index') }}"><div><small>Attendance sessions</small><strong>{{ number_format($reports['counts']['attendance_sessions']) }}</strong><span class="admin-stat-hint">Recorded</span></div></div>
    </div>
    <div class="meal-split">
        <div>
            <h3 class="meal-h">Reports</h3>
            <div class="admin-table-wrap"><table class="admin-table"><tbody>
                @foreach([
                    ['admin.meal.reports.index', 'MEAL reports: monthly, quarterly, annual, course calls and more', 'fa-file-lines'],
                    ['admin.meal.stories.index', 'Success stories', 'fa-star'],
                    ['admin.learning.dashboard', 'Learning: attendance and dropouts', 'fa-user-graduate'],
                    ['admin.course-attendance-report.index', 'Course attendance report', 'fa-clipboard-check'],
                    ['admin.participant-attendance-summary.index', 'Participant attendance summary', 'fa-user-check'],
                    ['admin.reports.mentorship-tracking', 'Mentorship tracking', 'fa-people-arrows'],
                    ['admin.reports.jobs-tracking', 'Jobs and placements tracking', 'fa-briefcase'],
                    ['admin.projects.dashboard', 'Projects dashboard', 'fa-folder-tree'],
                    ['admin.workplans.index', 'Workplans', 'fa-diagram-project'],
                    ['admin.workspace.reports', 'All reports', 'fa-chart-column'],
                ] as [$route, $label, $icon])
                    @if($u = $link($route))<tr><td><i class="fas {{ $icon }}" aria-hidden="true" style="width:20px;color:#667085"></i> <a href="{{ $u }}">{{ $label }}</a></td></tr>@endif
                @endforeach
            </tbody></table></div>
        </div>
        <div>
            <h3 class="meal-h">Indicator results waiting for verification</h3>
            @forelse($reports['pending_results'] as $r)
                <div style="display:flex;justify-content:space-between;gap:8px;padding:6px 0;border-bottom:1px solid #f2f4f7"><span>{{ $r->indicator?->name ?? 'Indicator' }}<br><small class="meal-muted">{{ $r->reporting_period }}</small></span><strong>{{ $num($r->actual_numeric) }}</strong></div>
            @empty
                <p class="meal-muted">Nothing waiting.</p>
            @endforelse
            <h3 class="meal-h" style="margin-top:16px">Recently verified</h3>
            @forelse($reports['recent_verified'] as $r)
                <div style="display:flex;justify-content:space-between;gap:8px;padding:6px 0;border-bottom:1px solid #f2f4f7"><span>{{ $r->indicator?->name ?? 'Indicator' }}<br><small class="meal-muted">{{ $r->reporting_period }} · {{ $r->verified_at?->format('d M Y') }}</small></span><strong>{{ $num($r->actual_numeric) }} {{ $r->indicator?->unit_of_measure }}</strong></div>
            @empty
                <p class="meal-muted">No verified results yet.</p>
            @endforelse
        </div>
    </div>
</x-form-tab>

{{-- =================================================================== Surveys --}}
<x-form-tab name="surveys">
    <div style="display:flex;justify-content:flex-end;margin-bottom:10px">@if($u = $link('admin.surveys.index'))<a href="{{ $u }}" class="btn btn-outline btn-sm">Manage surveys</a>@endif</div>
    <div class="admin-table-wrap"><table class="admin-table">
        <thead><tr><th>Survey</th><th>Status</th><th>Questions</th><th>Responses</th><th>Drafts</th><th>Average score</th><th>Open</th><th></th></tr></thead>
        <tbody>
        @forelse($surveys as $s)
            <tr>
                <td><strong>{{ $s['title'] }}</strong><br><small class="meal-muted">{{ ucfirst(str_replace('_', ' ', (string) $s['access'])) }}</small></td>
                <td><span class="status-chip {{ $s['status'] }}">{{ ucfirst((string) $s['status']) }}</span></td>
                <td>{{ $s['questions'] }}</td>
                <td>{{ number_format($s['submitted']) }}</td>
                <td>{{ number_format($s['drafts']) }}</td>
                <td>{{ $s['average_score'] === null ? '—' : $pct($s['average_score']) }}</td>
                <td><small>{{ $s['opens_at'] ? $s['opens_at']->format('d M Y') : 'Any time' }} – {{ $s['closes_at'] ? $s['closes_at']->format('d M Y') : 'no end' }}</small></td>
                <td>@if($u = $link('admin.surveys.responses', $s['id']))<a href="{{ $u }}" class="btn btn-outline btn-sm">Responses</a>@endif</td>
            </tr>
        @empty
            <tr><td colspan="8"><div class="admin-empty">No surveys yet.</div></td></tr>
        @endforelse
        </tbody>
    </table></div>
</x-form-tab>

{{-- =========================================================== Main frameworks --}}
<x-form-tab name="frameworks">
    <div style="display:flex;justify-content:flex-end;margin-bottom:10px">@if($u = $link('admin.results-framework.index'))<a href="{{ $u }}" class="btn btn-outline btn-sm">Manage frameworks</a>@endif</div>
    <div class="admin-table-wrap"><table class="admin-table">
        <thead><tr><th>Framework</th><th>Programme / project</th><th>Impact</th><th>Outcomes</th><th>Outputs</th><th>Activities</th><th>Indicators on track</th><th style="min-width:140px">Average achievement</th><th></th></tr></thead>
        <tbody>
        @forelse($frameworks as $f)
            <tr>
                <td><strong>{{ $f['title'] }}</strong>@if($f['description'])<br><small class="meal-muted">{{ \Illuminate\Support\Str::limit($f['description'], 90) }}</small>@endif</td>
                <td>{{ collect([$f['programme'], $f['project']])->filter()->join(' / ') ?: '—' }}</td>
                <td>{{ $f['levels']['impact'] }}</td><td>{{ $f['levels']['outcome'] }}</td><td>{{ $f['levels']['output'] }}</td><td>{{ $f['levels']['activity'] }}</td>
                <td>{{ $f['on_track'] }} / {{ $f['indicators'] }}</td>
                <td><div class="meal-bar {{ $tone($f['average']) }}"><i style="width:{{ min(100, (float) $f['average']) }}%"></i></div><small>{{ $pct($f['average']) }}</small></td>
                <td><a href="{{ route('admin.meal.dashboard', ['framework' => $f['id']]) }}#meal-results" class="btn btn-outline btn-sm">View results</a></td>
            </tr>
        @empty
            <tr><td colspan="9"><div class="admin-empty">No frameworks yet.</div></td></tr>
        @endforelse
        </tbody>
    </table></div>
</x-form-tab>

{{-- ========================================================= Results framework --}}
<x-form-tab name="results">
    <form method="GET" action="{{ route('admin.meal.dashboard') }}" style="display:flex;gap:8px;align-items:end;margin-bottom:12px;flex-wrap:wrap">
        <div class="form-group" style="margin:0;min-width:260px"><label for="meal-fw">Framework</label>
            <select id="meal-fw" name="framework" onchange="this.form.action=this.form.action.split('#')[0]+'#meal-results';this.form.submit()"><option value="">All frameworks</option>@foreach($frameworks as $f)<option value="{{ $f['id'] }}" @selected($frameworkId === $f['id'])>{{ $f['title'] }}</option>@endforeach</select></div>
        <noscript><button class="btn btn-outline">Show</button></noscript>
        <p class="meal-muted" style="margin:0 0 6px">Achievement is the latest verified actual against the latest target. Green: 75% or more; amber: 40–74%; red: under 40%.</p>
    </form>
    @forelse($tree as $f)
        <h3 class="meal-h" style="margin-top:14px"><i class="fas fa-sitemap" aria-hidden="true"></i> {{ $f['title'] }}</h3>
        @if($f['results'])
            @include('admin.me.partials.result-tree', ['nodes' => $f['results']])
        @else
            <p class="meal-muted">This framework has no results yet.</p>
        @endif
    @empty
        <div class="admin-empty">No results framework yet.</div>
    @endforelse
</x-form-tab>

</x-form-tabs>
</section>
@endsection
