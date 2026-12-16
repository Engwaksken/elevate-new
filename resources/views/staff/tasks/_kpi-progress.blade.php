{{-- KPI progress tab. Each KPI opens to show its tasks. Expects $kpiSummary, $kpiTasks, $kpiWho, $team, $hasTeam, $weekStart, $shown. --}}
@php
    $weekUrl = fn ($date) => route('staff.tasks.index', array_filter(['view' => 'kpis', 'member' => $kpiWho === 'me' ? null : $kpiWho, 'week' => $date?->toDateString()]));
@endphp
<section class="admin-panel" data-no-collapse>
    <div class="st-section-head">
        <h2><i class="fas fa-bullseye" aria-hidden="true"></i> KPI progress</h2>
        <div class="st-week-nav">
            <a class="btn btn-outline btn-sm" href="{{ $weekUrl($weekStart->copy()->subWeek()) }}" aria-label="Previous week"><i class="fas fa-chevron-left" aria-hidden="true"></i></a>
            <span class="st-week-label">Week of {{ $weekStart->format('d M') }}</span>
            <a class="btn btn-outline btn-sm" href="{{ $weekUrl($weekStart->copy()->addWeek()) }}" aria-label="Next week"><i class="fas fa-chevron-right" aria-hidden="true"></i></a>
        </div>
    </div>
    @if($hasTeam)
    <form method="GET" class="admin-toolbar st-filters" data-auto-filter>
        <input type="hidden" name="view" value="kpis">
        <input type="hidden" name="week" value="{{ $weekStart->toDateString() }}">
        <select name="member" aria-label="Whose KPIs">
            <option value="">My KPIs</option>
            <option value="team" @selected($kpiWho === 'team')>Everyone in my team</option>
            @foreach($team as $member)<option value="{{ $member->id }}" @selected($kpiWho === (string) $member->id)>{{ $member->name }}</option>@endforeach
        </select>
    </form>
    @endif
    <p class="st-muted">Open a KPI to see its tasks. Done tasks count as 100%, open tasks at their own progress.</p>
    @forelse($kpiSummary->groupBy('kra') as $kra => $kraKpis)
        <div class="st-kra">
            <h3>{{ $kra }}</h3>
            @foreach($kraKpis as $kpi)
                @php $linked = $kpiTasks->get($kpi['key'], collect()); @endphp
                <details class="st-kpi-row" data-section="kpi-{{ $kpi['key'] }}">
                    <summary>
                        <span class="st-kpi-title"><span>{{ $kpi['title'] }}</span> <b class="st-kpi-pct">{{ $kpi['progress'] }}%</b><i class="fas fa-chevron-down st-chevron" aria-hidden="true"></i></span>
                        <span class="st-kpi-bar" role="img" aria-label="Overall progress {{ $kpi['progress'] }}%"><span style="width:{{ $kpi['progress'] }}%"></span></span>
                        <span class="st-kpi-count">
                            @if($kpiWho === 'team'){{ $team->firstWhere('id', $kpi['owner_id'])?->name }} · @endif
                            {{ $kpi['completed'] }}/{{ $kpi['total'] }} tasks done
                            · week of {{ $weekStart->format('d M') }}: {{ $kpi['week_completed'] }}/{{ $kpi['week_total'] }}
                            @if($kpi['overdue']) · <span class="st-kpi-late">{{ $kpi['overdue'] }} overdue</span>@endif
                        </span>
                    </summary>
                    @if($linked->isEmpty())
                        <p class="st-empty-day">No tasks linked to this KPI yet.</p>
                    @else
                        <div class="st-task-grid">
                        @foreach($linked->take(\App\Services\StaffTaskService::KPI_TASKS_SHOWN) as $task)
                            @include('staff.tasks._row', ['task' => $task, 'showAssignee' => $kpiWho === 'team'])
                            @php $shown->push($task); @endphp
                        @endforeach
                        </div>
                        @if($linked->count() > \App\Services\StaffTaskService::KPI_TASKS_SHOWN)
                            <p class="st-empty-day">Showing {{ \App\Services\StaffTaskService::KPI_TASKS_SHOWN }} of {{ $linked->count() }} tasks, open ones first.@if($kpiWho === 'me') <a href="{{ route('staff.tasks.index', ['view' => 'past', 'kpi' => $kpi['key']]) }}">See all past tasks</a>@endif</p>
                        @endif
                    @endif
                </details>
            @endforeach
        </div>
    @empty
        <div class="admin-empty"><i class="fas fa-bullseye" aria-hidden="true"></i><strong>No KPIs yet</strong><span>@if($kpiWho !== 'me')KPIs appear once your team set them under My KPIs.@else Set your contract KPIs under <a href="{{ route('staff.kpis.index') }}">My KPIs</a>.@endif</span></div>
    @endforelse
</section>
