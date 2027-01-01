{{-- Change one setting that has no page of its own. Only its value can be changed. --}}
@php($name = \App\Support\SettingsGuide::name($setting->key))
<div class="eh-modal" id="{{ $id }}" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="{{ $id }}-title"><div class="eh-modal-dialog eh-modal-sm">
<div class="eh-modal-header"><div><h2 id="{{ $id }}-title">{{ $name }}</h2>@if($about = \App\Support\SettingsGuide::about($setting->key))<p>{{ $about }}</p>@endif</div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>
<form method="POST" action="{{ route('admin.settings.update', $setting) }}">@csrf @method('PUT')
<div class="eh-modal-body"><div class="form-group">
@if($setting->is_encrypted)
<label for="{{ $id }}-value">New value</label><input id="{{ $id }}-value" type="password" name="value" autocomplete="new-password"><small class="form-hint">The saved value is hidden. Leave this empty to keep it.</small>
@elseif($setting->type === 'boolean')
<label for="{{ $id }}-value">{{ $name }}</label><select id="{{ $id }}-value" name="value"><option value="1" @selected($setting->typed_value)>Yes</option><option value="0" @selected(! $setting->typed_value)>No</option></select>
@elseif(in_array($setting->type, ['integer', 'float'], true))
<label for="{{ $id }}-value">Number</label><input id="{{ $id }}-value" type="number" step="{{ $setting->type === 'integer' ? '1' : 'any' }}" name="value" value="{{ $setting->value }}">
@elseif($setting->type === 'json')
<label for="{{ $id }}-value">List</label><textarea id="{{ $id }}-value" name="value" rows="6">{{ $setting->value }}</textarea><small class="form-hint">This is written in a computer format. Ask your IT person before changing it.</small>
@else
<label for="{{ $id }}-value">Text</label><textarea id="{{ $id }}-value" name="value" rows="3">{{ $setting->value }}</textarea>
@endif
</div></div>
<div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Cancel</button><button class="btn btn-primary">Save</button></div>
</form></div></div>
