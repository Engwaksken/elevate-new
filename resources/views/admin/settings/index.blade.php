@extends('layouts.admin')
@section('title','System Settings | ElevateHer360 Administration')
@section('content')
<style>
.settings-guide{display:grid;grid-template-columns:repeat(auto-fill,minmax(min(100%,310px),1fr));gap:16px}
.settings-guide[hidden],.settings-guide__card[hidden]{display:none}
.settings-guide__card{display:flex;flex-direction:column;margin:0}
.settings-guide__card h2{display:flex;align-items:center;gap:10px;margin:0 0 6px;font-size:1rem}
.settings-guide__card h2 i{color:var(--eh-primary,#800000)}
.settings-guide__card p{margin:0 0 12px;color:#667085;font-size:.85rem}
.settings-guide__card dl{margin:0 0 14px;font-size:.85rem}
.settings-guide__card dl div{display:flex;justify-content:space-between;gap:12px;padding:6px 0;border-top:1px solid #eaecf0}
.settings-guide__card dt{color:#667085}
.settings-guide__card dd{margin:0;font-weight:600;text-align:right;overflow-wrap:anywhere}
.settings-guide__foot{margin-top:auto}
.settings-more{margin-top:20px}
.settings-more>summary{cursor:pointer;font-weight:700}
</style>
<div class="admin-page-header">
<div><span class="admin-eyebrow">Administration</span><h1>System Settings</h1><p>See how the system is set up. Press Change to update something.</p></div>
<div class="admin-page-actions"><x-export-buttons /></div>
</div>

@if(session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif
@if(session('error'))<div class="alert alert-error" role="alert">{{ session('error') }}</div>@endif
@if($errors->any())<div class="alert alert-error" role="alert">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif

<div class="admin-toolbar" style="margin-bottom:16px"><div class="search-box"><i class="fas fa-search" aria-hidden="true"></i><input type="search" data-settings-search aria-label="Find a setting" placeholder="Find a setting"></div></div>
<p class="admin-empty" data-settings-none hidden>Nothing matches. Try another word.</p>

<div class="settings-guide">
@foreach($areas as $key => $area)
<section class="admin-panel settings-guide__card" data-settings-card>
<h2><i class="fas {{ $area['icon'] }}" aria-hidden="true"></i> {{ $area['title'] }}</h2>
<p>{{ $area['about'] }}</p>
@if($area['notice'])<div class="alert alert-warning" role="status">{{ $area['notice'] }}</div>@endif
<dl>@foreach($area['rows'] as $name => $value)<div><dt>{{ $name }}</dt><dd>@if(preg_match('/^#[0-9a-f]{6}$/i', $value))<span role="img" aria-label="Colour {{ $value }}" style="display:inline-block;width:44px;height:18px;border:1px solid #d0d5dd;border-radius:5px;background:{{ $value }}"></span>@else{{ \Illuminate\Support\Str::limit($value, 80) }}@endif</dd></div>@endforeach</dl>
<div class="settings-guide__foot">@if($area['url'])<a class="btn btn-outline btn-sm" href="{{ $area['url'] }}" aria-label="Change {{ $area['title'] }}"><i class="fas fa-pen" aria-hidden="true"></i> Change</a>@else<small class="form-hint">{{ $area['who'] }}</small>@endif</div>
</section>
@endforeach
</div>

<details class="admin-panel settings-more" @if($errors->any()) open @endif>
<summary>Other settings, for your IT person ({{ $others->count() }})</summary>
<p style="margin:10px 0">These have no page of their own. Leave them alone unless your IT person asks you to change one.</p>
<button type="button" class="btn btn-outline btn-sm" data-modal-open="createSetting"><i class="fas fa-plus" aria-hidden="true"></i> Add a setting</button>
@if($others->isNotEmpty())
<div class="admin-table-wrap" style="margin-top:12px"><table class="admin-table"><thead><tr><th>Setting</th><th>Value</th><th class="table-actions">Actions</th></tr></thead><tbody>
@foreach($others as $setting)
@php($name = \App\Support\SettingsGuide::name($setting->key))
<tr><td><strong>{{ $name }}</strong><small class="admin-cell-hint" style="display:block">{{ $setting->key }}</small></td><td>{{ \Illuminate\Support\Str::limit(\App\Support\SettingsGuide::value($setting), 60) }}</td>
<td class="table-actions"><div class="action-group"><button type="button" class="btn btn-outline btn-sm" data-modal-open="editSetting{{ $setting->id }}" aria-label="Change {{ $name }}">Change</button><button type="button" class="btn btn-outline btn-sm" data-modal-open="deleteSetting{{ $setting->id }}" aria-label="Delete {{ $name }}">Delete</button></div></td></tr>
@endforeach
</tbody></table></div>
@endif
</details>

@foreach($others as $setting)
@include('admin.settings.modal', ['id' => 'editSetting'.$setting->id, 'setting' => $setting])
<div class="eh-modal" id="deleteSetting{{ $setting->id }}" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="deleteSetting{{ $setting->id }}-title"><div class="eh-modal-dialog eh-modal-sm">
<div class="eh-modal-header"><div><h2 id="deleteSetting{{ $setting->id }}-title">Delete {{ \App\Support\SettingsGuide::name($setting->key) }}?</h2></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>
<div class="eh-modal-body"><p>The saved value is lost. Any feature that uses it goes back to its normal setting.</p></div>
<div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Cancel</button><form method="POST" action="{{ route('admin.settings.destroy', $setting) }}">@csrf @method('DELETE')<button class="btn btn-danger">Delete</button></form></div>
</div></div>
@endforeach

<div class="eh-modal" id="createSetting" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="createSetting-title"><div class="eh-modal-dialog">
<div class="eh-modal-header"><div><h2 id="createSetting-title">Add a setting</h2><p>Only needed when your IT person gives you a technical name to enter.</p></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>
<form method="POST" action="{{ route('admin.settings.store') }}">@csrf
<div class="eh-modal-body"><div class="modal-grid">
<div class="form-group"><label for="cs-key">Technical name *</label><input id="cs-key" name="key" value="{{ old('key') }}" maxlength="190" required><small class="form-hint">Type it exactly as you were given it.</small></div>
<div class="form-group"><label for="cs-type">Kind of value *</label><select id="cs-type" name="type">@foreach(['string' => 'Text', 'boolean' => 'Yes or no', 'integer' => 'Whole number', 'float' => 'Number with decimals', 'json' => 'List (computer format)'] as $type => $label)<option value="{{ $type }}" @selected(old('type', 'string') === $type)>{{ $label }}</option>@endforeach</select><small class="form-hint">For yes or no, type yes or no as the value.</small></div>
<div class="form-group full"><label for="cs-value">Value</label><textarea id="cs-value" name="value" rows="3"></textarea></div>
<div class="form-group full"><div class="eh-choice-grid"><label class="eh-choice-card"><input type="checkbox" name="is_encrypted" value="1"><span class="eh-choice-card__text">This is a password or secret. Hide it after saving.</span></label></div></div>
</div></div>
<div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Cancel</button><button class="btn btn-primary">Add</button></div>
</form></div></div>

<script>
document.addEventListener('DOMContentLoaded',()=>{
    const search=document.querySelector('[data-settings-search]');
    const cards=[...document.querySelectorAll('[data-settings-card]')];
    search.addEventListener('input',()=>{
        const words=search.value.toLowerCase().split(/\s+/).filter(Boolean);
        cards.forEach((card)=>{const text=card.textContent.toLowerCase();card.hidden=!words.every((word)=>text.includes(word));});
        document.querySelector('[data-settings-none]').hidden=cards.some((card)=>!card.hidden);
    });
});
</script>
@endsection
