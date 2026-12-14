{{-- "My tasks today" on the staff dashboard (data from StaffTaskService::today). --}}
@php
    $sections = [
        'overdue' => ['Overdue', 'danger'],
        'due_today' => ['Due today', 'warning'],
        'assigned_today' => ['Starting today', 'default'],
        'undated' => ['No due date', 'default'],
    ];
    $openCount = collect($sections)->keys()->sum(fn ($key) => $todayTasks->get($key, collect())->count());
    $doneToday = $todayTasks->get('done_today', collect());
    $tasksUrl = \Illuminate\Support\Facades\Route::has('staff.tasks.index') ? route('staff.tasks.index') : null;
    $canAct = \Illuminate\Support\Facades\Route::has('staff.tasks.complete');
@endphp

<section class="admin-panel" id="my-tasks-today">
    <div class="admin-panel-head">
        <div>
            <h2><i class="fas fa-list-check" aria-hidden="true"></i> My tasks today</h2>
            <p>{{ now()->format('l d F Y') }} · {{ $openCount }} to do · {{ $doneToday->count() }} done today</p>
        </div>
        @if($tasksUrl)
            <a class="btn btn-outline btn-sm" href="{{ $tasksUrl }}"><i class="fas fa-plus" aria-hidden="true"></i> Add or manage tasks</a>
        @endif
    </div>

    @if($openCount === 0)
        <div class="ws-empty"><i class="fas fa-circle-check" aria-hidden="true"></i>
            {{ $doneToday->isNotEmpty() ? 'All of today\'s tasks are done. Well done!' : 'No tasks for today.' }}
        </div>
    @endif

    @foreach($sections as $key => [$label, $tone])
        @php($list = $todayTasks->get($key, collect()))
        @continue($list->isEmpty())
        <h3 class="tt-group tt-tone-{{ $tone }}">{{ $label }} <span>{{ $list->count() }}</span></h3>
        @foreach($list->take(8) as $task)
            <div class="tt-row">
                <div class="tt-main">
                    <strong>{{ $task->title }}</strong>
                    @php($details = array_filter([
                        $task->due_date ? 'Due '.($task->due_date->isToday() ? 'today' : $task->due_date->format('D d M')) : null,
                        $task->priority ? ucfirst($task->priority).' priority' : null,
                        $task->kpiTitle() ? 'KPI: '.\Illuminate\Support\Str::limit($task->kpiTitle(), 60) : null,
                        $task->activity ? \Illuminate\Support\Str::limit($task->activity->title, 50) : null,
                        $task->creator && (int) $task->created_by !== (int) auth()->id() ? 'From '.$task->creator->name : null,
                    ]))
                    @if($details)<small>{{ implode(' · ', $details) }}</small>@endif
                    @if($task->progress_percent > 0)
                        <span class="tt-progress" aria-label="{{ $task->progress_percent }}% complete"><span style="width:{{ min(100, (int) $task->progress_percent) }}%"></span></span>
                    @endif
                </div>
                @if($canAct)
                    <div class="tt-actions">
                        <form method="POST" action="{{ route('staff.tasks.complete', $task) }}">@csrf @method('PATCH')
                            <button class="btn btn-primary btn-sm" title="Mark as done"><i class="fas fa-check" aria-hidden="true"></i> Done</button>
                        </form>
                        <form method="POST" action="{{ route('staff.tasks.move', $task) }}">@csrf
                            <button class="btn btn-outline btn-sm" title="Move to the next working day"><i class="fas fa-forward" aria-hidden="true"></i> Tomorrow</button>
                        </form>
                    </div>
                @endif
            </div>
        @endforeach
        @if($list->count() > 8 && $tasksUrl)
            <a class="ws-more" href="{{ $tasksUrl }}">+ {{ $list->count() - 8 }} more</a>
        @endif
    @endforeach

    @if($doneToday->isNotEmpty())
        <details class="tt-done">
            <summary>Done today ({{ $doneToday->count() }})</summary>
            @foreach($doneToday as $task)
                <div class="tt-row tt-row--done"><i class="fas fa-circle-check" aria-hidden="true"></i> <s>{{ $task->title }}</s></div>
            @endforeach
        </details>
    @endif
</section>
