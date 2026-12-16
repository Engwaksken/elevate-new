@extends('layouts.admin')
@section('title','Import from monday.com | Tasks')
@section('content')
@php
    $statusLabels = ['not_started' => 'Not started', 'in_progress' => 'In progress', 'completed' => 'Done'];
    $when = fn ($date, $time) => $date ? \Illuminate\Support\Carbon::parse($date)->format('d M Y').($time ? ', '.$time : '') : '-';
    $preview = 100;
    // What each task depends on, so the page can count what will be imported.
    $personIndex = array_flip(array_column($people, 'name'));
    $groupIndex = $groups->keys()->flip();
    $facts = $tasks->map(fn ($t) => [$personIndex[$t['person']], $groupIndex[\App\Services\Tasks\MondayTaskImporter::groupKey($t)], $t['status'] === 'completed' ? 1 : 0, $t['parent'] !== null ? 1 : 0])->values();
    $oldGroups = old('groups');
    $fresh = ! old('_token');
@endphp
<div class="admin-page-header">
    <div>
        <span class="admin-eyebrow"><a href="{{ route($prefix.'index') }}">{{ $isAdmin ? 'Tasks' : 'My Tasks' }}</a></span>
        <h1>Import from monday.com</h1>
        <p>{{ $fileName }} · {{ $tasks->count() }} {{ \Illuminate\Support\Str::plural('task', $tasks->count()) }} found. Nothing is added until you select “Import”.</p>
    </div>
</div>

@if($badDates)
<div class="alert alert-warning" role="status"><strong>Some dates could not be read and will be left empty:</strong> {{ implode('; ', $badDates) }}</div>
@endif
@if($ignored)
<div class="alert alert-info" role="status"><strong>Columns that are not imported:</strong> {{ implode(', ', $ignored) }}</div>
@endif

<form method="POST" action="{{ route($prefix.'import.store', $token) }}" data-monday-import>
    @csrf
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(340px,100%),1fr));gap:16px;align-items:start">
        <section class="admin-panel" style="margin:0" aria-labelledby="mi-people" data-no-collapse>
            <h2 id="mi-people" style="margin:0 0 4px;font-size:1.05rem">Who are these people here?</h2>
            <p class="form-hint" style="margin:0 0 12px">{{ $isAdmin ? 'Choose the staff member for each name in the file.' : 'You can import tasks for yourself and the people you supervise.' }}</p>
            @foreach($people as $i => $person)
                @php
                    $default = $person['user_id'] ?? ($person['name'] === '' ? ($isAdmin ? 'none' : auth()->id()) : ($isAdmin ? 'none' : 'skip'));
                    $choice = (string) old('people.'.$i, $default);
                @endphp
                <div class="form-group" style="margin-bottom:12px">
                    <label for="mi-p{{ $i }}">{{ $person['name'] !== '' ? $person['name'] : 'No person set' }} <span class="form-hint" style="display:inline">· {{ $person['count'] }} {{ \Illuminate\Support\Str::plural('task', $person['count']) }}</span></label>
                    <select id="mi-p{{ $i }}" name="people[{{ $i }}]" data-mi-person="{{ $i }}">
                        <option value="skip" @selected($choice === 'skip')>Do not import these tasks</option>
                        @if($isAdmin)<option value="none" @selected($choice === 'none')>Import, not assigned to anyone</option>@endif
                        @foreach($assignable as $user)<option value="{{ $user->id }}" @selected($choice === (string) $user->id)>{{ $user->id === auth()->id() ? 'Me ('.$user->name.')' : $user->name }}</option>@endforeach
                    </select>
                </div>
            @endforeach
        </section>

        <section class="admin-panel" style="margin:0" aria-labelledby="mi-what" data-no-collapse>
            <h2 id="mi-what" style="margin:0 0 12px;font-size:1.05rem">What to import</h2>
            @foreach($groups as $group => $count)
                <div style="margin-bottom:8px"><label class="modal-check"><input type="checkbox" name="groups[]" value="{{ $group }}" data-mi-group="{{ $loop->index }}" @checked($fresh || in_array($group, (array) $oldGroups, true))> <span>{{ $group }} <span class="form-hint" style="display:inline">· {{ $count }}</span></span></label></div>
            @endforeach
            <hr style="border:0;border-top:1px solid #eee;margin:12px 0">
            <div style="margin-bottom:8px"><label class="modal-check"><input type="checkbox" name="completed" value="1" data-mi-completed @checked($fresh || old('completed'))> <span>Include tasks that are already done</span></label></div>
            @if($tasks->whereNotNull('parent')->isNotEmpty())<div style="margin-bottom:8px"><label class="modal-check"><input type="checkbox" name="subitems" value="1" data-mi-subitems @checked($fresh || old('subitems'))> <span>Include subitems, as tasks of their own</span></label></div>@endif
            @if($isAdmin)
            <div class="form-group" style="margin-top:12px"><label for="mi-activity">Workplan activity (optional)</label><select id="mi-activity" name="activity_id"><option value="">Not under an activity</option>@foreach($activities as $activity)<option value="{{ $activity->id }}" @selected((string) old('activity_id') === (string) $activity->id)>{{ $activity->title }}</option>@endforeach</select></div>
            @endif
            <p class="form-hint">Tasks you have already imported are not added again.</p>
            <div style="display:flex;flex-wrap:wrap;gap:8px;margin-top:14px">
                <button class="btn btn-primary" data-mi-submit><i class="fas fa-file-import" aria-hidden="true"></i> <span data-mi-label>Import</span></button>
                <a class="btn btn-outline" href="{{ route($prefix.'index') }}">Cancel</a>
            </div>
        </section>
    </div>
</form>

<section class="admin-panel" style="margin-top:16px" aria-labelledby="mi-tasks">
    <h2 id="mi-tasks" style="margin:0 0 10px;font-size:1.05rem">Tasks in the file</h2>
    <div class="admin-table-wrap"><table class="admin-table">
        <thead><tr><th>Task</th><th>Group</th><th>Person</th><th>Start</th><th>Due</th><th>Priority</th><th>Status</th></tr></thead>
        <tbody>
        @foreach($tasks->take($preview) as $task)
            <tr>
                <td><strong>{{ $task['title'] }}</strong>@if($task['notes'])<small class="admin-cell-hint">{{ \Illuminate\Support\Str::limit($task['notes'], 90) }}</small>@endif</td>
                <td>{{ $task['group'] }}</td>
                <td>{{ $task['person'] ?: '-' }}</td>
                <td>{{ $when($task['start_date'], $task['start_time']) }}</td>
                <td>{{ $when($task['due_date'], $task['due_time']) }}</td>
                <td>{{ ucfirst($task['priority']) }}</td>
                <td><span class="status-chip {{ $task['status'] }}">{{ $statusLabels[$task['status']] }}</span>@if($task['raw_status'] !== '' && strcasecmp($task['raw_status'], $statusLabels[$task['status']]) !== 0)<small class="admin-cell-hint">{{ $task['raw_status'] }}</small>@endif</td>
            </tr>
        @endforeach
        </tbody>
    </table></div>
    @if($tasks->count() > $preview)<p class="form-hint">Showing the first {{ $preview }} of {{ $tasks->count() }} tasks.</p>@endif
</section>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const form = document.querySelector('[data-monday-import]');
    if (!form) return;
    const facts = @json($facts); // [person, group, done, subitem] for each task
    const completed = form.querySelector('[data-mi-completed]');
    const subitems = form.querySelector('[data-mi-subitems]');
    const count = function () {
        const person = {}, group = {};
        form.querySelectorAll('[data-mi-person]').forEach(function (s) { person[s.dataset.miPerson] = s.value !== 'skip'; });
        form.querySelectorAll('[data-mi-group]').forEach(function (b) { group[b.dataset.miGroup] = b.checked; });
        const n = facts.filter(function (f) {
            return person[f[0]] && group[f[1]] && (completed.checked || !f[2]) && (!f[3] || (subitems && subitems.checked));
        }).length;
        form.querySelector('[data-mi-label]').textContent = 'Import ' + n + (n === 1 ? ' task' : ' tasks');
        form.querySelector('[data-mi-submit]').disabled = n === 0;
    };
    form.addEventListener('change', count);
    count();
});
</script>
@endsection
