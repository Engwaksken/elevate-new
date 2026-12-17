@extends('layouts.admin')
@section('title', $item->name.' | Stock')
@section('content')
@include('admin.assets._nav')
@php
    use App\Models\StockItem;
    use App\Models\StockMovement;
    $low = $item->isLow($balance);
    // type => [button, window text, quantity label, store label]
    $moves = [
        'received' => ['Receive', 'Stock that was delivered or donated.', 'Quantity received', 'Into store'],
        'issued' => ['Issue', 'Stock handed to a member of staff.', 'Quantity issued', 'From store'],
        'returned' => ['Return', 'Unused stock brought back to the store.', 'Quantity returned', 'Into store'],
        'transfer' => ['Transfer', 'Moves stock from one store to another.', 'Quantity sent', 'From store'],
        'counted' => ['Count', 'Enter what is on the shelf. The difference is recorded as a correction.', 'Quantity counted', 'Store'],
    ];
@endphp
<div class="admin-page-header"><div><span class="admin-eyebrow">Stock · {{ $item->code }}</span><h1>{{ $item->name }}</h1><p>{{ $item->category }}{{ $item->is_active ? '' : ', retired' }}</p></div>
@if($manages)<div class="admin-page-actions"><button type="button" class="btn btn-outline" data-modal-open="stock-edit">Edit item</button>@if($item->is_active)@foreach($moves as $type => $m)<button type="button" class="btn {{ $type === 'issued' ? 'btn-primary' : 'btn-outline' }}" data-modal-open="move-{{ $type }}">{{ $m[0] }}</button>@endforeach @endif</div>@endif</div>
<div class="od-split">
    <section class="admin-panel"><div class="admin-panel-head"><div><h2>Balance</h2></div></div>
        <ul><li><span>All stores</span><strong style="{{ $low ? 'color:#b42318' : '' }}">{{ StockItem::quantity($balance) }} {{ $item->unit }}{{ $low ? ', time to reorder' : '' }}</strong></li><li><span>Reorder at</span><strong>{{ (float) $item->reorder_level > 0 ? StockItem::quantity($item->reorder_level).' '.$item->unit : 'Not set' }}</strong></li></ul>
        @if($item->notes)<p style="white-space:pre-line">{{ $item->notes }}</p>@endif</section>
    <section class="admin-panel"><div class="admin-panel-head"><div><h2>By store</h2></div></div>
        <ul>@forelse($held as $h)<li><span>{{ $h->branch?->name ?? 'Main store' }}</span><strong>{{ StockItem::quantity($h->held) }} {{ $item->unit }}</strong></li>@empty<li>No stock yet.</li>@endforelse</ul></section>
</div>
<section class="admin-panel">
<div class="admin-panel-head"><div><h2>Movements</h2><p>Movements are never edited. Reverse a wrong one and enter it again.</p></div></div>
<div class="admin-table-wrap"><table class="admin-table">
<thead><tr><th>Date</th><th>Movement</th><th>Quantity</th><th>Store</th><th>Information</th><th>Recorded by</th>@if($manages)<th></th>@endif</tr></thead>
<tbody>
@forelse($movements as $m)
<tr>
    <td style="white-space:nowrap">{{ $m->moved_on->format('d M Y') }}</td>
    <td>{{ StockMovement::TYPES[$m->type] ?? $m->type }}@if(isset($reversed[$m->id]))<small class="admin-cell-hint">Reversed</small>@endif</td>
    <td><strong style="color:{{ $m->quantity < 0 ? '#b42318' : '#05603a' }}">{{ $m->quantity > 0 ? '+' : '' }}{{ StockItem::quantity($m->quantity) }}</strong></td>
    <td>{{ $m->branch?->name ?? 'Main store' }}</td>
    <td>@include('admin.assets.stock._details')</td>
    <td>{{ $m->creator?->name ?? '-' }}</td>
    @if($manages)<td>@if($m->reversible() && ! isset($reversed[$m->id]))<button type="button" class="btn btn-outline btn-sm" data-modal-open="reverse-{{ $m->id }}">Reverse</button>@endif</td>@endif
</tr>
@empty<tr><td colspan="7"><div class="admin-empty">No movements yet.</div></td></tr>
@endforelse
</tbody></table></div>
<div class="admin-pagination">{{ $movements->links() }}</div>
</section>

@if($manages)
@include('admin.assets.stock._item')
@if($item->is_active)
@foreach($moves as $type => [$button, $hint, $quantity, $store])
@php $id = 'move-'.$type; $again = $errors->any() && old('_modal') === $id; $o = fn ($f, $d = null) => $again ? old($f) : $d; @endphp
<div class="eh-modal" id="{{ $id }}" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="{{ $id }}-h" @if($again) data-modal-autoopen @endif><div class="eh-modal-dialog">
<div class="eh-modal-header"><div><h2 id="{{ $id }}-h">{{ $button }}: {{ $item->name }}</h2><p>{{ $hint }}</p></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>
<form method="POST" action="{{ route('admin.stock.move', $item) }}">@csrf<input type="hidden" name="_modal" value="{{ $id }}"><input type="hidden" name="type" value="{{ $type }}">
<div class="eh-modal-body">
@if($again)<div class="icm-notice" role="alert"><span>{{ $errors->first() }}</span></div>@endif
<div class="modal-grid">
    <div class="form-group"><label for="{{ $id }}-q">{{ $quantity }} ({{ $item->unit }}) *</label><input id="{{ $id }}-q" type="number" step="0.01" min="{{ $type === 'counted' ? '0' : '0.01' }}" name="quantity" value="{{ $o('quantity') }}" required></div>
    <div class="form-group"><label for="{{ $id }}-d">Date *</label><input id="{{ $id }}-d" type="date" name="moved_on" max="{{ today()->toDateString() }}" value="{{ $o('moved_on', today()->toDateString()) }}" required></div>
    <div class="form-group"><label for="{{ $id }}-b">{{ $store }}</label><select id="{{ $id }}-b" name="branch_id"><option value="">Main store</option>@foreach($branches as $b)<option value="{{ $b->id }}" @selected((int) $o('branch_id') === $b->id)>{{ $b->name }}</option>@endforeach</select></div>
    @if($type === 'transfer')<div class="form-group"><label for="{{ $id }}-t">To store</label><select id="{{ $id }}-t" name="to_branch_id"><option value="">Main store</option>@foreach($branches as $b)<option value="{{ $b->id }}" @selected((int) $o('to_branch_id') === $b->id)>{{ $b->name }}</option>@endforeach</select></div>@endif
    @if(in_array($type, ['issued', 'returned'], true))<div class="form-group"><label for="{{ $id }}-p">{{ $type === 'issued' ? 'Issued to *' : 'Returned by' }}</label><select id="{{ $id }}-p" name="issued_to_user_id" @required($type === 'issued')><option value="">Choose...</option>@foreach($staff as $s)<option value="{{ $s->id }}" @selected((int) $o('issued_to_user_id') === $s->id)>{{ $s->name }}</option>@endforeach</select></div>@endif
    @if($type === 'received')
    <div class="form-group"><label for="{{ $id }}-s">Supplier</label><select id="{{ $id }}-s" name="supplier_id"><option value="">Not listed</option>@foreach($suppliers as $s)<option value="{{ $s->id }}" @selected((int) $o('supplier_id') === $s->id)>{{ $s->name }}</option>@endforeach</select></div>
    <div class="form-group"><label for="{{ $id }}-c">Cost of one (UGX)</label><input id="{{ $id }}-c" type="number" min="0" step="0.01" name="unit_cost" value="{{ $o('unit_cost') }}"></div>
    @endif
    @if($type !== 'counted')<div class="form-group"><label for="{{ $id }}-r">Reference</label><input id="{{ $id }}-r" name="reference" value="{{ $o('reference') }}" maxlength="100" placeholder="{{ $type === 'received' ? 'Delivery note or order number' : 'Voucher or request number' }}"></div>@endif
    <div class="form-group full"><label for="{{ $id }}-n">{{ $type === 'counted' ? 'Why it differs *' : 'Note' }}</label><textarea id="{{ $id }}-n" name="note" rows="2" maxlength="1000" @required($type === 'counted')>{{ $o('note') }}</textarea></div>
</div></div>
<div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Cancel</button><button class="btn btn-primary">Save</button></div>
</form></div></div>
@endforeach
@endif
@foreach($movements as $m)
@continue(! $m->reversible() || isset($reversed[$m->id]))
@php $id = 'reverse-'.$m->id; $again = $errors->any() && old('_modal') === $id; @endphp
<div class="eh-modal" id="{{ $id }}" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="{{ $id }}-h" @if($again) data-modal-autoopen @endif><div class="eh-modal-dialog">
<div class="eh-modal-header"><div><h2 id="{{ $id }}-h">Reverse this movement</h2><p>{{ StockMovement::TYPES[$m->type] ?? $m->type }} of {{ StockItem::quantity(abs((float) $m->quantity)) }} {{ $item->unit }} on {{ $m->moved_on->format('d M Y') }}</p></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>
<form method="POST" action="{{ route('admin.stock.reverse', $m) }}">@csrf<input type="hidden" name="_modal" value="{{ $id }}"><div class="eh-modal-body">@if($again)<div class="icm-notice" role="alert"><span>{{ $errors->first() }}</span></div>@endif
<div class="form-group"><label for="{{ $id }}-n">What was wrong *</label><textarea id="{{ $id }}-n" name="note" rows="3" maxlength="1000" required>{{ $again ? old('note') : '' }}</textarea></div></div>
<div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Cancel</button><button class="btn btn-primary">Reverse</button></div></form></div></div>
@endforeach
@endif
@include('admin.operations._style')
@endsection
