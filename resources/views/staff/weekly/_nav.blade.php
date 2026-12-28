@include('admin.planning._style')
<style>.eh-admin-content>.admin-panel,.eh-admin-content>form>.admin-panel{margin-bottom:18px}.eh-admin-content .admin-panel>h2{margin-bottom:12px}.wr-item{padding:14px;border:1px solid #e4e7ec;border-radius:10px;margin-bottom:12px;background:#fff}.wr-item[data-out]{opacity:.55}.wr-week{display:flex;flex-wrap:wrap;gap:8px;align-items:center;justify-content:space-between}</style>
@php $tabs = array_filter(['index' => ['My report', 'fa-file-pen'], 'team' => $reviews ? ['To review', 'fa-user-check'] : null, 'status' => $seesStatus ? ['Submission status', 'fa-list-check'] : null]); @endphp
@if(count($tabs) > 1)<nav class="admin-tab-nav" aria-label="Weekly reports">@foreach($tabs as $tab => [$label, $icon])@php $current = request()->routeIs('staff.weekly.'.$tab); @endphp
<a href="{{ route('staff.weekly.'.$tab, ['week' => $monday->toDateString()]) }}" class="admin-tab-button {{ $current ? 'active' : '' }}" @if($current) aria-current="page" @endif style="text-decoration:none;display:inline-flex;align-items:center;gap:6px;white-space:nowrap"><i class="fas {{ $icon }}" aria-hidden="true"></i> {{ $label }}</a>@endforeach</nav>@endif
<div class="admin-panel"><div class="wr-week"><strong>Week of {{ $monday->format('d M') }} to {{ $monday->copy()->addDays(6)->format('d M Y') }}</strong><div class="pl-actions">
@php $here = request()->route()->getName(); @endphp
<a class="btn btn-outline btn-sm" href="{{ route($here, ['week' => $monday->copy()->subWeek()->toDateString()]) }}">Previous week</a>
@unless($monday->isSameDay(\App\Services\WeeklyReportService::monday(null)))<a class="btn btn-outline btn-sm" href="{{ route($here) }}">This week</a>@endunless
<a class="btn btn-outline btn-sm" href="{{ route($here, ['week' => $monday->copy()->addWeek()->toDateString()]) }}">Next week</a></div></div>@isset($slot){{ $slot }}@endisset</div>
