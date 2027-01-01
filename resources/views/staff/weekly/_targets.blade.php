{{-- The person's KPI targets for the month of the report. Expects $targets, $friday. --}}
@php
    $n = fn ($v) => $v === null ? '-' : rtrim(rtrim(number_format((float) $v, 2), '0'), '.');
    $pair = fn ($p) => $p === null || ($p['target'] === null && $p['achieved'] === null) ? 'No target' : $n($p['achieved'] ?? 0).' of '.$n($p['target']);
@endphp
<p class="pl-text" style="margin:0 0 10px">{{ $friday->format('F Y') }}. Only results in accepted reports are counted here.</p>
<div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>KPI</th><th>This month</th><th>This quarter</th><th>Overall</th></tr></thead><tbody>
@foreach($targets as $row)@php $o = $row['overview']; @endphp
<tr><td><strong>{{ $row['kpi']->title }}</strong><small class="admin-cell-hint">{{ $row['kpi']->unit }}</small></td><td>{{ $pair($o['month']) }}</td><td>{{ $pair($o['quarter']) }}</td><td>{{ $n($o['achieved']) }} of {{ $n($o['target']) }}@if($o['percent'] !== null)<span class="pl-bar"><span style="width:{{ $o['percent'] }}%"></span></span>@endif</td></tr>@endforeach
</tbody></table></div>
