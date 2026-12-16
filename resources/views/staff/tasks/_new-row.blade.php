{{-- One row of the "New tasks" form. Expects $i, $row, $kpiGroups. --}}
<div class="tm-row">
    <div class="tm-row-head">
        <span data-row-number>Task {{ is_numeric($i) ? $i + 1 : '' }}</span>
        <button type="button" class="tm-remove" data-remove-task-row aria-label="Remove this task"><i class="fas fa-trash" aria-hidden="true"></i> Remove</button>
    </div>
    <div class="modal-grid">
        <div class="form-group tm-title">
            <label for="task-new-{{ $i }}-title">Task *</label>
            <input id="task-new-{{ $i }}-title" name="tasks[{{ $i }}][title]" value="{{ $row['title'] ?? '' }}" maxlength="190" placeholder="e.g. Follow up with 10 graduates on placement">
        </div>
        <div class="form-group tm-kpi">
            <label for="task-new-{{ $i }}-kpi">Linked KPI</label>
            <select id="task-new-{{ $i }}-kpi" name="tasks[{{ $i }}][kpi]" data-task-kpi>
                <option value="">Not linked to a KPI</option>
                @foreach($kpiGroups as $groupKpis)
                    <optgroup label="{{ $groupKpis->first()['kra'] }}{{ $groupKpis->first()['source'] ? ' · '.$groupKpis->first()['source'] : '' }}" data-owner="{{ $groupKpis->first()['owner_id'] }}">
                        @foreach($groupKpis as $kpi)
                            <option value="{{ $kpi['key'] }}" data-owner="{{ $kpi['owner_id'] }}" @selected(($row['kpi'] ?? null) === $kpi['key'])>{{ $kpi['title'] }}</option>
                        @endforeach
                    </optgroup>
                @endforeach
            </select>
        </div>
        <div class="form-group">
            <label for="task-new-{{ $i }}-priority">Priority</label>
            <select id="task-new-{{ $i }}-priority" name="tasks[{{ $i }}][priority]">
                @foreach(\App\Models\Task::PRIORITIES as $priority)
                    <option value="{{ $priority }}" @selected(($row['priority'] ?? 'medium') === $priority)>{{ ucfirst($priority) }}</option>
                @endforeach
            </select>
        </div>
        <div class="form-group tm-when">
            <label for="task-new-{{ $i }}-start">Start date and time</label>
            <div class="dt-pair"><input id="task-new-{{ $i }}-start" type="date" name="tasks[{{ $i }}][start_date]" value="{{ $row['start_date'] ?? '' }}"><input type="time" name="tasks[{{ $i }}][start_time]" value="{{ $row['start_time'] ?? '' }}" aria-label="Start time (optional)"></div>
        </div>
        <div class="form-group tm-when">
            <label for="task-new-{{ $i }}-due">Due date and time</label>
            <div class="dt-pair"><input id="task-new-{{ $i }}-due" type="date" name="tasks[{{ $i }}][due_date]" value="{{ $row['due_date'] ?? '' }}"><input type="time" name="tasks[{{ $i }}][due_time]" value="{{ $row['due_time'] ?? '' }}" aria-label="Due time (optional)"></div>
        </div>
        <details @if(! empty($row['description'])) open @endif>
            <summary>Add details</summary>
            <textarea name="tasks[{{ $i }}][description]" rows="2" maxlength="5000" aria-label="Task details">{{ $row['description'] ?? '' }}</textarea>
        </details>
    </div>
</div>
