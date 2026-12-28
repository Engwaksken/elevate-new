{{-- Add or edit expected income ($i is null when adding), and record it as received. --}}
@php
    $id = $i ? 'income'.$i->id : 'incomeNew';
    $again = old('_modal') === $id;
    // Opened from "Funding won": the award is chosen already.
    $asked = ! $i && request('opportunity') && $awards->contains('id', (int) request('opportunity')) ? $awards->firstWhere('id', (int) request('opportunity')) : null;
    $v = fn (string $f, $default = null) => $again ? old($f) : ($i?->{$f} instanceof \DateTimeInterface ? $i->{$f}->format('Y-m-d') : ($i?->{$f} ?? $default));
    $money = fn ($x) => $x === null || $x === '' ? '' : (is_numeric($x) ? $x + 0 : $x);
@endphp
<div class="eh-modal" id="{{ $id }}" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="{{ $id }}-h" @if(($again && $errors->any()) || $asked) data-modal-autoopen @endif><div class="eh-modal-dialog eh-modal-lg">
<div class="eh-modal-header"><div><h2 id="{{ $id }}-h">{{ $i ? 'Edit expected income' : 'Add expected income' }}</h2><p>Add one entry for each payment. Record it as received when the money is in the bank.</p></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>
<form method="POST" action="{{ $i ? route('admin.planning.income.update', $i) : route('admin.planning.income.store') }}">@csrf @if($i) @method('PUT') @endif<input type="hidden" name="_modal" value="{{ $id }}">
<div class="eh-modal-body">@if($again && $errors->any())<div class="icm-notice" role="alert"><span>{{ $errors->first() }}</span></div>@endif
<div class="modal-grid">
    <div class="form-group full"><label for="{{ $id }}-o">Award it belongs to</label><select id="{{ $id }}-o" name="funding_opportunity_id" data-income-award><option value="">None, other income</option>@foreach($awards as $a)<option value="{{ $a->id }}" @selected((int) $v('funding_opportunity_id', $asked?->id) === $a->id)>{{ $a->funder }}: {{ Str::limit($a->title, 60) }} ({{ $a->currency }} {{ number_format((float) $a->awarded_amount) }}, {{ number_format((float) $a->scheduled) }} entered)</option>@endforeach</select></div>
    <div class="form-group" data-income-payer><label for="{{ $id }}-f">Who pays *</label><input id="{{ $id }}-f" name="funder" value="{{ $v('funder') }}" maxlength="190" list="funder-names" required autocomplete="off"></div>
    <div class="form-group" data-income-payer><label for="{{ $id }}-u">Currency *</label><select id="{{ $id }}-u" name="currency" required>@foreach(\App\Models\FundingOpportunity::CURRENCIES as $c)<option @selected($v('currency', 'UGX') === $c)>{{ $c }}</option>@endforeach</select></div>
    <div class="form-group"><label for="{{ $id }}-a">Amount expected *</label><input id="{{ $id }}-a" type="number" name="amount" value="{{ $money($v('amount')) }}" min="0.01" step="0.01" required></div>
    <div class="form-group"><label for="{{ $id }}-e">Expected on *</label><input id="{{ $id }}-e" type="date" name="expected_on" value="{{ $v('expected_on') }}" required></div>
    <div class="form-group"><label for="{{ $id }}-c">Category *</label><select id="{{ $id }}-c" name="category" required>@foreach(\App\Models\IncomeRecord::CATEGORIES as $c)<option @selected($v('category') === $c)>{{ $c }}</option>@endforeach</select></div>
    <div class="form-group"><label for="{{ $id }}-r">Use of the money *</label><select id="{{ $id }}-r" name="restricted" required><option value="1" @selected((string) (int) $v('restricted', true) === '1')>Restricted: only for its project</option><option value="0" @selected((string) (int) $v('restricted', true) === '0')>Unrestricted: for any purpose</option></select></div>
    <div class="form-group full"><label for="{{ $id }}-d">Description</label><input id="{{ $id }}-d" name="description" value="{{ $v('description') }}" maxlength="255" placeholder="e.g. First instalment"></div>
</div></div>
<div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Cancel</button><button class="btn btn-primary">Save</button></div></form></div></div>
@if($i)
@php $rid = 'receive'.$i->id; $again = old('_modal') === $rid; $r = fn (string $f, $default = null) => $again ? old($f) : $default; @endphp
<div class="eh-modal" id="{{ $rid }}" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="{{ $rid }}-h" @if($again && $errors->any()) data-modal-autoopen @endif><div class="eh-modal-dialog">
<div class="eh-modal-header"><div><h2 id="{{ $rid }}-h">Record as received</h2><p>{{ $i->funder }}, {{ $i->currency }} {{ number_format((float) $i->amount) }} expected {{ $i->expected_on->format('d M Y') }}</p></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>
<form method="POST" action="{{ route('admin.planning.income.step', $i) }}">@csrf<input type="hidden" name="_modal" value="{{ $rid }}"><input type="hidden" name="step" value="receive">
<div class="eh-modal-body">@if($again && $errors->any())<div class="icm-notice" role="alert"><span>{{ $errors->first() }}</span></div>@endif
<div class="modal-grid">
    <div class="form-group"><label for="{{ $rid }}-a">Amount received ({{ $i->currency }}) *</label><input id="{{ $rid }}-a" type="number" name="received_amount" value="{{ $r('received_amount', $i->amount + 0) }}" min="0.01" step="0.01" required></div>
    <div class="form-group"><label for="{{ $rid }}-d">Received on *</label><input id="{{ $rid }}-d" type="date" name="received_on" value="{{ $r('received_on', today()->toDateString()) }}" max="{{ today()->toDateString() }}" required></div>
    <div class="form-group"><label for="{{ $rid }}-n">Receipt or bank reference</label><input id="{{ $rid }}-n" name="receipt_reference" value="{{ $r('receipt_reference') }}" maxlength="120"></div>
    <div class="form-group"><label for="{{ $rid }}-e">If part is still to come, expected on</label><input id="{{ $rid }}-e" type="date" name="rest_on" value="{{ $r('rest_on') }}"></div>
</div></div>
<div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Cancel</button><button class="btn btn-primary">Record as received</button></div></form></div></div>
@endif
