@extends(auth()->user()->isStaff() ? 'layouts.admin' : 'layouts.app')
@section('title', 'Calendar | ElevateHer360')
@section('content')
@include('calendar.partials.styles')
<div class="admin-page-header"><div><span class="admin-eyebrow">Schedule</span><h1>Calendar</h1><p>{{ auth()->user()->isStaff() ? 'Course timetables and platform activities across all courses.' : 'Timetable sessions for your enrolled courses and other available activities.' }} Times shown in {{ $zone }}.</p></div></div>
<div class="admin-stats-grid compact">
    <x-stat-card label="Activities" :value="$stats['total']" icon="fa-calendar-days" :hint="'In '.$start->format('F Y')" data-no-link />
    <x-stat-card label="Still to come" :value="$stats['upcoming']" icon="fa-hourglass-half" :hint="$stats['today'].' today'" data-no-link />
    <x-stat-card label="Course sessions" :value="$stats['sessions']" icon="fa-graduation-cap" data-no-link />
    <x-stat-card label="Events and other" :value="$stats['other']" icon="fa-people-group" :hint="$stats['cancelled'] ? $stats['cancelled'].' cancelled' : null" data-no-link />
</div>
<div class="admin-panel"><form method="GET" class="schedule-toolbar" data-auto-filter>
<a class="cal-step" href="{{ route('calendar.index', array_merge(request()->except(['month','page']), ['month'=>$start->subMonth()->format('Y-m')])) }}" title="Previous month" aria-label="Previous month"><i class="fas fa-chevron-left" aria-hidden="true"></i></a>
<input type="month" name="month" value="{{ $start->format('Y-m') }}" aria-label="Month">
<select name="event_type" aria-label="Activity type"><option value="">All activities</option><option value="course_timetable" @selected(request('event_type')==='course_timetable')>Course timetable</option>@foreach(array_merge(['event','workshop','training','mentorship','appointment','programme_activity','career_action'], auth()->user()->isStaff() ? ['staff_meeting'] : []) as $type)<option value="{{ $type }}" @selected(request('event_type')===$type)>{{ ucfirst(str_replace('_',' ',$type)) }}</option>@endforeach</select>
@if(request('programme_id'))<input type="hidden" name="programme_id" value="{{ request('programme_id') }}">@endif
<input type="hidden" name="view" value="{{ $activeView }}">
<a class="cal-step" href="{{ route('calendar.index', array_merge(request()->except(['month','page']), ['month'=>$start->addMonth()->format('Y-m')])) }}" title="Next month" aria-label="Next month"><i class="fas fa-chevron-right" aria-hidden="true"></i></a>
<button class="btn btn-primary btn-sm">Show</button>
</form></div>
<div class="calendar-view-tabs" role="tablist" aria-label="Calendar views">
    <button type="button" class="calendar-view-tab" id="calendarViewTab" role="tab" aria-controls="calendarViewPanel" aria-selected="{{ $activeView === 'calendar' ? 'true' : 'false' }}" tabindex="{{ $activeView === 'calendar' ? '0' : '-1' }}" data-calendar-tab="calendar">Calendar</button>
    <button type="button" class="calendar-view-tab" id="agendaViewTab" role="tab" aria-controls="agendaViewPanel" aria-selected="{{ $activeView === 'agenda' ? 'true' : 'false' }}" tabindex="{{ $activeView === 'agenda' ? '0' : '-1' }}" data-calendar-tab="agenda">Calendar agenda</button>
</div>
<section id="calendarViewPanel" role="tabpanel" aria-labelledby="calendarViewTab" data-calendar-panel="calendar" @if($activeView !== 'calendar') hidden @endif>
<div class="schedule-scroll"><div class="schedule-grid">
@foreach(['Mon','Tue','Wed','Thu','Fri','Sat','Sun'] as $day)<div class="schedule-weekday">{{ $day }}</div>@endforeach
@for($date=$gridStart; $date->lte($gridEnd); $date=$date->addDay())
<div class="schedule-day {{ $date->month !== $start->month ? 'outside' : '' }}"><strong>{{ $date->day }}</strong>
@foreach($days->get($date->format('Y-m-d'), collect()) as $entry)
<div class="schedule-item {{ $entry['status']==='cancelled' ? 'cancelled' : '' }}">
<strong>{{ $entry['starts_at']->format('H:i') }}@if($entry['ends_at']) - {{ $entry['ends_at']->format('H:i') }}@endif</strong>
@if(! empty($entry['locked']))<i class="fas fa-lock" aria-hidden="true"></i>@endif
@if($entry['url'])<a href="{{ $entry['url'] }}">{{ $entry['title'] }}</a>@else<span>{{ $entry['title'] }}</span>@endif
@if($entry['course_title'])<div>{{ $entry['course_title'] }}</div>@endif
@if($entry['status']==='cancelled')<span>Cancelled</span>@elseif($entry['status']==='draft')<span>Draft</span>@endif
</div>
@endforeach</div>@endfor
</div></div>
 </section>
<section id="agendaViewPanel" role="tabpanel" aria-labelledby="agendaViewTab" data-calendar-panel="agenda" @if($activeView !== 'agenda') hidden @endif>
<div class="admin-panel"><div class="admin-table-wrap"><table class="admin-table">
<thead><tr><th>Activity</th><th>When ({{ $zone }})</th><th>Venue</th><th>Status</th><th class="table-actions">Actions</th></tr></thead><tbody>
@forelse($events as $entry)<tr><td><strong>{{ $entry['title'] }}</strong>@if($entry['course_title'])<small class="admin-cell-hint">{{ $entry['course_title'] }}</small>@endif</td><td>{{ $entry['starts_at']->format('d M Y H:i') }}@if($entry['ends_at'])<small class="admin-cell-hint">to {{ $entry['ends_at']->format('d M Y H:i') }}</small>@endif</td><td>{{ $entry['venue'] ?: '-' }}</td><td><span class="status-chip {{ $entry['status'] }}">{{ ucfirst($entry['status']) }}</span></td><td class="table-actions"><div class="action-group">@if($entry['url'])<a class="btn btn-outline btn-sm" href="{{ $entry['url'] }}"><i class="fas fa-eye"></i> View</a>@endif @if($entry['meeting_link'])<a class="btn btn-outline btn-sm" href="{{ $entry['meeting_link'] }}" target="_blank" rel="noopener noreferrer"><i class="fas fa-video"></i> Online meeting</a>@endif</div></td></tr>
@empty<tr><td colspan="5"><div class="admin-empty">No activities for this month.</div></td></tr>@endforelse
</tbody></table></div><div class="admin-pagination">{{ $events->links() }}</div></div>
</section>
@endsection

@include('calendar.partials.view-tabs-script')
