{{-- New or edit window of one register. Needs $key, $register, $branches, $buildings, $staff, $providers; optional $entry. --}}
@php
    $entry ??= null;
    $id = $entry ? 'entry-edit' : 'entry-new';
    $again = $errors->any() && old('_modal') === $id;
    // Old input after an error, else the saved value, else what the page was filtered by.
    $v = fn (string $f, $default = null) => $again ? old($f) : ($entry ? data_get($entry, $f) : $default);
    $day = fn (string $f, $default = null) => $again ? old($f) : ($entry ? $entry->{$f}?->toDateString() : $default);
    $people = $entry?->responsible && ! $staff->contains('id', $entry->responsible_user_id) ? $staff->push($entry->responsible) : $staff;
@endphp
<div class="eh-modal" id="{{ $id }}" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="{{ $id }}-h" @if($again) data-modal-autoopen @endif><div class="eh-modal-dialog eh-modal-lg">
<div class="eh-modal-header"><div><h2 id="{{ $id }}-h">{{ $entry ? 'Edit entry' : $register['new'] }}</h2><p>{{ $register['hint'] }}</p></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>
<form method="POST" enctype="multipart/form-data" action="{{ $entry ? route('admin.administration.registers.update', $entry) : route('admin.administration.registers.store', $key) }}">@csrf @if($entry) @method('PUT') @endif
<input type="hidden" name="_modal" value="{{ $id }}">
<div class="eh-modal-body">
@if($again)<div class="icm-notice" role="alert"><span><i class="fas fa-triangle-exclamation" aria-hidden="true"></i> {{ $errors->first() }}</span></div>@endif
<div class="modal-grid">
    <div class="form-group full"><label for="{{ $id }}-title">{{ $register['title'] }} *</label><input id="{{ $id }}-title" name="title" value="{{ $v('title') }}" maxlength="255" required></div>
    @isset($register['categories'])
    <div class="form-group"><label for="{{ $id }}-category">{{ $register['categories'][0] }} *</label><select id="{{ $id }}-category" name="category" required>@foreach($register['categories'][1] as $c)<option @selected($v('category', request('category')) === $c)>{{ $c }}</option>@endforeach</select></div>
    @endisset
    <div class="form-group"><label for="{{ $id }}-status">Status *</label><select id="{{ $id }}-status" name="status" required>@foreach($register['statuses'] as $s)<option @selected($v('status') === $s)>{{ $s }}</option>@endforeach</select></div>
    @isset($register['date'])
    <div class="form-group"><label for="{{ $id }}-date">{{ $register['date'] }}{{ empty($register['today']) ? '' : ' *' }}</label><input id="{{ $id }}-date" type="date" name="entry_date" value="{{ $day('entry_date', empty($register['today']) ? null : today()->toDateString()) }}" @required(! empty($register['today']))></div>
    @endisset
    @isset($register['due'])
    <div class="form-group"><label for="{{ $id }}-due">{{ $register['due'] }}</label><input id="{{ $id }}-due" type="date" name="due_date" value="{{ $day('due_date') }}"></div>
    @endisset
    @if(! empty($register['repeat']))
    <div class="form-group"><label for="{{ $id }}-repeat">Repeats</label><select id="{{ $id }}-repeat" name="repeat_months"><option value="">Once</option>@foreach(config('administration.repeats') as $months => $label)<option value="{{ $months }}" @selected((int) $v('repeat_months') === $months)>{{ $label }}</option>@endforeach</select></div>
    @endif
    @foreach($register['fields'] as $field => $f)
    @php $name = "data[{$field}]"; $fid = $id.'-'.$field; $value = $v("data.{$field}", $field === 'time_in' ? now()->format('H:i') : null); @endphp
    <div class="form-group {{ $f[1] === 'textarea' ? 'full' : '' }}"><label for="{{ $fid }}">{{ $f[0] }}</label>
        @if($f[1] === 'select')<select id="{{ $fid }}" name="{{ $name }}"><option value="">Choose...</option>@foreach($f[2] as $option)<option @selected($value === $option)>{{ $option }}</option>@endforeach</select>
        @elseif($f[1] === 'textarea')<textarea id="{{ $fid }}" name="{{ $name }}" rows="3" maxlength="5000">{{ $value }}</textarea>
        @else<input id="{{ $fid }}" name="{{ $name }}" type="{{ $f[1] === 'datetime' ? 'datetime-local' : $f[1] }}" value="{{ $value }}" @if($f[1] === 'number') min="0" step="any" @elseif($f[1] === 'text') maxlength="255" @endif>@endif
    </div>
    @endforeach
    @isset($register['provider'])
    <div class="form-group"><label for="{{ $id }}-provider">{{ $register['provider'] }}</label><input id="{{ $id }}-provider" name="provider" value="{{ $v('provider') }}" maxlength="255" list="{{ $id }}-providers" autocomplete="off"><datalist id="{{ $id }}-providers">@foreach($providers as $p)<option value="{{ $p }}"></option>@endforeach</datalist></div>
    @endisset
    @isset($register['amount'])
    <div class="form-group"><label for="{{ $id }}-amount">{{ $register['amount'] }}</label><input id="{{ $id }}-amount" type="number" min="0" step="0.01" name="amount" value="{{ $v('amount') }}"></div>
    @endisset
    @isset($register['person'])
    <div class="form-group"><label for="{{ $id }}-person">{{ $register['person'] }}</label><select id="{{ $id }}-person" name="responsible_user_id"><option value="">Nobody chosen</option>@foreach($people as $s)<option value="{{ $s->id }}" @selected((int) $v('responsible_user_id') === $s->id)>{{ $s->name }}</option>@endforeach</select>@isset($register['due'])<small class="form-hint">Reminded {{ config('administration.remind_days') }} days before the due date.</small>@endisset</div>
    @endisset
    @if(! empty($register['building']))
    <div class="form-group"><label for="{{ $id }}-building">Building</label><select id="{{ $id }}-building" name="building_id"><option value="">Not chosen</option>@foreach($buildings as $b)<option value="{{ $b->id }}" @selected((int) $v('building_id') === $b->id)>{{ $b->title }}</option>@endforeach</select>@if($buildings->isEmpty())<small class="form-hint">Add buildings in the Office and building register.</small>@endif</div>
    @endif
    <div class="form-group"><label for="{{ $id }}-branch">Branch</label><select id="{{ $id }}-branch" name="branch_id"><option value="">Whole organisation</option>@foreach($branches as $b)<option value="{{ $b->id }}" @selected((int) $v('branch_id') === $b->id)>{{ $b->name }}</option>@endforeach</select></div>
    <div class="form-group full"><label for="{{ $id }}-notes">Notes</label><textarea id="{{ $id }}-notes" name="notes" rows="3" maxlength="5000">{{ $v('notes') }}</textarea></div>
    <div class="form-group full"><label for="{{ $id }}-file">Files</label><x-many-files name="file" :id="$id.'-file'" accept=".pdf,.jpg,.jpeg,.png,.doc,.docx,.xls,.xlsx" /><small class="form-hint">{{ $entry?->file_path ? 'New files replace the ones already attached.' : 'Optional.' }} You can choose several, up to 10 MB each.</small></div>
</div></div>
<div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Cancel</button><button class="btn btn-primary">Save</button></div>
</form></div></div>
