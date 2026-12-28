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
    <div class="form-group"><label for="{{ $prefix }}-target">Target in words</label><input id="{{ $prefix }}-target" name="target" value="{{ $kpi?->target }}" maxlength="255" placeholder="e.g. 40 per quarter"></div>
    <div class="form-group"><label for="{{ $prefix }}-unit">Unit</label><input id="{{ $prefix }}-unit" name="unit" value="{{ $kpi?->unit }}" maxlength="100" placeholder="e.g. graduates, %, reports"></div>
    <div class="form-group"><label for="{{ $prefix }}-measure">How it is measured</label><input id="{{ $prefix }}-measure" name="measurement_method" value="{{ $kpi?->measurement_method }}" maxlength="255" placeholder="e.g. Placement records in the jobs module"></div>
    <div class="form-group"><label for="{{ $prefix }}-weight">Weight % *</label><input id="{{ $prefix }}-weight" type="number" name="weight" min="0" max="100" step="0.5" value="{{ $kpi ? (float) $kpi->weight : '' }}" required></div>
    <div class="form-group full"><label for="{{ $prefix }}-description">Details</label><textarea id="{{ $prefix }}-description" name="description" rows="2" maxlength="5000">{{ $kpi?->description }}</textarea></div>
    @if($approved)@include('admin.planning._reason', ['prefix' => $prefix, 'old' => (int) old('kpi_id') === (int) $kpi?->id ? old('reason') : ''])@endif
</div>
