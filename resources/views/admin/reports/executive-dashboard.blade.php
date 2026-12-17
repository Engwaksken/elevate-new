@extends('layouts.admin')
@section('title','Executive Dashboard | ElevateHer360 Administration')
@section('content')
@include('admin.dashboard._tabs')
<div class="admin-page-header">
<div>
<span class="admin-eyebrow">Executive Reporting</span>
<h1>Executive Dashboard</h1>
<p>Organisation-wide operational snapshot across programmes, learning, mentorship, jobs, MEAL, HR, assets and procurement.</p>
</div>
<div class="admin-page-actions"><a class="btn btn-primary" href="#donors"><i class="fas fa-hand-holding-dollar" aria-hidden="true"></i> Donor reporting</a></div>
</div>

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
