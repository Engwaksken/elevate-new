<!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><title>Budget vs actual</title>
<style>
@page{margin:26px 30px}
body{font-family:DejaVu Sans,sans-serif;font-size:8.5px;color:#1d2939}
h1{font-size:15px;margin:0;color:#7a0000}
table.r{width:100%;border-collapse:collapse;margin-top:8px}
table.r th,table.r td{border:1px solid #d0d5dd;padding:3px 5px;vertical-align:top}
table.r th{background:#f2f4f7;text-align:left}
.num{text-align:right;white-space:nowrap}
tr.act td{font-weight:bold;background:#f9fafb}
tr.line td.first{padding-left:14px}
.neg{color:#b42318}
.muted{color:#667085}
</style></head>
<body>
@php $fmt = fn ($n) => number_format((float) $n, 0); @endphp
@include('finance.documents.letterhead', ['compact' => true])
<h1>Budget vs actual by activity</h1>
<p class="muted">Generated {{ now()->format('d M Y H:i') }} by {{ auth()->user()?->name }}@if($filterLabels) · {{ implode(' · ', $filterLabels) }}@endif</p>
<table class="r">
    <thead><tr><th>Activity / budget line</th><th>Cur.</th><th class="num">Budget</th><th class="num">Actual (paid)</th><th class="num">Approved, unpaid</th><th class="num">Committed</th><th class="num">Variance</th><th class="num">Burn</th><th class="num">Available</th></tr></thead>
    <tbody>
    @foreach($activities as $row)
        <tr class="act"><td>{{ $row['activity']->activity_code ? $row['activity']->activity_code.' · ' : '' }}{{ $row['activity']->title }}</td><td>{{ $row['currency'] }}</td><td class="num">{{ $fmt($row['budget']) }}</td><td class="num">{{ $fmt($row['actual']) }}</td><td class="num">{{ $fmt($row['pending']) }}</td><td class="num">{{ $fmt($row['committed']) }}</td><td class="num {{ $row['variance'] < 0 ? 'neg' : '' }}">{{ $fmt($row['variance']) }}</td><td class="num">{{ $row['burn'] === null ? '-' : $row['burn'].'%' }}</td><td class="num {{ $row['available'] < 0 ? 'neg' : '' }}">{{ $fmt($row['available']) }}</td></tr>
        @foreach($row['lines'] as $l)
            <tr class="line"><td class="first">{{ $l['line']->label() }}</td><td>{{ $l['line']->currency }}</td><td class="num">{{ $fmt($l['budget']) }}</td><td class="num">{{ $fmt($l['actual']) }}</td><td class="num">{{ $fmt($l['pending']) }}</td><td class="num">{{ $fmt($l['committed']) }}</td><td class="num {{ $l['variance'] < 0 ? 'neg' : '' }}">{{ $fmt($l['variance']) }}</td><td class="num">{{ $l['burn'] === null ? '-' : $l['burn'].'%' }}</td><td class="num {{ $l['available'] < 0 ? 'neg' : '' }}">{{ $fmt($l['available']) }}</td></tr>
        @endforeach
    @endforeach
    <tr class="act"><td>Total</td><td>{{ implode('/', $totals['currencies']) }}</td><td class="num">{{ $fmt($totals['budget']) }}</td><td class="num">{{ $fmt($totals['actual']) }}</td><td class="num">{{ $fmt($totals['pending']) }}</td><td class="num">{{ $fmt($totals['committed']) }}</td><td class="num">{{ $fmt($totals['variance']) }}</td><td class="num">{{ $totals['burn'] === null ? '-' : $totals['burn'].'%' }}</td><td class="num">{{ $fmt($totals['available']) }}</td></tr>
    </tbody>
</table>
<p class="muted">Actual = paid vouchers{{ ($from || $to) ? ' in the period' : '' }}. Approved, unpaid = approved vouchers awaiting payment. Committed = approved requisitions and purchases without a voucher. Variance = budget − actual. Available = budget − committed − approved − paid (all time).</p>
</body></html>
