{{-- Add or edit a risk. $risk is null when adding; $full is false for an owner who only reports progress. --}}
@php
    $id = $risk ? 'risk'.$risk->id : 'riskCreate';
    $useOld = old('_modal') === $id;
    $v = fn (string $f, $default = null) => $useOld ? old($f) : ($risk?->{$f} ?? $default);
    $review = $useOld ? old('review_date') : ($risk?->review_date ?? today()->addMonth())->toDateString();
    $statuses = $risk ? \App\Models\Risk::STATUSES : \Illuminate\Support\Arr::except(\App\Models\Risk::STATUSES, 'closed');
@endphp
<div class="eh-modal" id="{{ $id }}" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="{{ $id }}-title" @if($useOld && $errors->any()) data-modal-autoopen @endif><div class="eh-modal-dialog eh-modal-lg">
<div class="eh-modal-header"><div><h2 id="{{ $id }}-title">{{ $risk ? ($full ? 'Edit risk' : 'Update risk') : 'Add risk' }}</h2><p>{{ $risk ? $risk->reference.($full ? '' : ': '.$risk->title) : 'The owner is told as soon as you save.' }}</p></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>
<form method="POST" action="{{ $risk ? route('admin.risks.update', $risk) : route('admin.risks.store') }}">@csrf @if($risk) @method('PUT') @endif
<input type="hidden" name="_modal" value="{{ $id }}">
<div class="eh-modal-body">
@if($useOld && $errors->any())<div class="icm-notice" role="alert"><span><i class="fas fa-triangle-exclamation" aria-hidden="true"></i> {{ $errors->first() }}</span></div>@endif
<div class="modal-grid">
@if($full)
    <div class="form-group full"><label for="{{ $id }}-t">Risk *</label><input id="{{ $id }}-t" name="title" value="{{ $v('title') }}" maxlength="255" required placeholder="e.g. Main donor does not renew funding"></div>
    <div class="form-group full"><label for="{{ $id }}-d">What could happen, and why</label><textarea id="{{ $id }}-d" name="description" rows="2" maxlength="5000">{{ $v('description') }}</textarea></div>
    <div class="form-group"><label for="{{ $id }}-c">Category *</label><select id="{{ $id }}-c" name="category" required><option value="">Choose...</option>@foreach(\App\Models\Risk::CATEGORIES as $c)<option @selected($v('category') === $c)>{{ $c }}</option>@endforeach</select></div>
    <div class="form-group"><label for="{{ $id }}-o">Owner *</label><select id="{{ $id }}-o" name="owner_user_id" required><option value="">Choose...</option>
        @if($risk?->owner && ! $owners->contains('id', $risk->owner_user_id))<option value="{{ $risk->owner_user_id }}" @selected((int) $v('owner_user_id') === (int) $risk->owner_user_id)>{{ $risk->owner->name }} (no longer active)</option>@endif
        @foreach($owners as $o)<option value="{{ $o->id }}" @selected((int) $v('owner_user_id') === $o->id)>{{ $o->name }}</option>@endforeach</select></div>
    <div class="form-group"><label for="{{ $id }}-l">How likely *</label><select id="{{ $id }}-l" name="likelihood" required>@foreach(\App\Models\Risk::LIKELIHOOD as $n => $label)<option value="{{ $n }}" @selected((int) $v('likelihood', 3) === $n)>{{ $n }} - {{ $label }}</option>@endforeach</select></div>
    <div class="form-group"><label for="{{ $id }}-i">How serious *</label><select id="{{ $id }}-i" name="impact" required>@foreach(\App\Models\Risk::IMPACT as $n => $label)<option value="{{ $n }}" @selected((int) $v('impact', 3) === $n)>{{ $n }} - {{ $label }}</option>@endforeach</select></div>
    <div class="form-group full"><label for="{{ $id }}-p">Plan *</label><textarea id="{{ $id }}-p" name="plan" rows="3" maxlength="5000" required placeholder="What will be done to prevent it or reduce the damage">{{ $v('plan') }}</textarea></div>
@else
    <div class="full"><strong>Plan</strong><p style="white-space:pre-line;margin:4px 0 0">{{ $risk->plan }}</p></div>
@endif
    <div class="form-group"><label for="{{ $id }}-r">Review by *</label><input id="{{ $id }}-r" type="date" name="review_date" value="{{ $review }}" required></div>
    <div class="form-group"><label for="{{ $id }}-s">Status *</label><select id="{{ $id }}-s" name="status" required>@foreach($statuses as $key => $label)<option value="{{ $key }}" @selected($v('status', 'open') === $key)>{{ $label }}</option>@endforeach</select></div>
    @if($risk)<div class="form-group full"><label for="{{ $id }}-g">Progress</label><textarea id="{{ $id }}-g" name="progress" rows="3" maxlength="5000" placeholder="What has been done so far">{{ $v('progress') }}</textarea><small class="form-hint">Needed when you close the risk.</small></div>@endif
</div></div>
<div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Cancel</button><button class="btn btn-primary">{{ $risk ? 'Save' : 'Add risk' }}</button></div>
</form></div></div>
