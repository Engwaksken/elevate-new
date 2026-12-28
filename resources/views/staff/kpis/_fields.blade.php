{{-- Contract KPI fields. Expects $prefix, $links, optional $kpi and $approved (changes then need a reason). --}}
@php $kpi ??= null; $approved ??= false; @endphp
<div class="modal-grid">
    <div class="form-group full">
        <label for="{{ $prefix }}-kra">Key result area (KRA) *</label>
        <input id="{{ $prefix }}-kra" name="kra" value="{{ $kpi?->kra }}" required maxlength="255" list="kra-suggestions" placeholder="e.g. Graduate placement">
        <small class="form-hint">The area of your contract this KPI belongs to. KPIs with the same KRA are grouped together in each quarterly appraisal.</small>
    </div>
    <div class="form-group full"><label for="{{ $prefix }}-title">KPI *</label><input id="{{ $prefix }}-title" name="title" value="{{ $kpi?->title }}" required maxlength="255" placeholder="e.g. Graduates placed in decent jobs"></div>
    <div class="form-group full">
        <label for="{{ $prefix }}-link">Work plan deliverable</label>
        <select id="{{ $prefix }}-link" name="activity_id">
            <option value="">Not linked</option>
            @foreach($links['deliverables'] as $group => $items)<optgroup label="{{ $group }}">@foreach($items as $item)<option value="{{ $item->id }}" @selected((int) $kpi?->activity_id === $item->id)>{{ $item->label() }}</option>@endforeach</optgroup>@endforeach
        </select>
        <small class="form-hint">{{ $links['deliverables']->isEmpty() ? 'Deliverables appear here once a work plan is approved.' : 'The strategic objective follows from the deliverable.' }}</small>
    </div>
    @if($links['objectives']->isNotEmpty())
    <div class="form-group full">
        <label for="{{ $prefix }}-objective">Strategic objective, if no deliverable fits</label>
        <select id="{{ $prefix }}-objective" name="strategic_objective_id"><option value="">Not linked</option>@foreach($links['objectives'] as $item)<option value="{{ $item->id }}" @selected((int) $kpi?->strategic_objective_id === $item->id)>{{ $item->label() }}</option>@endforeach</select>
    </div>
    @endif
    <div class="form-group"><label for="{{ $prefix }}-number">Target number</label><input id="{{ $prefix }}-number" type="number" name="target_value" min="0" step="any" value="{{ $kpi?->target_value === null ? '' : (float) $kpi->target_value }}" placeholder="e.g. 160"><small class="form-hint">For the whole contract year. Leave empty if it cannot be counted.</small></div>
    <div class="form-group"><label for="{{ $prefix }}-type">How progress counts</label><select id="{{ $prefix }}-type" name="target_type">@foreach(\App\Models\StaffKpi::TARGET_TYPES as $type => $label)<option value="{{ $type }}" @selected(($kpi?->target_type ?? 'total') === $type)>{{ $label }}</option>@endforeach</select></div>
    @php $months = \App\Services\Planning\KpiProgressService::period($kpi, $contract ?? null); $set = $kpi?->milestones ?? []; @endphp
    <details class="form-group full" data-months="{{ $prefix }}" @if($set || $errors->has('milestones')) open @endif>
        <summary style="cursor:pointer"><strong>Monthly targets</strong> <small data-months-sum></small></summary>
        <p class="form-hint">Split the target number into months. Quarters are added up from them. <button type="button" class="btn btn-outline btn-sm" data-months-spread>Spread evenly</button></p>
        <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(110px,1fr));gap:8px">
        @foreach($months as $month => $label)<label style="font-size:.78rem">{{ $label }}<input type="number" step="any" min="0" name="milestones[{{ $month }}]" value="{{ $set[$month] ?? '' }}" data-month="{{ $month }}"></label>@endforeach
        </div>
    </details>
    <div class="form-group full"><input type="hidden" name="counts_in_plan" value="0"><label style="display:flex;gap:8px;align-items:flex-start"><input type="checkbox" name="counts_in_plan" value="1" style="width:auto;margin-top:3px" @checked($kpi?->counts_in_plan ?? true)><span>Add my results to the work plan deliverable. Untick this if a colleague already reports the same results.</span></label></div>
    <div class="form-group"><label for="{{ $prefix }}-target">Target in words</label><input id="{{ $prefix }}-target" name="target" value="{{ $kpi?->target }}" maxlength="255" placeholder="e.g. 40 per quarter"></div>
    <div class="form-group"><label for="{{ $prefix }}-unit">Unit</label><input id="{{ $prefix }}-unit" name="unit" value="{{ $kpi?->unit }}" maxlength="100" placeholder="e.g. graduates, %, reports"></div>
    <div class="form-group"><label for="{{ $prefix }}-measure">How it is measured</label><input id="{{ $prefix }}-measure" name="measurement_method" value="{{ $kpi?->measurement_method }}" maxlength="255" placeholder="e.g. Placement records in the jobs module"></div>
    <div class="form-group"><label for="{{ $prefix }}-weight">Weight % *</label><input id="{{ $prefix }}-weight" type="number" name="weight" min="0" max="100" step="0.5" value="{{ $kpi ? (float) $kpi->weight : '' }}" required></div>
    <div class="form-group full"><label for="{{ $prefix }}-description">Details</label><textarea id="{{ $prefix }}-description" name="description" rows="2" maxlength="5000">{{ $kpi?->description }}</textarea></div>
    @if($approved)@include('admin.planning._reason', ['prefix' => $prefix, 'old' => (int) old('kpi_id') === (int) $kpi?->id ? old('reason') : ''])@endif
</div>

@once
<script>
document.addEventListener('DOMContentLoaded', function () {
    const show = (n) => (Math.round(n * 100) / 100).toLocaleString();
    document.querySelectorAll('[data-months]').forEach(function (box) {
        const form = box.closest('form'), inputs = [...box.querySelectorAll('[data-month]')], note = box.querySelector('[data-months-sum]');
        const target = form.querySelector('[name="target_value"]'), type = form.querySelector('[name="target_type"]');
        const refresh = function () {
            const filled = inputs.filter((i) => i.value !== '');
            if (!filled.length) { note.textContent = '(optional)'; return; }
            const level = type.value === 'level', quarters = {};
            filled.forEach(function (i) { const key = 'Q' + Math.ceil(Number(i.dataset.month.slice(5)) / 3) + ' ' + i.dataset.month.slice(0, 4); quarters[key] = level ? Number(i.value) : (quarters[key] || 0) + Number(i.value); });
            const reached = level ? Number(filled[filled.length - 1].value) : filled.reduce((sum, i) => sum + Number(i.value), 0);
            note.textContent = Object.entries(quarters).map(([q, v]) => q + ': ' + show(v)).join(' · ') + ' · ' + (level ? 'ends at ' : 'total ') + show(reached) + ' of ' + show(Number(target.value || 0));
            note.style.color = Math.abs(reached - Number(target.value || 0)) < 0.01 ? '#067647' : '#b42318';
        };
        box.querySelector('[data-months-spread]').addEventListener('click', function () {
            const total = Number(target.value || 0), whole = Number.isInteger(total); let given = 0;
            if (!total) { target.focus(); return; }
            inputs.forEach(function (i, n) {
                const upTo = total * (n + 1) / inputs.length, reach = n === inputs.length - 1 ? total : (whole ? Math.round(upTo) : Math.round(upTo * 100) / 100);
                i.value = Math.round((type.value === 'level' ? total : reach - given) * 100) / 100; given = reach;
            });
            refresh();
        });
        [...inputs, target, type].forEach((el) => el.addEventListener('input', refresh)); refresh();
    });
});
</script>
@endonce
