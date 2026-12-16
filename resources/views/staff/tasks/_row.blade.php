{{-- One task card: title and due date, with the rest behind expand. Expects $task and optional $showAssignee. --}}
@php
    $overdue = $task->isOverdue();
    $done = $task->status === 'completed';
@endphp
<article class="st-task {{ $done ? 'is-done' : '' }} {{ $overdue ? 'is-overdue' : '' }}">
    @if($task->isOpen())
        <button type="button" class="st-check" data-modal-open="task-complete-{{ $task->id }}" aria-label="Mark “{{ $task->title }}” done"><i class="fas fa-check" aria-hidden="true"></i></button>
    @else
        <span class="st-check is-checked" aria-hidden="true"><i class="fas fa-check"></i></span>
    @endif
    <details class="st-task-body">
        <summary>
            <span class="st-task-name">{{ $task->title }}</span>
            <span class="st-task-meta">
                <span class="st-priority st-priority-{{ $task->priority }}">{{ ucfirst($task->priority ?: 'medium') }}</span>
                @if(! empty($showAssignee))<span><i class="fas fa-user" aria-hidden="true"></i> {{ $task->assignee?->name }}</span>@endif
                @if($task->due_date)
                    <span class="st-due {{ $overdue ? 'st-overdue' : '' }}"><i class="fas fa-calendar-day" aria-hidden="true"></i> {{ $overdue ? 'Overdue · ' : '' }}{{ $task->due_date->isToday() ? 'Today'.($task->timeOf('due') ? ', '.$task->timeOf('due') : '') : $task->whenLabel('due') }}</span>
                @endif
                <i class="fas fa-chevron-down st-chevron" aria-hidden="true"></i>
            </span>
        </summary>
        <div class="st-task-more">
            @if($task->description)<p class="st-description">{{ $task->description }}</p>@endif
            <div class="st-task-meta">
                @if($task->start_date)<span><i class="fas fa-clock" aria-hidden="true"></i> Starts {{ $task->whenLabel('start') }}</span>@endif
                @if($task->due_date)<span><i class="fas fa-calendar-day" aria-hidden="true"></i> Due {{ $task->whenLabel('due') }}</span>@endif
                @if($done && $task->completed_at)<span><i class="fas fa-circle-check" aria-hidden="true"></i> Done {{ $task->completed_at->format('d M H:i') }}</span>@endif
                @if($task->isOpen())<span><i class="fas fa-bars-progress" aria-hidden="true"></i> {{ round((float) $task->progress_percent) }}% complete</span>@endif
                @if($task->kpiTitle())
                    <span class="st-kpi" title="{{ $task->staffKpi?->kra ?? $task->kpi?->kra?->title }}"><i class="fas fa-bullseye" aria-hidden="true"></i> {{ $task->kpiTitle() }}</span>
                @endif
                @if($task->activity)
                    <span><i class="fas fa-diagram-project" aria-hidden="true"></i> {{ $task->activity->title }}</span>
                @endif
                @if($task->creator && (int) $task->created_by !== (int) $task->assigned_to)<span><i class="fas fa-user-tie" aria-hidden="true"></i> From {{ $task->creator->name }}</span>@endif
            </div>
            @if($done && $task->outcome)<p class="st-outcome">{{ $task->outcome }}</p>@endif
        </div>
    </details>
    <div class="st-task-actions">
        @if($task->isOpen() && $task->due_date && $task->due_date->lte(today()))
            <form method="POST" action="{{ route('staff.tasks.move', $task) }}">
                @csrf
                <button type="submit" class="st-icon-btn" title="Move to the next working day" aria-label="Move “{{ $task->title }}” to the next working day"><i class="fas fa-arrow-right" aria-hidden="true"></i></button>
            </form>
        @endif
        <button type="button" class="st-icon-btn" data-modal-open="task-edit-{{ $task->id }}" title="Edit" aria-label="Edit “{{ $task->title }}”"><i class="fas fa-pen" aria-hidden="true"></i></button>
    </div>
</article>
