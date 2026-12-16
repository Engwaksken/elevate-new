<!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><title>{{ $voucher->voucher_number }}</title>
<style>
@page{margin:32px}
body{font-family:DejaVu Sans,sans-serif;font-size:10px;color:#1d2939}
h1{font-size:18px;margin:0;color:#7a0000}
table{width:100%;border-collapse:collapse;margin:8px 0}
th,td{border:1px solid #d0d5dd;padding:5px 6px;text-align:left;vertical-align:top}
th{background:#f2f4f7;width:24%}
.sig td{height:54px;vertical-align:bottom;text-align:center;border:0;border-top:1px solid #667085;width:33%}
.amount{font-size:14px;font-weight:bold}
.muted{color:#667085}
.stamp{float:right;border:2px solid #7a0000;color:#7a0000;padding:4px 10px;font-weight:bold;text-transform:uppercase}
</style></head>
<body>
<span class="stamp">{{ $voucher->status }}</span>
<p class="muted">{{ config('app.name', 'ElevateHer360') }}</p>
<h1>Payment voucher {{ $voucher->voucher_number }}</h1>
<table>
    <tr><th>Voucher date</th><td>{{ optional($voucher->voucher_date)->format('d M Y') }}</td><th>Payment method</th><td>{{ \App\Models\PaymentVoucher::METHODS[$voucher->payment_method] ?? $voucher->payment_method }}</td></tr>
    <tr><th>Pay to</th><td>{{ $voucher->payee_name }}</td><th>Payment reference</th><td>{{ $voucher->payment_reference ?: '-' }}</td></tr>
    <tr><th>Activity</th><td>{{ $voucher->budgetLine?->activity?->title ?? '-' }}</td><th>Budget line</th><td>{{ $voucher->budgetLine?->label() ?? '-' }}</td></tr>
    <tr><th>GL code</th><td colspan="3">{{ $voucher->gl_code ?: '-' }}</td></tr>
    <tr><th>Source</th><td colspan="3">{{ $voucher->requisition ? 'Requisition '.$voucher->requisition->requisition_number : ($voucher->purchaseOrder ? 'Purchase order '.$voucher->purchaseOrder->po_number : ($voucher->payrollRun ? 'Payroll '.$voucher->payrollRun->reference : 'Direct payment')) }}</td></tr>
    <tr><th>Description</th><td colspan="3">{{ $voucher->description }}</td></tr>
    <tr><th>Amount</th><td colspan="3" class="amount">{{ $voucher->currency }} {{ number_format((float) $voucher->amount, 2) }}</td></tr>
</table>
@if($voucher->requisition && $voucher->requisition->items->isNotEmpty())
<table><thead><tr><th>Item</th><th>Qty</th><th>Unit cost</th><th>Amount</th></tr></thead><tbody>
@foreach($voucher->requisition->items as $item)<tr><td>{{ $item->description }}</td><td>{{ (float) $item->quantity }}</td><td>{{ number_format((float) $item->unit_cost, 2) }}</td><td>{{ number_format((float) $item->amount, 2) }}</td></tr>@endforeach
</tbody></table>
@endif
@if($voucher->notes)<p><strong>Notes:</strong> {{ $voucher->notes }}</p>@endif
<table class="sig" style="margin-top:40px"><tr>
    <td>Prepared by<br><strong>{{ $voucher->preparer?->name }}</strong><br><span class="muted">{{ optional($voucher->created_at)->format('d M Y') }}</span></td>
    <td>Approved by<br><strong>{{ $voucher->approver?->name ?? '' }}</strong><br><span class="muted">{{ optional($voucher->approved_at)->format('d M Y') }}</span></td>
    <td>Received by (payee)<br><strong>&nbsp;</strong><br><span class="muted">Signature and date</span></td>
</tr></table>
@if($voucher->payer)<p class="muted">Paid by {{ $voucher->payer->name }} on {{ optional($voucher->paid_at)->format('d M Y') }}.</p>@endif
</body></html>
