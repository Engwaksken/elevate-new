{{-- New tasks: one or more rows, each with its own KPI, priority and dates. Expects $assignable, $kpis. --}}
@php
    $oldRows = old('tasks');
    $rows = is_array($oldRows) && count($oldRows) ? array_values($oldRows) : [['priority' => 'medium', 'due_date' => today()->toDateString()]];
    $currentAssignee = (int) old('assigned_to', auth()->id());
    $kpiGroups = $kpis->groupBy(fn ($kpi) => $kpi['owner_id'].'|'.$kpi['type'].'|'.$kpi['kra']);
@endphp
<div data-task-multi>
    @if($assignable->count() > 1)
        <div class="modal-grid" style="margin-bottom:12px">
            <div class="form-group full">
                <label for="task-new-assignee">Assign these tasks to</label>
                <select id="task-new-assignee" name="assigned_to" data-task-assignee>
                    @foreach($assignable as $person)
                        <option value="{{ $person->id }}" @selected($currentAssignee === $person->id)>{{ $person->id === auth()->id() ? 'Me ('.$person->name.')' : $person->name }}</option>
                    @endforeach
                </select>
            </div>
        </div>
    @else
        <input type="hidden" name="assigned_to" value="{{ $currentAssignee }}" data-task-assignee>
    @endif

    <div class="tm-quick">
        <span>Set date and time for all rows:</span>
        <div class="tm-quick-field"><span>Start</span><div class="dt-pair"><input type="date" data-all-start aria-label="Start date for all tasks"><input type="time" data-all-start-time aria-label="Start time for all tasks"></div></div>
        <div class="tm-quick-field"><span>Due</span><div class="dt-pair"><input type="date" data-all-due aria-label="Due date for all tasks"><input type="time" data-all-due-time aria-label="Due time for all tasks"></div></div>
        <button type="button" class="btn btn-outline btn-sm" data-apply-dates>Apply</button>
    </div>

    <div class="tm-rows" data-task-rows>
        @foreach($rows as $i => $row)
            @include('staff.tasks._new-row', ['i' => $i, 'row' => $row, 'kpiGroups' => $kpiGroups])
        @endforeach
    </div>

    <button type="button" class="btn btn-outline btn-sm" data-add-task-row><i class="fas fa-plus" aria-hidden="true"></i> Add another task</button>

    <template data-task-row-template>
        @include('staff.tasks._new-row', ['i' => '__INDEX__', 'row' => ['priority' => 'medium', 'due_date' => today()->toDateString()], 'kpiGroups' => $kpiGroups])
    </template>
</div>

<style>
.tm-quick{display:flex;flex-wrap:wrap;align-items:center;gap:8px 12px;padding:10px 12px;margin-bottom:12px;border:1px dashed #d0d5dd;border-radius:10px;background:#fafafb;font-size:.8rem;color:#475467}
.tm-quick>span{flex:1 0 100%}
.tm-quick-field{display:flex;align-items:center;gap:6px;flex:1 1 230px;min-width:0;font-weight:600}
.tm-quick-field .dt-pair{flex:1;min-width:0}
.tm-quick input{min-height:34px;padding:4px 8px;border:1px solid #d0d5dd;border-radius:8px;font:inherit}
.tm-row{position:relative;border:1px solid #e4e7ec;border-radius:12px;padding:12px 12px 4px;margin-bottom:12px;background:#fff}
.tm-row-head{display:flex;justify-content:space-between;align-items:center;margin:-2px 0 8px;font-size:.75rem;font-weight:700;color:#800000;text-transform:uppercase;letter-spacing:.04em}
.tm-remove{border:0;background:none;color:#b42318;cursor:pointer;font-size:.8rem;padding:4px 6px}
.dt-pair{display:flex;gap:6px}.dt-pair input[type=date]{flex:1 1 60%!important;min-width:0!important;width:auto!important}.dt-pair input[type=time]{flex:1 1 40%!important;min-width:0!important;width:auto!important}
.tm-row .modal-grid{grid-template-columns:repeat(4,minmax(0,1fr))}
.tm-row .tm-when{grid-column:span 2}
.tm-row .tm-title{grid-column:1/-1}
.tm-row .tm-kpi{grid-column:span 3}
.tm-row details{grid-column:1/-1;margin:0 0 8px}
.tm-row details summary{cursor:pointer;font-size:.78rem;color:#475467}
@media(max-width:760px){.tm-row .modal-grid{grid-template-columns:minmax(0,1fr)}.tm-row .tm-kpi,.tm-row .tm-when{grid-column:1/-1}.tm-quick-field{flex-basis:100%}.tm-quick-field>span{width:38px}}
</style>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const root = document.querySelector('[data-task-multi]');
    if (!root) return;
    const list = root.querySelector('[data-task-rows]');
    const template = root.querySelector('[data-task-row-template]');
    const assignee = root.querySelector('[data-task-assignee]');
    let next = list.children.length;

    // Only offer KPIs that belong to the selected assignee.
    const syncKpis = (scope) => {
        (scope || list).querySelectorAll('[data-task-kpi]').forEach(kpi => {
            kpi.querySelectorAll('optgroup').forEach(group => {
                const mine = !assignee || group.dataset.owner === assignee.value;
                group.hidden = !mine;
                group.disabled = !mine;
            });
            const owner = kpi.selectedOptions[0]?.dataset.owner;
            if (owner && assignee && owner !== assignee.value) kpi.value = '';
        });
    };
    const renumber = () => {
        [...list.children].forEach((row, n) => {
            const label = row.querySelector('[data-row-number]');
            if (label) label.textContent = 'Task ' + (n + 1);
            const remove = row.querySelector('[data-remove-task-row]');
            if (remove) remove.hidden = list.children.length === 1;
        });
    };

    root.querySelector('[data-add-task-row]').addEventListener('click', () => {
        const html = template.innerHTML.replaceAll('__INDEX__', String(next++));
        list.insertAdjacentHTML('beforeend', html);
        const row = list.lastElementChild;
        syncKpis(row);
        renumber();
        row.querySelector('input[name$="[title]"]')?.focus();
    });

    list.addEventListener('click', (event) => {
        const button = event.target.closest('[data-remove-task-row]');
        if (!button) return;
        button.closest('.tm-row')?.remove();
        renumber();
    });

    root.querySelector('[data-apply-dates]').addEventListener('click', () => {
        const values = { start_date: '[data-all-start]', start_time: '[data-all-start-time]', due_date: '[data-all-due]', due_time: '[data-all-due-time]' };
        Object.entries(values).forEach(([field, selector]) => {
            const value = root.querySelector(selector).value;
            if (value) list.querySelectorAll(`input[name$="[${field}]"]`).forEach(input => { input.value = value; });
        });
    });

    assignee?.addEventListener('change', () => syncKpis());
    syncKpis();
    renumber();
});
</script>
