{{--
    "My tasks today" on the staff dashboard (data from StaffTaskService::today).
    The top 3 tasks are always shown; the full list is collapsed until the person opens it,
    and the browser remembers whether they left it open.
--}}
@php
    $sections = [
        'overdue' => ['Overdue', 'danger'],
        'due_today' => ['Due today', 'warning'],
        'assigned_today' => ['Starting today', 'default'],
        'undated' => ['No due date', 'default'],
    ];
    $openCount = collect($sections)->keys()->sum(fn ($key) => $todayTasks->get($key, collect())->count());
    $overdueCount = $todayTasks->get('overdue', collect())->count();
    $dueTodayCount = $todayTasks->get('due_today', collect())->count();
    $doneToday = $todayTasks->get('done_today', collect());
    $topTasks = app(\App\Services\StaffTaskService::class)->topToday($todayTasks, 3);
    $moreCount = max(0, $openCount - $topTasks->count());
    $tasksUrl = \Illuminate\Support\Facades\Route::has('staff.tasks.index') ? route('staff.tasks.index') : null;
    $canAct = \Illuminate\Support\Facades\Route::has('staff.tasks.complete');
@endphp

<section class="admin-panel tt-panel" id="my-tasks-today" data-tt-panel>
    <div class="admin-panel-head">
        <div>
            <h2><i class="fas fa-list-check" aria-hidden="true"></i> My tasks today</h2>
            <p class="tt-counts">
                <span>{{ now()->format('l d F Y') }}</span>
                @if($overdueCount)<span class="tt-chip tt-chip--danger">{{ $overdueCount }} overdue</span>@endif
                @if($dueTodayCount)<span class="tt-chip tt-chip--warning">{{ $dueTodayCount }} due today</span>@endif
                <span class="tt-chip">{{ $openCount }} to do</span>
                <span class="tt-chip tt-chip--success">{{ $doneToday->count() }} done today</span>
            </p>
        </div>
        <div class="tt-head-actions">
            @if($openCount > 0 || $doneToday->isNotEmpty())
                <button type="button" class="btn btn-outline btn-sm" aria-expanded="false" aria-controls="my-tasks-all" data-tt-toggle>
                    <i class="fas fa-chevron-down" aria-hidden="true"></i>
                    <span data-tt-toggle-label>Show all tasks</span>
                </button>
            @endif
            @if($tasksUrl)
                <a class="btn btn-outline btn-sm" href="{{ $tasksUrl }}"><i class="fas fa-plus" aria-hidden="true"></i> Add or manage</a>
            @endif
        </div>
    </div>

    @if($openCount === 0)
        <div class="ws-empty"><i class="fas fa-circle-check" aria-hidden="true"></i>
            {{ $doneToday->isNotEmpty() ? 'All of today\'s tasks are done. Well done!' : 'No tasks for today.' }}
        </div>
    @else
        <h3 class="tt-group tt-top">Top {{ $topTasks->count() }} for today</h3>
        @foreach($topTasks as $task)
            @include('admin.dashboard._task-row', ['task' => $task, 'rank' => $loop->iteration])
        @endforeach
        @if($moreCount > 0)
            <p class="tt-more">+ {{ $moreCount }} more {{ \Illuminate\Support\Str::plural('task', $moreCount) }} today. <button type="button" class="tt-link" data-tt-toggle-link>Show all</button></p>
        @endif
    @endif

    <div id="my-tasks-all" class="tt-all" data-tt-body hidden>
        @foreach($sections as $key => [$label, $tone])
            @php $list = $todayTasks->get($key, collect()); @endphp
            @continue($list->isEmpty())
            <h3 class="tt-group tt-tone-{{ $tone }}">{{ $label }} <span>{{ $list->count() }}</span></h3>
            @foreach($list->take(15) as $task)
                @include('admin.dashboard._task-row', ['task' => $task])
            @endforeach
            @if($list->count() > 15 && $tasksUrl)
                <a class="ws-more" href="{{ $tasksUrl }}">+ {{ $list->count() - 15 }} more</a>
            @endif
        @endforeach

        @if($doneToday->isNotEmpty())
            <h3 class="tt-group tt-tone-success">Done today <span>{{ $doneToday->count() }}</span></h3>
            @foreach($doneToday as $task)
                <div class="tt-row tt-row--done"><i class="fas fa-circle-check" aria-hidden="true"></i> <s>{{ $task->title }}</s></div>
            @endforeach
        @endif
    </div>
</section>

<script>
(function () {
    var panel = document.querySelector('[data-tt-panel]');
    if (!panel) return;
    var body = panel.querySelector('[data-tt-body]');
    var toggle = panel.querySelector('[data-tt-toggle]');
    var label = panel.querySelector('[data-tt-toggle-label]');
    var KEY = 'eh-dashboard-tasks-open';
    function set(open, remember) {
        body.hidden = !open;
        if (toggle) {
            toggle.setAttribute('aria-expanded', String(open));
            toggle.classList.toggle('is-open', open);
        }
        if (label) label.textContent = open ? 'Hide full list' : 'Show all tasks';
        if (remember) { try { localStorage.setItem(KEY, open ? '1' : '0'); } catch (e) {} }
    }
    var saved = null;
    try { saved = localStorage.getItem(KEY); } catch (e) {}
    set(saved === '1', false);
    if (toggle) toggle.addEventListener('click', function () { set(body.hidden, true); });
    var link = panel.querySelector('[data-tt-toggle-link]');
    if (link) link.addEventListener('click', function () { set(true, true); body.scrollIntoView({behavior: 'smooth', block: 'start'}); });
})();
</script>
