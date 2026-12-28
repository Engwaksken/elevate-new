{{-- Goal or objective form. Expects $id, $heading, $action, $item (or null), $staff, $locked. --}}
@php $failed = $errors->any() && old('form_id') === $id; $v = fn ($f) => $failed ? old($f) : $item?->getAttribute($f); @endphp
<div class="eh-modal" id="{{ $id }}" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="{{ $id }}-h" @if($failed) data-modal-autoopen @endif><div class="eh-modal-dialog">
<form method="POST" action="{{ $action }}">@csrf @if($item) @method('PUT') @endif
<input type="hidden" name="form_id" value="{{ $id }}">
<div class="eh-modal-header"><div><h2 id="{{ $id }}-h">{{ $heading }}</h2></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark"></i></button></div>
<div class="eh-modal-body">@if($failed)<div class="icm-notice" role="alert"><span>{{ $errors->first() }}</span></div>@endif
<div class="modal-grid">
    <div class="form-group"><label for="{{ $id }}-code">Code</label><input id="{{ $id }}-code" name="code" maxlength="30" value="{{ $v('code') }}" placeholder="e.g. 1.2"></div>
    <div class="form-group"><label for="{{ $id }}-who">Responsible person</label><select id="{{ $id }}-who" name="responsible_user_id"><option value="">Not set</option>@foreach($staff as $s)<option value="{{ $s->id }}" @selected((int) $v('responsible_user_id') === $s->id)>{{ $s->name }}</option>@endforeach</select></div>
    <div class="form-group full"><label for="{{ $id }}-title">Title *</label><input id="{{ $id }}-title" name="title" maxlength="255" required value="{{ $v('title') }}"></div>
    <div class="form-group full"><label for="{{ $id }}-text">Description</label><textarea id="{{ $id }}-text" name="description" rows="3">{{ $v('description') }}</textarea></div>
    @if($locked)@include('admin.planning._reason', ['prefix' => $id, 'old' => $failed ? old('reason') : ''])@endif
</div></div>
<div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Cancel</button><button class="btn btn-primary">{{ $locked ? 'Send for approval' : 'Save' }}</button></div>
</form></div></div>
