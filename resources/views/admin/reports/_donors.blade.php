{{-- Donor reporting: what each funding source pays for (App\Services\Dashboard\DonorReportService). --}}
@php
    $n = fn ($v) => number_format((float) $v);
@endphp
<style>
.dr .num{text-align:right;white-space:nowrap}
.dr-more{display:flex;flex-wrap:wrap;gap:8px 18px;align-items:center;margin-top:14px}
.dr-more ul{display:flex;flex-wrap:wrap;gap:6px 14px;list-style:none;margin:0;padding:0}
</style>
<section class="admin-panel executive-section dr" id="donors">
    <div class="admin-panel-head">
        <div><h2>Donor reporting</h2><p>What each donor pays for{{ $donorMoney ? ', and how much of the money is spent' : '' }}.</p></div>
        <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center">
            @if($donorMoney)
            <form method="GET" action="#donors"><select name="year" aria-label="Payments in year" onchange="this.form.submit()">@foreach($donorYears as $y)<option value="{{ $y }}" @selected($y === $donorYear)>{{ $y }}</option>@endforeach</select><noscript><button class="btn btn-primary btn-sm">Show</button></noscript></form>
            @endif
            <x-export-buttons :params="['year' => $donorYear]" />
        </div>
    </div>
    <div class="admin-table-wrap"><table class="admin-table">
        <thead><tr><th>Donor</th><th class="num">Activities</th><th class="num">Completed</th><th class="num">Late</th><th class="num">Assets</th>
            @if($donorMoney)<th class="num">Budget</th><th class="num">Paid to date</th><th class="num">Paid in {{ $donorYear }}</th><th class="num">Committed</th><th class="num">Available</th><th class="num">Used</th>@endif</tr></thead>
        <tbody>
        @forelse($donors as $d)
            @foreach(($donorMoney && $d['money']) ? $d['money'] : ['' => null] as $currency => $m)
            <tr>
                @if($loop->first)
                <td><strong>{{ $d['donor'] }}</strong>@if($d['code'])<small class="admin-cell-hint">{{ $d['code'] }}</small>@endif
                    @if($donorMoney && $d['report'])<small class="admin-cell-hint"><a href="{{ route('admin.finance.reports.budget-vs-actual', ['funding_source' => $d['donor']]) }}">Budget vs actual</a></small>@endif</td>
                <td class="num">{{ $n($d['activities']) }}</td><td class="num">{{ $n($d['completed']) }}</td><td class="num">{{ $n($d['late']) }}</td><td class="num">{{ $n($d['assets']) }}</td>
                @else
                <td><small class="admin-cell-hint">{{ $d['donor'] }}, {{ $currency }}</small></td><td></td><td></td><td></td><td></td>
                @endif
                @if($donorMoney)
                    @if($m)
                    <td class="num">{{ $currency }} {{ $n($m['budget']) }}</td><td class="num">{{ $n($m['paid']) }}</td><td class="num">{{ $n($m['year']) }}</td><td class="num">{{ $n($m['committed']) }}</td>
                    <td class="num" @if($m['available'] < 0) style="color:#b42318;font-weight:700" @endif>{{ $n($m['available']) }}</td><td class="num">{{ $m['used'] === null ? '-' : $m['used'].'%' }}</td>
                    @else
                    <td class="num">No budget lines</td>@for($i = 0; $i < 5; $i++)<td class="num">-</td>@endfor
                    @endif
                @endif
            </tr>
            @endforeach
        @empty
            <tr><td colspan="{{ $donorMoney ? 11 : 5 }}"><div class="admin-empty">No donors yet. Add them under Funding sources, then choose one on each activity or budget line.</div></td></tr>
        @endforelse
        </tbody>
    </table></div>
    <p class="form-hint">@if($donorMoney)Committed is approved spending not yet paid. @endif An activity with several donors is counted for each of them.</p>
    <div class="dr-more">
        <strong>Reports to send</strong>
        @if($donorReports->isNotEmpty())<ul>@foreach($donorReports as $report)<li><a href="{{ route('admin.meal.reports.show', $report) }}">{{ $report->title }}</a></li>@endforeach</ul>@else<span class="admin-cell-hint">No approved quarterly or annual report yet.</span>@endif
        <a class="btn btn-outline btn-sm" href="{{ route('admin.meal.reports.index') }}">All reports</a>
        <a class="btn btn-outline btn-sm" href="{{ route('admin.meal.stories.index') }}">{{ $donorStories }} {{ Str::plural('story', $donorStories) }} cleared for donors</a>
    </div>
</section>
