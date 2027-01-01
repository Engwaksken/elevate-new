{{-- Add or edit a programme. It opens again with what was typed when something needs correcting. --}}
@php
    $failed = $errors->any() && old('_modal') === $id;
    $value = fn (string $field, $saved) => $failed ? old($field) : $saved;
    $show = $failed || session('open_modal') === $id;
    $fields = fn (string ...$names) => $failed ? $names : [];
@endphp
<div class="eh-modal" id="{{ $id }}" aria-hidden="true" @if($show) data-modal-autoopen @endif><div class="eh-modal-dialog eh-modal-lg">
<div class="eh-modal-header"><div><h2>{{ $programme->exists ? 'Edit Programme' : 'Add Programme' }}</h2><p>{{ $programme->exists ? $programme->name : 'Complete the programme details below.' }}</p></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>
<form method="POST" action="{{ $programme->exists ? route('admin.programmes.update', $programme) : route('admin.programmes.store') }}">@csrf @if($programme->exists) @method('PUT') @endif
<input type="hidden" name="_modal" value="{{ $id }}">
<div class="eh-modal-body">
@if($failed)@include('partials.record-modal-messages')@endif
<x-form-tabs id="{{ $id }}-tabs" label="Programme details" :tabs="[
    'details' => ['label' => 'Details', 'icon' => 'fa-diagram-project', 'fields' => $fields('name', 'code', 'status')],
    'dates' => ['label' => 'Dates', 'icon' => 'fa-calendar-days', 'fields' => $fields('start_date', 'end_date')],
    'about' => ['label' => 'Description', 'icon' => 'fa-align-left', 'fields' => $fields('description')],
]">
<x-form-tab name="details"><div class="modal-grid">
<div class="form-group full"><label for="{{ $id }}-name">Name *</label><input id="{{ $id }}-name" name="name" value="{{ $value('name', $programme->name) }}" maxlength="190" placeholder="e.g. ElevateHer360 Digital Skills Programme" required><small class="form-hint">Use the official programme name.</small></div>
<div class="form-group"><label for="{{ $id }}-code">Code</label><input id="{{ $id }}-code" name="code" value="{{ $value('code', $programme->code) }}" maxlength="50" placeholder="e.g. EH360-2026"><small class="form-hint">Leave blank to get one automatically.</small></div>
<div class="form-group"><label for="{{ $id }}-status">Status *</label><select id="{{ $id }}-status" name="status">@foreach(['draft','active','completed','on_hold','cancelled'] as $s)<option value="{{ $s }}" @selected(($value('status', $programme->status) ?: 'draft') === $s)>{{ ucfirst(str_replace('_',' ',$s)) }}</option>@endforeach</select></div>
</div></x-form-tab>
<x-form-tab name="dates"><div class="modal-grid">
<div class="form-group"><label for="{{ $id }}-start">Start date</label><input id="{{ $id }}-start" type="date" name="start_date" value="{{ $value('start_date', $programme->start_date?->format('Y-m-d')) }}"></div>
<div class="form-group"><label for="{{ $id }}-end">End date</label><input id="{{ $id }}-end" type="date" name="end_date" value="{{ $value('end_date', $programme->end_date?->format('Y-m-d')) }}"><small class="form-hint">On or after the start date.</small></div>
</div></x-form-tab>
<x-form-tab name="about">
<div class="form-group"><label for="{{ $id }}-about">Description</label><textarea id="{{ $id }}-about" name="description" rows="7" placeholder="Describe the programme purpose, target group and scope...">{{ $value('description', $programme->description) }}</textarea></div>
</x-form-tab>
</x-form-tabs>
</div>
<div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Cancel</button><button class="btn btn-primary">{{ $programme->exists ? 'Save Changes' : 'Create Programme' }}</button></div>
</form></div></div>
