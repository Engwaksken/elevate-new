{{-- Add or edit a cleaning task. $task is null when adding. --}}
@php $days = $task ? $task->dayList() : [1, 2, 3, 4, 5]; @endphp
<form method="POST" action="{{ $task ? route('admin.office-care.tasks.update', $task) : route('admin.office-care.tasks.store') }}">@csrf @if($task) @method('PUT') @endif
<div class="modal-grid">
    <div class="form-group"><label for="ct-area-{{ $task?->id ?? 'new' }}">Area or room *</label><input id="ct-area-{{ $task?->id ?? 'new' }}" name="area" value="{{ $task?->area }}" maxlength="255" required placeholder="e.g. Reception"></div>
    <div class="form-group"><label for="ct-task-{{ $task?->id ?? 'new' }}">Task *</label><input id="ct-task-{{ $task?->id ?? 'new' }}" name="task" value="{{ $task?->task }}" maxlength="255" required placeholder="e.g. Mop the floor"></div>
    <div class="form-group full"><span style="display:block;font-weight:600;margin-bottom:6px">Days *</span><div role="group" aria-label="Days" style="display:flex;flex-wrap:wrap;gap:6px">
        @foreach(\App\Models\StaffMeeting::DAYS as $num => $day)<label style="display:inline-flex;align-items:center;gap:5px;border:1px solid #d0d5dd;border-radius:999px;padding:4px 12px;font-weight:500;cursor:pointer"><input type="checkbox" name="days[]" value="{{ $num }}" @checked(in_array($num, $days, true))> {{ $day }}</label>@endforeach
    </div></div>
    <div class="form-group"><label for="ct-who-{{ $task?->id ?? 'new' }}">Office assistant</label><select id="ct-who-{{ $task?->id ?? 'new' }}" name="assigned_user_id"><option value="">Anyone on duty</option>@foreach($assistants->concat(collect([$task?->assignee])->filter())->unique('id') as $a)<option value="{{ $a->id }}" @selected((int) $task?->assigned_user_id === (int) $a->id)>{{ $a->name }}</option>@endforeach</select></div>
    <div class="form-group"><label for="ct-how-{{ $task?->id ?? 'new' }}">How to do it</label><input id="ct-how-{{ $task?->id ?? 'new' }}" name="instructions" value="{{ $task?->instructions }}" maxlength="2000" placeholder="Optional"></div>
</div>
<div style="display:flex;justify-content:flex-end"><button class="btn btn-primary btn-sm">{{ $task ? 'Save' : 'Add to schedule' }}</button></div>
</form>
