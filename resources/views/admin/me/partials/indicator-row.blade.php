{{-- One indicator: baseline, target, latest verified actual and achievement. Expects $i (MealDashboardService::indicatorProgress row). --}}
@php
    $n = fn ($v) => $v === null ? '—' : rtrim(rtrim(number_format((float) $v, 2), '0'), '.');
    $p = $i['percent'];
    $t = $p === null ? 'none' : ($p >= 75 ? 'good' : ($p >= 40 ? 'mid' : 'low'));
@endphp
<div class="meal-ind">
    <div><strong>{{ $i['name'] }}</strong>@if($i['code'])<br><small class="meal-muted">{{ $i['code'] }}@if($i['unit']) · {{ $i['unit'] }}@endif</small>@endif</div>
    <div><small class="meal-muted">Baseline</small><br>{{ $n($i['baseline']) }}</div>
    <div><small class="meal-muted">Target</small><br>{{ $n($i['target']) }}</div>
    <div><small class="meal-muted">Actual</small><br>{{ $n($i['actual']) }}</div>
    <div><div class="meal-bar {{ $t }}"><i style="width:{{ min(100, (float) $p) }}%"></i></div><small>{{ $p === null ? 'No data yet' : rtrim(rtrim(number_format($p, 1), '0'), '.').'% achieved' }}</small></div>
</div>
