{{-- Add or edit a project. It opens again with what was typed when something needs correcting. --}}
@php
    $failed = $errors->any() && old('_modal') === $id;
    $value = fn (string $field, $saved) => $failed ? old($field) : $saved;
    $show = $failed || session('open_modal') === $id;
    $fields = fn (string ...$names) => $failed ? $names : [];
@endphp
<div class="eh-modal" id="{{ $id }}" aria-hidden="true" @if($show) data-modal-autoopen @endif><div class="eh-modal-dialog eh-modal-lg">
<div class="eh-modal-header"><div><h2>{{ $title }}</h2><p>{{ $project->exists ? $project->name : 'Complete the project details below.' }}</p></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>
<form method="POST" action="{{ $action }}">@csrf @if($method==='PUT') @method('PUT') @endif
<input type="hidden" name="_modal" value="{{ $id }}">
<div class="eh-modal-body">
@if($failed)@include('partials.record-modal-messages')@endif
<x-form-tabs id="{{ $id }}-tabs" label="Project details" :tabs="[
    'details' => ['label' => 'Details', 'icon' => 'fa-diagram-project', 'fields' => $fields('name', 'programme_id', 'code', 'status')],
    'dates' => ['label' => 'Dates', 'icon' => 'fa-calendar-days', 'fields' => $fields('start_date', 'end_date')],
    'about' => ['label' => 'Description', 'icon' => 'fa-align-left', 'fields' => $fields('description')],
]">
<x-form-tab name="details"><div class="modal-grid">
<div class="form-group full"><label for="{{ $id }}-name">Name *</label><input id="{{ $id }}-name" name="name" value="{{ $value('name', $project->name) }}" maxlength="190" placeholder="e.g. Digital Skills for Young Women" required><small class="form-hint">Use the official project name.</small></div>
<div class="form-group"><label for="{{ $id }}-programme">Programme</label><select id="{{ $id }}-programme" name="programme_id"><option value="">None</option>@foreach($programmes as $p)<option value="{{ $p->id }}" @selected((string) $value('programme_id', $project->programme_id) === (string) $p->id)>{{ $p->name }}</option>@endforeach</select><small class="form-hint">The programme this project belongs to.</small></div>
<div class="form-group"><label for="{{ $id }}-code">Code</label><input id="{{ $id }}-code" name="code" value="{{ $value('code', $project->code) }}" maxlength="50" placeholder="e.g. DSYW-2026"><small class="form-hint">Leave blank to get one automatically.</small></div>
<div class="form-group"><label for="{{ $id }}-status">Status *</label><select id="{{ $id }}-status" name="status">@foreach(['draft','active','completed','on_hold','cancelled'] as $s)<option value="{{ $s }}" @selected(($value('status', $project->status) ?: 'draft') === $s)>{{ ucfirst(str_replace('_',' ',$s)) }}</option>@endforeach</select></div>
</div></x-form-tab>
<x-form-tab name="dates"><div class="modal-grid">
<div class="form-group"><label for="{{ $id }}-start">Start date</label><input id="{{ $id }}-start" type="date" name="start_date" value="{{ $value('start_date', $project->start_date?->format('Y-m-d')) }}"></div>
<div class="form-group"><label for="{{ $id }}-end">End date</label><input id="{{ $id }}-end" type="date" name="end_date" value="{{ $value('end_date', $project->end_date?->format('Y-m-d')) }}"><small class="form-hint">On or after the start date.</small></div>
</div></x-form-tab>
<x-form-tab name="about">
<div class="form-group"><label for="{{ $id }}-about">Description</label><textarea id="{{ $id }}-about" name="description" rows="7" placeholder="Describe the project scope, beneficiaries and expected results...">{{ $value('description', $project->description) }}</textarea></div>
</x-form-tab>
</x-form-tabs>
</div><div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Cancel</button><button class="btn btn-primary">{{ $method==='POST' ? 'Create Project' : 'Save Changes' }}</button></div>
</form></div></div>
