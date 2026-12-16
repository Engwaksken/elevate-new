{{-- Stats and tables of a finance report. Expects $report (see App\Services\Finance\MonthlyReports). --}}
@php $cell = fn ($v) => \App\Support\ReportFile::cell($v); @endphp
<style>.fin-report{margin-bottom:18px}.fin-report .num{text-align:right;white-space:nowrap}.fin-report tfoot td{font-weight:600;background:#f9fafb}.fin-report .neg{color:#b42318}</style>
<div class="admin-stats-grid compact">
    @foreach($report['stats'] as $label => $value)
        <div class="admin-stat" data-no-link><div><small>{{ $label }}</small><strong title="{{ $cell($value) }}">{{ is_float($value) ? \App\Support\FinanceAccess::compact($value) : $cell($value) }}</strong></div></div>
    @endforeach
</div>
@foreach($report['sections'] as $section)
<section class="admin-panel fin-report">
    <div class="admin-panel-head"><div><h2>{{ $section['title'] }}</h2>@if($section['note'])<p>{{ $section['note'] }}</p>@endif</div></div>
    <div class="admin-table-wrap"><table class="admin-table">
        <thead><tr>@foreach($section['columns'] as $label => $number)<th class="{{ $number ? 'num' : '' }}">{{ $label }}</th>@endforeach</tr></thead>
        <tbody>
        @forelse($section['rows'] as $row)
            <tr>@foreach(array_values($section['columns']) as $i => $number)<td class="{{ $number ? 'num' : '' }} {{ is_float($row[$i]) && $row[$i] < 0 ? 'neg' : '' }}">{{ $cell($row[$i]) }}</td>@endforeach</tr>
        @empty
            <tr><td colspan="{{ count($section['columns']) }}"><div class="admin-empty">Nothing to show.</div></td></tr>
        @endforelse
        </tbody>
        @if($section['total'] && $section['rows'])
        <tfoot><tr>@foreach(array_values($section['columns']) as $i => $number)<td class="{{ $number ? 'num' : '' }}">{{ $cell($section['total'][$i]) }}</td>@endforeach</tr></tfoot>
        @endif
    </table></div>
</section>
@endforeach
@if(! empty($report['note']))<p class="form-hint">{{ $report['note'] }}</p>@endif
