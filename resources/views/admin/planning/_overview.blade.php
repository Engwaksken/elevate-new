{{-- Cards and tables of App\Services\Planning\PerformanceOverview. Expects $overview; optional $beforeCards (last quarter's, by key). --}}
@php
    use App\Services\Planning\PerformanceOverview;
    $beforeCards ??= collect();
    $tone = fn ($c) => in_array($c['key'], ['late', 'actions', 'risks'], true) ? ($c['value'] ? 'danger' : 'success') : null;
@endphp
<div class="admin-stats-grid">
@foreach($overview['cards'] as $c)<x-stat-card :label="$c['label']" :value="PerformanceOverview::show($c)" :icon="$c['icon']" :hint="$c['detail'].(isset($beforeCards[$c['key']]) ? ' · quarter before: '.PerformanceOverview::show($beforeCards[$c['key']]) : '')" :tone="$tone($c)" :href="$c['url'] ?? null" />@endforeach
</div>
@foreach($overview['sections'] as $s)
<section class="admin-panel executive-section po"><div class="admin-panel-head"><div><h2>{{ $s['title'] }}</h2>@if($s['note'])<p>{{ $s['note'] }}</p>@endif</div></div>
@if($s['rows'])<div class="admin-table-wrap"><table class="admin-table"><thead><tr>@foreach($s['columns'] as $label => $kind)<th class="{{ $kind === true ? 'num' : '' }}">{{ $label }}</th>@endforeach</tr></thead><tbody>
@foreach($s['rows'] as $at => $row)<tr>@foreach(array_values($s['columns']) as $i => $kind)
@php $cell = $row[$i]; @endphp
@if($kind === '%')<td>@if($cell === null)-@else{{ rtrim(rtrim(number_format((float) $cell, 1), '0'), '.') }}%<span class="pl-bar"><span style="width:{{ max(0, min(100, (float) $cell)) }}%"></span></span>@endif</td>
@elseif($i === 0)<td>@if($s['urls'][$at] ?? null)<a href="{{ $s['urls'][$at] }}"><strong>{{ $cell }}</strong></a>@else<strong>{{ $cell }}</strong>@endif</td>
@else<td class="{{ $kind ? 'num' : '' }}">{{ \App\Support\ReportFile::cell($cell) }}</td>@endif
@endforeach</tr>@endforeach
</tbody></table></div>@elseif(! $s['note'])<div class="admin-empty">Nothing to show yet.</div>@endif
</section>
@endforeach
@include('admin.planning._style')
<style>.po .num{text-align:right;white-space:nowrap}.po{margin-bottom:18px}</style>
