{{-- One open task with Done / Tomorrow actions. Expects $task, $canAct; optional $rank. --}}
@php
    $details = array_filter([
        $task->due_date ? ($task->isOverdue() ? 'Overdue since '.$task->whenLabel('due') : 'Due '.($task->due_date->isToday() ? 'today'.($task->timeOf('due') ? ', '.$task->timeOf('due') : '') : $task->whenLabel('due'))) : null,
        $task->priority ? ucfirst($task->priority).' priority' : null,
        $task->kpiTitle() ? 'KPI: '.\Illuminate\Support\Str::limit($task->kpiTitle(), 60) : null,
        $task->activity ? \Illuminate\Support\Str::limit($task->activity->title, 50) : null,
        $task->creator && (int) $task->created_by !== (int) auth()->id() ? 'From '.$task->creator->name : null,
    ]);
@endphp
<div class="tt-row {{ $task->isOverdue() ? 'tt-row--late' : '' }}">
    @isset($rank)<span class="tt-rank" aria-hidden="true">{{ $rank }}</span>@endisset
    <div class="tt-main">
        <strong>{{ $task->title }}</strong>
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
