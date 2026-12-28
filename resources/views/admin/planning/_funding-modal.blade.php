{{-- Add or edit a funding opportunity ($o is null when adding). --}}
@php
    use App\Models\FundingOpportunity;
    $id = $o ? 'fund'.$o->id : 'fundNew';
    $again = old('_modal') === $id;
    $v = fn (string $f, $default = null) => $again ? old($f) : ($o?->{$f} instanceof \DateTimeInterface ? $o->{$f}->format('Y-m-d') : ($o?->{$f} ?? $default));
    $money = fn ($n) => $n === null || $n === '' ? '' : (is_numeric($n) ? $n + 0 : $n);
    $stages = $manages ? FundingOpportunity::STAGES : array_intersect_key(FundingOpportunity::STAGES, array_flip(FundingOpportunity::OPEN));
@endphp
<div class="eh-modal" id="{{ $id }}" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="{{ $id }}-h" @if($again && $errors->any()) data-modal-autoopen @endif><div class="eh-modal-dialog eh-modal-lg">
<div class="eh-modal-header"><div><h2 id="{{ $id }}-h">{{ $o ? 'Update opportunity' : 'Add opportunity' }}</h2><p>{{ $o ? $o->title : 'One entry for each request to a funder.' }}</p></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>
<form method="POST" action="{{ $o ? route('admin.planning.funding.update', $o) : route('admin.planning.funding.store') }}">@csrf @if($o) @method('PUT') @endif<input type="hidden" name="_modal" value="{{ $id }}">
<div class="eh-modal-body">@if($again && $errors->any())<div class="icm-notice" role="alert"><span>{{ $errors->first() }}</span></div>@endif
<div class="modal-grid">
    <div class="form-group full"><label for="{{ $id }}-t">What the funding is for *</label><input id="{{ $id }}-t" name="title" value="{{ $v('title') }}" maxlength="255" required></div>
    <div class="form-group"><label for="{{ $id }}-f">Funder *</label><input id="{{ $id }}-f" name="funder" value="{{ $v('funder') }}" maxlength="190" list="funder-names" required autocomplete="off"></div>
    <div class="form-group"><label for="{{ $id }}-y">Type *</label><select id="{{ $id }}-y" name="type" required>@foreach(FundingOpportunity::TYPES as $t)<option @selected($v('type') === $t)>{{ $t }}</option>@endforeach</select></div>
    <div class="form-group"><label for="{{ $id }}-a">Amount asked *</label><input id="{{ $id }}-a" type="number" name="amount" value="{{ $money($v('amount')) }}" min="0.01" step="0.01" required></div>
    <div class="form-group"><label for="{{ $id }}-c">Currency *</label><select id="{{ $id }}-c" name="currency" required>@foreach(FundingOpportunity::CURRENCIES as $c)<option @selected($v('currency', 'UGX') === $c)>{{ $c }}</option>@endforeach</select></div>
    <div class="form-group"><label for="{{ $id }}-s">Stage *</label><select id="{{ $id }}-s" name="stage" required data-fund-stage>@foreach($stages as $key => $label)<option value="{{ $key }}" @selected($v('stage', 'prospect') === $key)>{{ $label }}</option>@endforeach</select></div>
    <div class="form-group"><label for="{{ $id }}-l">Likelihood of success (%)</label><input id="{{ $id }}-l" type="number" name="likelihood" value="{{ $v('likelihood') }}" min="0" max="100" step="1"></div>
    @if($manages)<div class="form-group" data-fund-when="won"><label for="{{ $id }}-w">Amount awarded *</label><input id="{{ $id }}-w" type="number" name="awarded_amount" value="{{ $money($v('awarded_amount')) }}" min="0.01" step="0.01"></div>
    <div class="form-group" data-fund-when="won lost dropped"><label for="{{ $id }}-x">Date of the decision *</label><input id="{{ $id }}-x" type="date" name="closed_on" value="{{ $v('closed_on') }}" max="{{ today()->toDateString() }}"></div>@endif
    <div class="form-group"><label for="{{ $id }}-d">Proposal deadline</label><input id="{{ $id }}-d" type="date" name="deadline" value="{{ $v('deadline') }}"></div>
    <div class="form-group"><label for="{{ $id }}-e">Decision expected</label><input id="{{ $id }}-e" type="date" name="decision_on" value="{{ $v('decision_on') }}"></div>
    @if($manages)<div class="form-group"><label for="{{ $id }}-o">Who leads it</label><select id="{{ $id }}-o" name="owner_user_id"><option value="">Not assigned</option>@if($o?->owner && ! $staff->contains('id', $o->owner_user_id))<option value="{{ $o->owner_user_id }}" selected>{{ $o->owner->name }} (no longer active)</option>@endif @foreach($staff as $p)<option value="{{ $p->id }}" @selected((int) $v('owner_user_id') === $p->id)>{{ $p->name }}</option>@endforeach</select></div>@endif
    <div class="form-group"><label for="{{ $id }}-j">Strategic objective it serves</label><select id="{{ $id }}-j" name="strategic_objective_id"><option value="">Not linked</option>@if($o?->objective && ! $objectives->contains('id', $o->strategic_objective_id))<option value="{{ $o->strategic_objective_id }}" selected>{{ $o->objective->label() }}</option>@endif @foreach($objectives as $j)<option value="{{ $j->id }}" @selected((int) $v('strategic_objective_id') === $j->id)>{{ $j->label() }}</option>@endforeach</select></div>
    <div class="form-group full"><label for="{{ $id }}-n">Next step</label><textarea id="{{ $id }}-n" name="next_step" rows="2" maxlength="2000">{{ $v('next_step') }}</textarea></div>
    <div class="form-group full"><label for="{{ $id }}-m">Notes</label><textarea id="{{ $id }}-m" name="notes" rows="2" maxlength="5000">{{ $v('notes') }}</textarea></div>
</div></div>
<div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Cancel</button><button class="btn btn-primary">Save</button></div></form></div></div>
