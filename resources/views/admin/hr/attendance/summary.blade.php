@extends('layouts.admin')
@section('title','Attendance summary | ElevateHer360 Administration')
@section('content')
@php
    $percent = fn ($f) => $f['percent'] === null ? '-' : $f['percent'].'%';
    $days = fn ($n) => number_format($n).' '.($n === 1 ? 'day' : 'days');
    $goal = rtrim(rtrim(number_format($target, 2, '.', ''), '0'), '.');
    $people = $summary['people'];
    $unmatched = $people->whereNull('employee_id')->count();
    $length = $daily ? round($daily / 60, 2).' hours' : 'the daily hours';
    $clock = fn (int $m) => $m ? sprintf('%d:%02d', intdiv($m, 60), $m % 60) : '-';
    $names = ['complete' => 'Attended, '.$length.' or more', 'short' => 'Attended, under '.$length, 'missing' => 'Attended, a clock time missing', 'absent' => 'Absent', 'leave' => 'On approved leave'];
    $whole = array_sum($summary['parts']);
    // Slices start at the top and go clockwise.
    $slices = [];
    $angle = 0;
    foreach ($whole ? array_filter($summary['parts']) : [] as $part => $n) {
        $next = $angle + $n / $whole * 2 * M_PI;
        $at = fn ($a) => sprintf('%.3F %.3F', 100 + 96 * sin($a), 100 - 96 * cos($a));
        $slices[$part] = $n === $whole ? null : 'M100 100L'.$at($angle).'A96 96 0 '.($next - $angle > M_PI ? 1 : 0).' 1 '.$at($next).'Z';
        $angle = $next;
    }
    $columns = [
        ['Attendance by week', 'Share of working days attended, '.($search !== '' ? 'of the staff found' : 'everyone together'), collect($all)->map(fn ($f, $key) => [$weeks[$key]['label'], \Carbon\Carbon::parse($key)->format('d M'), $f, $weeks[$key]['part'] ? ' Part of the week only.' : ''])->values()],
        ['Attendance by day of the week', 'Which days people come in most', collect($summary['weekdays'])->map(fn ($f, $n) => [['Mondays', 'Tuesdays', 'Wednesdays', 'Thursdays', 'Fridays'][$n], ['Mon', 'Tue', 'Wed', 'Thu', 'Fri'][$n], $f, ''])],
    ];
@endphp
<style>
.as-viz{--as-complete:#2a78d6;--as-short:#00b894;--as-missing:#eda100;--as-absent:#e34948;--as-leave:#4a3aa7}
.as-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px;margin-bottom:16px}.as-wide{grid-column:1/-1}.as-grid h2{font-size:1.15rem;margin:0}
.as-pie{display:flex;align-items:center;gap:28px;flex-wrap:wrap;margin-top:14px}.as-pie svg{width:210px;height:210px;flex:0 0 auto}
.as-pie path,.as-pie circle{stroke:#fff;stroke-width:2;outline:none}.as-pie path:hover,.as-pie path:focus-visible{filter:brightness(1.12)}
.as-legend{list-style:none;margin:0;padding:0;display:grid;gap:10px;flex:1 1 260px;max-width:460px;font-size:.85rem;color:#52514e}
.as-legend li{display:grid;grid-template-columns:12px 1fr auto 46px;gap:10px;align-items:center}.as-legend i{width:12px;height:12px;border-radius:3px}.as-legend strong{color:#0b0b0b;text-align:right}
.as-plot{position:relative;height:190px;margin:26px 0 0 34px;border-bottom:1px solid #c3c2b7}
.as-plot>span{position:absolute;left:0;right:0;border-top:1px solid #e1e0d9}.as-plot>span b{position:absolute;right:100%;margin-right:6px;transform:translateY(-50%);font-size:.68rem;font-weight:400;color:#6b6a65}
.as-plot>.as-goal{border-top:1.5px dashed #52514e;z-index:1;pointer-events:none}
.as-cols{position:absolute;inset:0;display:flex}.as-col{flex:1 1 0;min-width:0;display:flex;flex-direction:column;align-items:center;justify-content:flex-end;outline:none}
.as-col i{display:block;flex:0 0 auto;width:min(24px,60%);background:var(--as-complete);border-radius:4px 4px 0 0}.as-col:hover i,.as-col:focus-visible i{filter:brightness(1.12)}
.as-col b{font-size:.72rem;color:#0b0b0b;font-weight:600;background:#fff;padding:0 2px;position:relative;z-index:2}
.as-names{display:flex;margin:6px 0 0 34px;font-size:.7rem;color:#52514e;text-align:center}.as-names span{flex:1 1 0;min-width:0}
.as-key{font-size:.72rem;color:#52514e;margin:10px 0 0;display:flex;align-items:center;gap:6px}.as-key i{width:20px;border-top:1.5px dashed #52514e}
.as-track{position:relative;display:block;width:100%;min-width:130px;height:16px;border-left:1px solid #c3c2b7}.as-track i{display:block;height:100%;background:var(--as-complete);border-radius:0 4px 4px 0}
.as-track em{position:absolute;top:-4px;bottom:-4px;border-left:1.5px dashed #52514e}
.as-person{display:grid;grid-template-columns:minmax(130px,1fr) 58px;gap:10px;align-items:center;outline:none}.as-person strong{text-align:right}
#as-tip{position:fixed;z-index:60;pointer-events:none;background:#0b0b0b;color:#fff;font-size:.75rem;padding:6px 9px;border-radius:6px;max-width:260px}
@media(max-width:900px){.as-grid{grid-template-columns:minmax(0,1fr)}}
</style>
<div class="admin-page-header"><div><span class="admin-eyebrow">Staff Attendance</span><h1>Summary</h1><p>{{ $period }}. Whole weeks, Monday to Friday, from the clock files.</p></div>
<div class="admin-page-actions"><x-export-buttons /></div></div>
@include('admin.hr.attendance._nav')
<form method="GET" class="admin-toolbar" data-auto-filter>
@include('admin.hr.attendance._search')
<input type="month" name="month" value="{{ $month->format('Y-m') }}" max="{{ now()->format('Y-m') }}" aria-label="Month"><select name="months" aria-label="Period"><option value="1">This month only</option><option value="3" @selected($months === 3)>Three months up to this one</option></select><button class="btn btn-primary btn-sm">Show</button><a href="{{ url()->current() }}" class="btn btn-outline btn-sm">Reset</a></form>
@if($search !== '' && $people->isNotEmpty())<p class="form-hint">The figures and charts are only of the {{ $people->count() }} staff found for "{{ $search }}".</p>@endif
@if($people->isEmpty())
<div class="admin-panel"><div class="admin-empty">@if($search !== '') No staff found for "{{ $search }}" in this period. @else Nobody clocked in this period. <a href="{{ route('admin.hr.attendance.imports') }}">Upload a clock file</a> or choose another month. @endif</div></div>
@else
@if($unmatched)<div class="alert alert-warning" role="status">{{ $unmatched }} of {{ $people->count() }} people on the device are not matched to a staff member yet, so their approved leave cannot be taken into account. <a href="{{ route('admin.hr.attendance.numbers') }}">Match them now</a>.</div>@endif
<div class="admin-stats-grid compact">@foreach([['Attendance', 'fa-percent', $percent($total)], ['Days attended', 'fa-calendar-check', number_format($total['attended']).' of '.number_format($total['counted'])], ['Below the '.$goal.'% target', 'fa-arrow-trend-down', $summary['below'].' of '.$people->count().' people'], ['Days under '.$length, 'fa-hourglass-half', number_format($total['short'])], ['Extra hours', 'fa-business-time', $clock($total['extra'])], ['Days missing a clock time', 'fa-triangle-exclamation', number_format($summary['parts']['missing'])]] as [$label, $icon, $n])<div class="admin-stat" data-no-link><span class="admin-stat-icon"><i class="fas {{ $icon }}" aria-hidden="true"></i></span><div><small>{{ $label }}</small><strong>{{ $n }}</strong></div></div>@endforeach</div>
<div class="as-viz">
<div class="as-grid">
<figure class="admin-panel as-wide" style="margin:0"><figcaption><h2>What happened to the working days</h2><p class="form-hint">{{ $days($whole) }} of {{ $search !== '' ? 'the staff found' : 'everyone together' }}. Public holidays are left out.</p></figcaption>
@if($whole)<div class="as-pie"><svg viewBox="0 0 200 200" role="img" aria-label="{{ collect($summary['parts'])->map(fn ($n, $part) => $names[$part].' '.round($n * 100 / $whole).'%')->implode(', ') }}">
@foreach($slices as $part => $d)@php $tip = $names[$part].': '.$days($summary['parts'][$part]).', '.round($summary['parts'][$part] * 100 / $whole).'%'; @endphp
@if($d)<path d="{{ $d }}" fill="var(--as-{{ $part }})" tabindex="0" data-tip="{{ $tip }}"></path>@else<circle cx="100" cy="100" r="96" fill="var(--as-{{ $part }})" tabindex="0" data-tip="{{ $tip }}"></circle>@endif
@endforeach</svg>
<ul class="as-legend">@foreach($summary['parts'] as $part => $n)<li><i style="background:var(--as-{{ $part }})"></i><span>{{ $names[$part] }}</span><span>{{ $days($n) }}</span><strong>{{ round($n * 100 / $whole) }}%</strong></li>@endforeach</ul></div>@endif</figure>
@foreach($columns as [$title, $hint, $bars])
<figure class="admin-panel" style="margin:0"><figcaption><h2>{{ $title }}</h2><p class="form-hint">{{ $hint }}</p></figcaption>
<div class="as-plot">@foreach([0, 50, 100] as $tick)<span style="bottom:{{ $tick }}%;{{ $tick ? '' : 'border:0' }}"><b>{{ $tick }}%</b></span>@endforeach<span class="as-goal" style="bottom:{{ min(100, $target) }}%"></span>
<div class="as-cols">@foreach($bars as [$long, $short, $f, $note])<div class="as-col" tabindex="0" data-tip="{{ $long }}: {{ $f['percent'] === null ? 'no working days counted' : $percent($f).', '.number_format($f['attended']).' of '.$days($f['counted']).'.' }}{{ $note }}"><b>{{ $percent($f) }}</b><i style="height:{{ (int) $f['percent'] }}%"></i></div>@endforeach</div></div>
<div class="as-names" aria-hidden="true">@foreach($bars as [$long, $short])<span>{{ $short }}</span>@endforeach</div>
<p class="as-key"><i></i> Target {{ $goal }}%</p></figure>
@endforeach
</div>
<div class="admin-panel"><div class="admin-panel-head"><div><h2>Attendance by person</h2><p>The dashed line is the {{ $goal }}% target.</p></div><a class="btn btn-outline btn-sm" href="{{ route('admin.hr.attendance.weekly', ['month' => $month->format('Y-m')] + array_filter(['search' => $search])) }}">See each week</a></div>
<div class="admin-table-wrap"><table class="admin-table"><thead><tr><th class="row-no">No.</th><th>Staff member</th><th>Attended</th><th>Under {{ $length }}</th><th>Missing a clock time</th><th>Absent</th><th>On leave</th><th>Extra hours</th><th style="width:26%">Attendance</th></tr></thead><tbody>
@foreach($people as $n => $p)<tr><td>{{ $n + 1 }}</td><td><strong>{{ $p['name'] }}</strong>@if(! $p['employee_id'])<small class="admin-cell-hint">Name on the device, not matched yet</small>@endif</td><td>{{ $p['attended'] }} of {{ $p['counted'] }}</td><td>{{ $p['parts']['short'] }}</td><td>{{ $p['parts']['missing'] }}</td><td>{{ $p['parts']['absent'] }}</td><td>{{ $p['parts']['leave'] }}</td><td>{{ $clock($p['extra']) }}</td>
<td><div class="as-person" tabindex="0" data-tip="{{ $p['name'] }}: {{ $p['attended'] }} of {{ $days($p['counted']) }}{{ $p['below'] ? ', below the target' : '' }}"><span class="as-track"><i style="width:{{ (int) $p['percent'] }}%"></i><em style="left:{{ min(100, $target) }}%"></em></span><strong>{{ $p['percent'] === null && $p['leave'] ? 'On leave' : $percent($p) }}</strong></div></td></tr>@endforeach
</tbody></table></div>
<p class="form-hint">A day counts as attended when the person clocked in or out. Days under {{ $length }} count here, but not in Reports. Lunch is taken off the hours. Extra hours are added up day by day and do not make up for a short day. Approved leave and public holidays are left out of the percentage, and staff on leave are listed even if they did not clock in. Final results, with corrections, are in <a href="{{ route('admin.hr.attendance.index') }}">Reports</a>.</p></div>
</div>
<div id="as-tip" role="status" hidden></div>
<script>
(function () {
    var tip = document.getElementById('as-tip');
    function show(el, x, y) {
        tip.textContent = el.getAttribute('data-tip');
        tip.hidden = false;
        tip.style.left = Math.max(8, Math.min(x + 12, window.innerWidth - tip.offsetWidth - 8)) + 'px';
        tip.style.top = Math.max(8, y - tip.offsetHeight - 12) + 'px';
    }
    document.querySelectorAll('.as-viz [data-tip]').forEach(function (el) {
        el.addEventListener('pointermove', function (e) { show(el, e.clientX, e.clientY); });
        el.addEventListener('pointerleave', function () { tip.hidden = true; });
        el.addEventListener('focus', function () { var r = el.getBoundingClientRect(); show(el, r.left + r.width / 2, r.top + 12); });
        el.addEventListener('blur', function () { tip.hidden = true; });
    });
})();
</script>
@endif
@endsection
