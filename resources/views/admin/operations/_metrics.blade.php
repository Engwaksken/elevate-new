{{-- KPI table: actual, target, difference, status. Optional $before (metrics of the previous quarter, by key) and $filtered. --}}
@php
    use App\Services\Operations\OperationsKpiService as Kpi;
    $before ??= null; $filtered ??= false;
    $looks = ['good' => ['On target', 'background:#dcfae6;color:#05603a'], 'bad' => ['Off target', 'background:#fee4e2;color:#b42318'], 'none' => ['No data', 'background:#f2f4f7;color:#475467'], 'info' => ['No target', 'background:#f2f4f7;color:#475467']];
@endphp
<div class="admin-table-wrap"><table class="admin-table">
<thead><tr><th>Measure</th><th>Actual</th><th>Target</th><th>Difference</th>@if($before !== null)<th>Quarter before</th>@endif<th>Status</th></tr></thead><tbody>
@foreach($metrics as $m)
@php [$text, $style] = $looks[Kpi::status($m)]; $gap = $m['value'] !== null && $m['target'] !== null ? round($m['value'] - $m['target'], 2) : null; @endphp
<tr>
    <td>@if($m['url'])<a href="{{ $m['url'] }}"><strong>{{ $m['label'] }}</strong></a>@else<strong>{{ $m['label'] }}</strong>@endif<small class="admin-cell-hint">{{ $m['detail'] }}{{ $m['live'] ? ' · as it stood when worked out' : '' }}{{ $filtered && ! $m['scoped'] ? ' · whole organisation' : '' }}</small></td>
    <td><strong>{{ Kpi::show($m) }}</strong></td>
    <td>{{ Kpi::show($m, 'target') }}</td>
    <td>{{ $gap === null ? '-' : ($gap > 0 ? '+' : '').$gap.($m['unit'] === '%' ? ' points' : '') }}</td>
    @if($before !== null)<td>{{ isset($before[$m['key']]) ? Kpi::show($before[$m['key']]) : '-' }}</td>@endif
    <td><span class="status-chip" style="{{ $style }}">{{ $text }}</span></td>
</tr>
@endforeach
</tbody></table></div>
