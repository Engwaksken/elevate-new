{{-- New or edit stock item. Needs $branches; optional $item. --}}
@php
    $item ??= null;
    $id = $item ? 'stock-edit' : 'stock-new';
    $again = $errors->any() && old('_modal') === $id;
    $v = fn ($f, $default = null) => $again ? old($f) : ($item->{$f} ?? $default);
@endphp
<div class="eh-modal" id="{{ $id }}" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="{{ $id }}-h" @if($again) data-modal-autoopen @endif><div class="eh-modal-dialog">
<div class="eh-modal-header"><div><h2 id="{{ $id }}-h">{{ $item ? 'Edit item' : 'Add a stock item' }}</h2><p>Things that are used up, such as paper or toner. Equipment goes in the asset register.</p></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>
<form method="POST" action="{{ $item ? route('admin.stock.update', $item) : route('admin.stock.store') }}">@csrf @if($item) @method('PUT') @endif<input type="hidden" name="_modal" value="{{ $id }}">
<div class="eh-modal-body">
@if($again)<div class="icm-notice" role="alert"><span>{{ $errors->first() }}</span></div>@endif
<div class="modal-grid">
    <div class="form-group full"><label for="{{ $id }}-n">Item *</label><input id="{{ $id }}-n" name="name" value="{{ $v('name') }}" maxlength="255" placeholder="e.g. A4 paper" required></div>
    <div class="form-group"><label for="{{ $id }}-c">Category *</label><select id="{{ $id }}-c" name="category" required>@foreach(\App\Models\StockItem::CATEGORIES as $c)<option @selected($v('category') === $c)>{{ $c }}</option>@endforeach</select></div>
    <div class="form-group"><label for="{{ $id }}-u">Counted in *</label><input id="{{ $id }}-u" name="unit" value="{{ $v('unit') }}" maxlength="40" placeholder="e.g. reams, boxes, litres" required></div>
    <div class="form-group"><label for="{{ $id }}-r">Reorder at</label><input id="{{ $id }}-r" type="number" min="0" step="0.01" name="reorder_level" value="{{ $v('reorder_level') }}"><small class="form-hint">You are told when all stores together reach this.</small></div>
    @if($item)
    <div class="form-group"><label for="{{ $id }}-a">In use</label><select id="{{ $id }}-a" name="is_active"><option value="1">Yes</option><option value="0" @selected((string) (int) $v('is_active') === '0')>No, retired</option></select></div>
    @else
    <div class="form-group"><label for="{{ $id }}-o">In stock now</label><input id="{{ $id }}-o" type="number" min="0" step="0.01" name="opening" value="{{ $v('opening') }}"></div>
    <div class="form-group"><label for="{{ $id }}-b">Store</label><select id="{{ $id }}-b" name="opening_branch"><option value="">Main store</option>@foreach($branches as $b)<option value="{{ $b->id }}" @selected((int) $v('opening_branch') === $b->id)>{{ $b->name }}</option>@endforeach</select></div>
    @endif
    <div class="form-group full"><label for="{{ $id }}-x">Notes</label><textarea id="{{ $id }}-x" name="notes" rows="2" maxlength="2000">{{ $v('notes') }}</textarea></div>
</div></div>
<div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Cancel</button><button class="btn btn-primary">Save</button></div>
</form></div></div>
