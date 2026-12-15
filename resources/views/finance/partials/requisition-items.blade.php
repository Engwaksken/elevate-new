{{-- Read-only requisition line items. Expects $requisition. --}}
<table class="admin-table" style="margin:6px 0"><thead><tr><th>Item</th><th>Qty</th><th>Unit cost</th><th>Amount</th></tr></thead><tbody>
    @foreach($requisition->items as $item)<tr><td>{{ $item->description }}</td><td>{{ (float) $item->quantity }}</td><td>{{ number_format((float) $item->unit_cost, 2) }}</td><td>{{ number_format((float) $item->amount, 2) }}</td></tr>@endforeach
</tbody></table>
