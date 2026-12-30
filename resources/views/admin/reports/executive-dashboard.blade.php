@extends('layouts.admin')
@section('title','Executive Dashboard | ElevateHer360 Administration')
@section('content')
@include('admin.dashboard._tabs')
<div class="admin-page-header">
<div>
<span class="admin-eyebrow">Executive Reporting</span>
<h1>Executive Dashboard</h1>
<p>{{ $overview ? 'What needs attention, then strategy, departments, money and risks.' : 'Organisation-wide operational snapshot across programmes, learning, mentorship, jobs, MEAL, HR, assets and procurement.' }}</p>
</div>
<div class="admin-page-actions">
@if($overview)
@if(count($planYears) > 1)<form method="GET" data-auto-filter><select name="plan_year" aria-label="Year">@foreach($planYears as $y)<option value="{{ $y }}" @selected($y === $planYear)>{{ $y }}</option>@endforeach</select><button class="btn btn-outline btn-sm">Show</button></form>@endif
<x-export-buttons :formats="[]">@foreach(['pdf' => ['PDF', 'fa-file-pdf'], 'xlsx' => ['Excel', 'fa-file-excel']] as $format => [$label, $icon])<a rel="nofollow" href="{{ route('admin.executive-dashboard', ['report' => 'performance', 'plan_year' => $planYear, 'export' => $format]) }}"><i class="fas {{ $icon }}" aria-hidden="true"></i> Export {{ $label }}</a>@endforeach</x-export-buttons>
@endif
<a class="btn btn-primary" href="#donors"><i class="fas fa-hand-holding-dollar" aria-hidden="true"></i> Donor reporting</a></div>
</div>

@if($overview)
<section class="admin-panel executive-section"><div class="admin-panel-head"><div><h2>Needs my attention</h2></div></div>
@if($attention)<ul class="xa">@foreach($attention as $item)<li class="{{ $item['tone'] === 'danger' ? 'is-late' : '' }}">@if($item['url'])<a href="{{ $item['url'] }}">@endif<strong>{{ number_format($item['value']) }}</strong><span>{{ $item['label'] }}</span>@if($item['url'])</a>@endif</li>@endforeach</ul>
@else<div class="admin-empty">Nothing is waiting for you.</div>@endif</section>
<style>
.xa{display:grid;grid-template-columns:repeat(auto-fill,minmax(min(100%,270px),1fr));gap:8px;list-style:none;margin:0;padding:0}
.xa li{border:1px solid #e4e7ec;border-left:4px solid #d4af37;border-radius:8px;background:#fff}.xa li.is-late{border-left-color:#b42318}
.xa li>a,.xa li:not(:has(a)){display:flex;gap:10px;align-items:baseline;padding:10px 12px;color:inherit;text-decoration:none}.xa li>a:hover span{text-decoration:underline}
.xa strong{min-width:1.6em;font-size:1.05rem}.xa .is-late strong{color:#b42318}
</style>
@include('admin.planning._overview')
@endif

@php
$groups=[
    'People & Learning'=>[
        ['participants','Participants','fa-users','admin.participants.index'],
        ['staff','Staff','fa-user-tie','admin.users.index'],
        ['published_courses','Published Courses','fa-graduation-cap','admin.elearning.courses.index'],
        ['active_enrolments','Active Enrolments','fa-user-check','admin.elearning.enrolments.index'],
        ['completed_learners','Completed Learners','fa-circle-check','admin.elearning.enrolments.index',['status' => 'completed']],
        ['certificates','Certificates','fa-award','admin.elearning.certificates.index'],
    ],
    'Programmes & Outcomes'=>[
        ['active_programmes','Active Programmes','fa-diagram-project','admin.programmes.index'],
        ['active_mentorships','Active Mentorships','fa-handshake','admin.mentorship.matches.index'],
        ['job_applications','Job Applications','fa-briefcase','admin.jobs.applications.index'],
        ['verified_outcomes','Verified Outcomes','fa-bullseye','admin.jobs.outcomes.index'],
        ['approved_workplans','Approved Workplans','fa-list-check','admin.workplans.index'],
        ['pending_indicator_results','Pending Indicator Results','fa-clock','admin.indicators.index'],
    ],
    'Operations'=>[
        ['active_employees','Active Employees','fa-id-badge','admin.hr.employees.index'],
        ['pending_leave','Pending Leave','fa-calendar-minus','admin.hr.leave.index'],
        ['active_assets','Active Assets','fa-laptop','admin.assets.index'],
        ['open_purchase_requests','Open Purchase Requests','fa-cart-shopping','admin.procurement.requests.index'],
        ['active_projects','Active Projects','fa-diagram-project','admin.projects.index'],
        ['project_follow_up','Project Activities Needing Follow-up','fa-bell','admin.projects.index'],
    ],
];
@endphp

@foreach($groups as $group=>$items)
<section class="admin-panel executive-section">
<div class="admin-panel-head"><div><h2>{{ $group }}</h2></div></div>
<div class="admin-stats-grid compact">
@foreach($items as $item)
<x-stat-card :label="$item[1]" :value="(int) ($stats[$item[0]] ?? 0)" :icon="$item[2]"
    :href="isset($item[3]) && \Illuminate\Support\Facades\Route::has($item[3]) ? route($item[3], $item[4] ?? []) : null" />
@endforeach
</div>
</section>
@endforeach

@include('admin.reports._donors')

<div class="admin-panel">
<div class="admin-panel-head"><div><h2>Quick Management Access</h2><p>Open the main administration areas from one place.</p></div></div>
<div class="executive-links">
@foreach([
['admin.projects.dashboard','Projects dashboard','fa-diagram-project'],
['admin.learning-reports.index','Learning reports','fa-graduation-cap'],
['admin.reports.mentorship-tracking','Mentorship tracking','fa-handshake'],
['admin.reports.jobs-tracking','Jobs tracking','fa-briefcase'],
['admin.programmes.index','Programmes','fa-diagram-project'],
['admin.elearning.courses.index','Courses','fa-graduation-cap'],
['admin.mentorship.mentors.index','Mentorship','fa-handshake'],
['admin.jobs.index','Jobs','fa-briefcase'],
['admin.hr.employees.index','Human Resources','fa-users-gear'],
['admin.procurement.requests.index','Procurement','fa-cart-shopping'],
['admin.assets.index','Assets','fa-laptop'],
['admin.settings.index','Settings','fa-gear'],
] as [$route,$label,$icon])
@if(Route::has($route))
<a href="{{ route($route) }}"><i class="fas {{ $icon }}"></i><span>{{ $label }}</span><i class="fas fa-chevron-right"></i></a>
@endif
@endforeach
</div>
</div>
@endsection
