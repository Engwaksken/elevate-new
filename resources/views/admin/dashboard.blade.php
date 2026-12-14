@extends('layouts.admin')

@section('title', 'Dashboard | ElevateHer360 Administration')

@section('content')
@php
    $displayName = $user->name
        ?? trim(($user->first_name ?? '') . ' ' . ($user->last_name ?? ''))
        ?: 'Staff Member';

    $isInstructor = method_exists($user, 'hasAnyRole')
        && ! $user->isSuperAdmin()
        && $user->hasAnyRole(['instructor', 'trainer']);

    $groups = [
        'People & Learning' => [
            ['participants', 'Participants', 'fa-users'],
            ['staff', 'Staff', 'fa-user-tie'],
            ['published_courses', 'Published Courses', 'fa-graduation-cap'],
            ['active_enrolments', 'Active Enrolments', 'fa-user-check'],
            ['completed_learners', 'Completed Learners', 'fa-circle-check'],
            ['certificates', 'Certificates', 'fa-award'],
        ],
        'Programmes & Outcomes' => [
            ['active_programmes', 'Active Programmes', 'fa-diagram-project'],
            ['projects', 'Projects', 'fa-folder-tree'],
            ['cohorts', 'Cohorts', 'fa-people-group'],
            ['active_mentorships', 'Active Mentorships', 'fa-handshake'],
            ['job_applications', 'Job Applications', 'fa-briefcase'],
            ['verified_outcomes', 'Verified Outcomes', 'fa-bullseye'],
            ['approved_workplans', 'Approved Workplans', 'fa-list-check'],
            ['pending_indicator_results', 'Pending Indicator Results', 'fa-clock'],
        ],
        'Operations' => [
            ['active_employees', 'Active Employees', 'fa-id-badge'],
            ['pending_leave', 'Pending Leave', 'fa-calendar-minus'],
            ['active_assets', 'Active Assets', 'fa-laptop'],
            ['open_purchase_requests', 'Open Purchase Requests', 'fa-cart-shopping'],
            ['branches', 'Branches', 'fa-building'],
            ['events', 'Events', 'fa-calendar-days'],
        ],
    ];
@endphp

@php
    $workspaces = $workspaces ?? [];
    $myWork = $myWork ?? [];
    $hasWorkspaces = count($workspaces) > 0;
    $firstWorkspace = $hasWorkspaces ? reset($workspaces) : null;
    // Administrators get the organisation approvals workspace and keep the overview below it.
    $isAdminView = isset($workspaces['admin']);
@endphp

<style>
.ws-mywork{display:flex;flex-wrap:wrap;gap:10px;margin:0 0 18px}
.ws-mywork a{display:inline-flex;align-items:center;gap:8px;padding:8px 14px;border:1px solid #e4e7ec;border-radius:999px;background:#fff;color:#344054;text-decoration:none;font-size:.85rem}
.ws-mywork a strong{font-size:.95rem;color:#101828}
.ws-mywork a.ws-tone-danger{border-color:#fecdca;background:#fef3f2;color:#b42318}
.ws-mywork a.ws-tone-warning{border-color:#fedf89;background:#fffaeb;color:#b54708}
.ws-head{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin:0 0 14px}
.ws-head p{margin:0;color:var(--admin-muted,#667085)}
.ws-label{display:flex;align-items:center;gap:8px;margin:4px 0 10px;font-size:.78rem;font-weight:700;letter-spacing:.06em;text-transform:uppercase;color:#475467}
.ws-priorities{margin-bottom:18px}
.ws-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(300px,1fr));gap:16px;margin-top:16px;align-items:start}
.ws-card{border:1px solid #eaecf0;border-radius:12px;padding:14px 16px;background:#fff}
.ws-card h3{margin:0 0 10px;font-size:.95rem;display:flex;gap:8px;align-items:center}
.ws-row{display:flex;align-items:center;gap:10px;padding:9px 0;border-bottom:1px solid #f2f4f7;color:#344054;text-decoration:none}
.ws-row:last-child{border-bottom:0}
.ws-row>span{flex:1;min-width:0}
.ws-row>strong{min-width:34px;text-align:center;padding:2px 10px;border-radius:999px;background:#f2f4f7;color:#101828}
.ws-row.ws-tone-warning>strong{background:#fffaeb;color:#b54708}
.ws-row.ws-tone-danger>strong{background:#fef3f2;color:#b42318}
.ws-row--plain span small{display:block;color:#667085;font-size:.78rem}
.ws-row--plain em{font-style:normal;color:#475467;font-size:.8rem;white-space:nowrap}
a.ws-row:hover{background:#fafafa}
.ws-empty{color:#667085;font-size:.88rem;padding:6px 0}
.ws-empty .fa-circle-check{color:#067647}
.ws-more{display:inline-block;margin-top:8px;font-size:.82rem}
.tt-group{display:flex;align-items:center;gap:8px;margin:14px 0 4px;font-size:.8rem;text-transform:uppercase;letter-spacing:.04em;color:#475467}
.tt-group span{padding:1px 8px;border-radius:999px;background:#f2f4f7;color:#101828;font-size:.75rem}
.tt-tone-danger{color:#b42318}.tt-tone-danger span{background:#fef3f2;color:#b42318}
.tt-tone-warning{color:#b54708}.tt-tone-warning span{background:#fffaeb;color:#b54708}
.tt-row{display:flex;align-items:center;gap:12px;padding:10px 0;border-bottom:1px solid #f2f4f7}
.tt-main{flex:1;min-width:0}
.tt-main strong{display:block;color:#101828}
.tt-main small{display:block;color:#667085;font-size:.78rem;margin-top:2px}
.tt-progress{display:block;height:4px;max-width:220px;margin-top:6px;border-radius:4px;background:#f2f4f7;overflow:hidden}
.tt-progress span{display:block;height:100%;background:#800000}
.tt-actions{display:flex;gap:6px;flex-shrink:0}
.tt-actions form{margin:0}
.tt-counts{display:flex;flex-wrap:wrap;align-items:center;gap:6px}
.tt-chip{display:inline-flex;padding:1px 9px;border-radius:999px;background:#f2f4f7;color:#344054;font-size:.75rem;font-weight:600}
.tt-chip--danger{background:#fef3f2;color:#b42318}.tt-chip--warning{background:#fffaeb;color:#b54708}.tt-chip--success{background:#ecfdf3;color:#067647}
.tt-head-actions{display:flex;flex-wrap:wrap;gap:6px}
.tt-head-actions [data-tt-toggle] .fa-chevron-down{transition:transform .15s ease}
.tt-head-actions [data-tt-toggle].is-open .fa-chevron-down{transform:rotate(180deg)}
.tt-top{color:#800000}
.tt-rank{flex:0 0 28px;height:28px;border-radius:50%;display:grid;place-items:center;background:#fdf1f1;color:#800000;font-weight:800;font-size:.85rem}
.tt-row--late .tt-main small{color:#b42318}
.tt-more{margin:10px 0 0;color:#667085;font-size:.85rem}
.tt-link{border:0;background:none;padding:0;color:#800000;font-weight:600;cursor:pointer;text-decoration:underline}
.tt-all{margin-top:8px;padding-top:4px;border-top:1px dashed #eaecf0}
.tt-tone-success{color:#067647}.tt-tone-success span{background:#ecfdf3;color:#067647}
.tt-row--done{color:#667085;gap:8px}
.tt-row--done .fa-circle-check{color:#067647}
@media(max-width:640px){.tt-row{flex-direction:column;align-items:stretch}.tt-actions{justify-content:flex-end}}
.ws-card .executive-links{display:grid;grid-template-columns:repeat(auto-fill,minmax(150px,1fr));gap:8px}
.ws-card .executive-links a{width:auto;min-width:0;margin:0}
.ws-card .executive-links a span{white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
</style>

<div class="admin-page-header">
    <div>
        <span class="admin-eyebrow">
            @if($isAdminView)
                Administration Overview
            @elseif($hasWorkspaces)
                {{ collect($workspaces)->pluck('title')->join(' · ') }} Workspace
            @else
                {{ $isInstructor ? 'Instructor Workspace' : 'Administration Overview' }}
            @endif
        </span>

        <h1>Dashboard</h1>

        <p>
            Welcome, {{ $displayName }}.
            @if($hasWorkspaces)
                {{ $firstWorkspace['intro'] ?? '' }}
            @elseif($isInstructor)
                Access your assigned courses, learning delivery tools and relevant platform updates.
            @else
                View ElevateHer360 operations, programme delivery and organisation-wide performance from one dashboard.
            @endif
        </p>
    </div>
</div>

@if(! empty($myWork))
    <nav class="ws-mywork" aria-label="My work">
        @foreach($myWork as $item)
            <a class="ws-tone-{{ $item['tone'] }}" @if($item['url']) href="{{ $item['url'] }}" @endif>
                <i class="fas {{ $item['icon'] }}" aria-hidden="true"></i> {{ $item['label'] }} <strong>{{ number_format($item['value']) }}</strong>
            </a>
        @endforeach
    </nav>
@endif

@if(isset($todayTasks))
    @include('admin.dashboard._today-tasks')
@endif

@if($hasWorkspaces)
    <section class="admin-panel executive-section">
        @if(count($workspaces) === 1)
            <h2 style="margin-top:0"><i class="fas {{ $firstWorkspace['icon'] }}" aria-hidden="true"></i> {{ $firstWorkspace['title'] }}</h2>
            @include('admin.dashboard._workspace', ['workspace' => $firstWorkspace, 'hideIntro' => true])
        @else
            <x-form-tabs id="workspaces" label="Your workspaces" :tabs="collect($workspaces)->map(fn ($w) => ['label' => $w['title'], 'icon' => $w['icon']])->all()">
                @foreach($workspaces as $key => $workspace)
                    <x-form-tab :name="$key">
                        @include('admin.dashboard._workspace', ['workspace' => $workspace])
                    </x-form-tab>
                @endforeach
            </x-form-tabs>
        @endif
    </section>
@endif

@if(\Illuminate\Support\Facades\Route::has('it-support.tickets.index') && auth()->user()?->can('assign', new \App\Models\ItSupportTicket()))
    @include('support.tickets._dashboard')
@endif

@if($isInstructor && ! isset($workspaces['teaching']))
    <section class="admin-panel">
        <div class="admin-panel-head">
            <div>
                <h2>Instructor Workspace</h2>
                <p>Your course management functions are available through My Courses.</p>
            </div>
        </div>

        <div class="executive-links">
            @if(\Illuminate\Support\Facades\Route::has('admin.my-courses'))
                <a href="{{ route('admin.my-courses') }}">
                    <i class="fas fa-chalkboard-user"></i>
                    <span>My Courses</span>
                    <i class="fas fa-chevron-right"></i>
                </a>
            @endif

            @if(\Illuminate\Support\Facades\Route::has('calendar.index'))
                <a href="{{ route('calendar.index') }}">
                    <i class="fas fa-calendar-days"></i>
                    <span>Calendar</span>
                    <i class="fas fa-chevron-right"></i>
                </a>
            @endif

            @if(\Illuminate\Support\Facades\Route::has('admin.profile.edit'))
                <a href="{{ route('admin.profile.edit') }}">
                    <i class="fas fa-user"></i>
                    <span>Profile</span>
                    <i class="fas fa-chevron-right"></i>
                </a>
            @endif
        </div>
    </section>
@endif

@php
    $showStats = (! $hasWorkspaces || $isAdminView) && (($abilities['view_reports'] ?? false) || ! $isInstructor);
    $visibleQuickLinks = collect($quickLinks ?? [])
        ->filter(fn ($link) => \Illuminate\Support\Facades\Route::has($link['route']));

    // One tabbed panel instead of four stacked ones keeps the dashboard short.
    $groupTabs = ['people' => 'People & Learning', 'programmes' => 'Programmes & Outcomes', 'operations' => 'Operations'];
    $groupIcons = ['people' => 'fa-users', 'programmes' => 'fa-diagram-project', 'operations' => 'fa-building'];

    $dashboardTabs = [];
    if ($showStats) {
        foreach ($groupTabs as $tabKey => $group) {
            $dashboardTabs[$tabKey] = ['label' => $group, 'icon' => $groupIcons[$tabKey]];
        }
    }
    if ($visibleQuickLinks->isNotEmpty() && (! $hasWorkspaces || $isAdminView)) {
        $dashboardTabs['quick'] = ['label' => 'Quick Access', 'icon' => 'fa-bolt'];
    }
@endphp

@if($dashboardTabs)
    <section class="admin-panel executive-section">
        <x-form-tabs id="dashboard" label="Dashboard sections" :tabs="$dashboardTabs">
            @if($showStats)
                @foreach($groupTabs as $tabKey => $group)
                    <x-form-tab :name="$tabKey">
                        <div class="admin-stats-grid compact">
                            @foreach($groups[$group] as [$key, $label, $icon])
                                <div class="admin-stat">
                                    <span class="admin-stat-icon">
                                        <i class="fas {{ $icon }}"></i>
                                    </span>

                                    <div>
                                        <small>{{ $label }}</small>
                                        <strong>{{ number_format((float) ($stats[$key] ?? 0)) }}</strong>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </x-form-tab>
                @endforeach
            @endif

            @if($visibleQuickLinks->isNotEmpty())
                <x-form-tab name="quick">
                    <p style="margin:0 0 12px;color:var(--admin-muted)">Open the administration areas available to your account.</p>
                    <div class="executive-links">
                        @foreach($visibleQuickLinks as $link)
                            <a href="{{ route($link['route']) }}">
                                <i class="fas {{ $link['icon'] }}"></i>
                                <span>{{ $link['label'] }}</span>
                                <i class="fas fa-chevron-right"></i>
                            </a>
                        @endforeach
                    </div>
                </x-form-tab>
            @endif
        </x-form-tabs>
    </section>
@endif

@if(
    \Illuminate\Support\Facades\Route::has('admin.notifications.index')
    && ($stats['notifications'] ?? 0) > 0
)
    <section class="admin-panel">
        <div class="admin-panel-head">
            <div>
                <h2>Notifications</h2>
                <p>{{ number_format((int) $stats['notifications']) }} notification records are currently available.</p>
            </div>

            <a class="btn" href="{{ route('admin.notifications.index') }}">
                View Notifications
            </a>
        </div>
    </section>
@endif
@endsection
