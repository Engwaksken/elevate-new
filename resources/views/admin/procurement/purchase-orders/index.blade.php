@extends('layouts.admin')
@section('title','Purchase Orders | ElevateHer360 Administration')
@section('content')
<div class="admin-page-header">
<div><span class="admin-eyebrow">Procurement</span><h1>Purchase Orders</h1><p>Create purchase orders from approved requests and record goods received.</p></div>
<div class="admin-page-actions"><x-export-buttons /><button type="button" class="btn btn-primary" data-modal-open="createPOModal"><i class="fas fa-plus"></i> New Purchase Order</button></div>
</div>

@include('admin.procurement.partials.nav')
<div class="admin-stats-grid compact">
<div class="admin-stat"><span class="admin-stat-icon"><i class="fas fa-file-invoice"></i></span><div><small>Total Orders</small><strong>{{ number_format($stats['total'] ?? 0) }}</strong></div></div>
<div class="admin-stat"><span class="admin-stat-icon"><i class="fas fa-paper-plane"></i></span><div><small>Issued</small><strong>{{ number_format($stats['issued'] ?? 0) }}</strong></div></div>
<div class="admin-stat"><span class="admin-stat-icon"><i class="fas fa-box-open"></i></span><div><small>Received</small><strong>{{ number_format($stats['received'] ?? 0) }}</strong></div></div>
<div class="admin-stat"><span class="admin-stat-icon"><i class="fas fa-coins"></i></span><div><small>Total Value</small><strong style="font-size:.8rem">{{ number_format((float)($stats['value'] ?? 0),0) }}</strong></div></div>
</div>

<div class="admin-panel">
<form method="GET" class="admin-toolbar" data-auto-filter>
<div class="search-box"><i class="fas fa-magnifying-glass"></i><input name="search" value="{{ request('search') }}" placeholder="Search PO number or supplier..."></div>
<select name="status"><option value="">All statuses</option>@foreach(['issued','partially_received','received','cancelled'] as $s)<option value="{{ $s }}" @selected(request('status')===$s)>{{ ucfirst(str_replace('_',' ',$s)) }}</option>@endforeach</select>
<select name="per_page">@foreach([10,20,25,50,100] as $n)<option value="{{ $n }}" @selected((int)request('per_page',20)===$n)>{{ $n }}/page</option>@endforeach</select>
<button class="btn btn-primary btn-sm">Apply</button><a href="{{ route('admin.procurement.purchase-orders.index') }}" class="btn btn-outline btn-sm">Reset</a>
</form>

<div class="admin-table-wrap"><table class="admin-table">
<thead><tr><th>PO</th><th>Supplier</th><th>Order Date</th><th>Expected</th><th>Total</th><th>Status</th><th class="table-actions">Actions</th></tr></thead>
<tbody>
@forelse($orders as $po)
<tr>
<td><strong>{{ $po->po_number }}</strong></td>
<td>{{ data_get($po,'supplier.name','-') }}</td>
<td>{{ optional($po->order_date)->format('d M Y') ?: '-' }}</td>
<td>{{ optional($po->expected_delivery_date)->format('d M Y') ?: '-' }}</td>
<td>{{ $po->currency }} {{ number_format((float)$po->total_amount,2) }}</td>
<td><span class="status-chip {{ $po->status }}">{{ ucfirst(str_replace('_',' ',$po->status)) }}</span><small class="admin-cell-hint">{{ $po->sent_at ? 'LPO sent '.$po->sent_at->format('d M Y') : 'LPO not sent' }}</small></td>
<td class="table-actions"><div class="action-group"><a class="btn-icon" href="{{ route('admin.procurement.purchase-orders.pdf', $po) }}" aria-label="Download LPO {{ $po->po_number }}" title="Download LPO"><i class="fas fa-file-pdf" aria-hidden="true"></i></a>
@if($canSend && ! in_array($po->status, ['draft', 'cancelled'], true))<button type="button" class="btn btn-outline btn-sm" data-modal-open="sendPO{{ $po->id }}"><i class="fas fa-paper-plane" aria-hidden="true"></i> Send LPO</button>@endif
@if(in_array($po->status,['issued','partially_received'],true))<button type="button" class="btn btn-outline btn-sm" data-modal-open="receivePO{{ $po->id }}"><i class="fas fa-box-open"></i> Receive</button>@endif</div></td>
</tr>
@if($po->items->count())
<tr><td colspan="7"><details><summary><strong>View PO items</strong></summary>
<div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Item</th><th>Specification</th><th>Qty</th><th>Unit Price</th><th>Total</th><th>Asset?</th></tr></thead><tbody>
@foreach($po->items as $item)
<tr><td>{{ $item->item_name }}</td><td>{{ $item->specification ?: '-' }}</td><td>{{ $item->quantity }}</td><td>{{ number_format((float)$item->unit_price,2) }}</td><td>{{ number_format((float)$item->line_total,2) }}</td><td>{{ $item->is_asset ? 'Yes' : 'No' }}</td></tr>
@endforeach
</tbody></table></div>
</details></td></tr>
@endif
@empty<tr><td colspan="7"><div class="admin-empty">No purchase orders found.</div></td></tr>@endforelse
</tbody></table></div>
<div class="admin-pagination">{{ $orders->links() }}</div>
</div>

<div class="eh-modal" id="createPOModal" aria-hidden="true"><div class="eh-modal-dialog">
<div class="eh-modal-header"><div><h2>New Purchase Order</h2><p>Create a PO from an approved procurement request.</p></div><button type="button" class="eh-modal-close" data-modal-close><i class="fas fa-xmark"></i></button></div>
<form method="POST" action="{{ route('admin.procurement.purchase-orders.store') }}">@csrf
<div class="eh-modal-body"><div class="modal-grid">
<div class="form-group full"><label>Purchase Request *</label><select name="purchase_request_id" required><option value="">Select approved request</option>@foreach($requests as $pr)<option value="{{ $pr->id }}">{{ $pr->request_number }} - {{ $pr->currency }} {{ number_format((float)$pr->estimated_total,0) }}</option>@endforeach</select></div>
<div class="form-group full"><label>Supplier *</label><select name="supplier_id" required><option value="">Select supplier</option>@foreach($suppliers as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach</select></div>
<div class="form-group"><label>Order Date *</label><input type="date" name="order_date" value="{{ now()->format('Y-m-d') }}" required></div>
<div class="form-group"><label>Expected Delivery</label><input type="date" name="expected_delivery_date"></div>
<div class="form-group"><label>Currency *</label><input name="currency" value="UGX" maxlength="3" required></div>
<div class="form-group"><label for="po-email">Supplier email</label><input id="po-email" type="email" name="supplier_email" maxlength="190" placeholder="Uses the saved email if blank"></div>
<div class="form-group full"><label class="modal-check"><input type="checkbox" name="send_to_supplier" value="1" checked> <span>Email the LPO to the supplier now</span></label></div>
</div></div>
<div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Cancel</button><button class="btn btn-primary">Create Purchase Order</button></div>
</form></div></div>

@foreach($orders as $po)
@if($canSend && ! in_array($po->status, ['draft', 'cancelled'], true))
<div class="eh-modal" id="sendPO{{ $po->id }}" aria-hidden="true"><div class="eh-modal-dialog eh-modal-sm">
<div class="eh-modal-header"><div><h2>Send LPO to supplier</h2><p>{{ $po->po_number }} · {{ $po->supplier?->name }}</p></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>
<form method="POST" action="{{ route('admin.procurement.purchase-orders.send', $po) }}">@csrf
<div class="eh-modal-body"><div class="form-group"><label for="send-email{{ $po->id }}">Supplier email *</label><input id="send-email{{ $po->id }}" type="email" name="supplier_email" value="{{ $po->sent_to ?: $po->supplier?->email }}" maxlength="190" required><small class="form-hint">The LPO is attached as a PDF. Replies come to your email. @if($po->sent_at) Last sent to {{ $po->sent_to }} on {{ $po->sent_at->format('d M Y H:i') }}. @endif</small></div></div>
<div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Cancel</button><button class="btn btn-primary">{{ $po->sent_at ? 'Send again' : 'Send LPO' }}</button></div>
</form></div></div>
@endif
@if(in_array($po->status,['issued','partially_received'],true))
<div class="eh-modal" id="receivePO{{ $po->id }}" aria-hidden="true"><div class="eh-modal-dialog eh-modal-lg">
<div class="eh-modal-header"><div><h2>Receive Goods</h2><p>{{ $po->po_number }}</p></div><button type="button" class="eh-modal-close" data-modal-close><i class="fas fa-xmark"></i></button></div>
<form method="POST" action="{{ route('admin.procurement.receipts.store',$po) }}">@csrf
<div class="eh-modal-body">
<div class="modal-grid">
<div class="form-group"><label>Received Date *</label><input type="date" name="received_date" value="{{ now()->format('Y-m-d') }}" required></div>
<div class="form-group"><label>Delivery Note Reference</label><input name="delivery_note_reference"></div>
<div class="form-group full"><label>Remarks</label><textarea name="remarks"></textarea></div>
</div>
<div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Item</th><th>Ordered</th><th>Received</th><th>Accepted</th><th>Rejected</th><th>Condition Notes</th></tr></thead><tbody>
@foreach($po->items as $i=>$item)
@php $left=max(0,round((float)$item->quantity-$item->accepted(),2)); @endphp
<tr>
<td>{{ $item->item_name }}<input type="hidden" name="items[{{ $i }}][purchase_order_item_id]" value="{{ $item->id }}"></td>
<td>{{ $item->quantity }}@if($item->accepted()>0)<small class="admin-cell-hint">{{ $item->accepted() }} accepted before</small>@endif</td>
<td><input type="number" step=".01" min="0" name="items[{{ $i }}][quantity_received]" value="{{ $left }}" required></td>
<td><input type="number" step=".01" min="0" name="items[{{ $i }}][quantity_accepted]" value="{{ $left }}" required></td>
<td><input type="number" step=".01" min="0" name="items[{{ $i }}][quantity_rejected]" value="0"></td>
<td><input name="items[{{ $i }}][condition_notes]"></td>
</tr>
@endforeach
</tbody></table></div>
</div>
<div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Cancel</button><button class="btn btn-primary"><i class="fas fa-check"></i> Confirm Receipt</button></div>
</form></div></div>
@endif
@endforeach
@endsection
