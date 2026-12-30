@extends('layouts.admin')

@section('title','Events Calendar | ElevateHer360')

@section('content')
@php
    $calendarStart = $start ?? now()->startOfMonth();
    $calendarEnd = $end ?? $calendarStart->copy()->endOfMonth();
    $calendarGridStart = $gridStart ?? $calendarStart->copy()->startOfWeek();
    $calendarGridEnd = $gridEnd ?? $calendarEnd->copy()->endOfWeek();
    $calendarEvents = collect($events ?? []);
@endphp

<div class="admin-page-header">
    <div>
        <span class="admin-eyebrow">Events</span>
        <h1>Events Calendar</h1>
        <p>Monthly view of events and course timetable sessions. Times shown in {{ config('app.timezone') }}.</p>
    </div>

    <div class="admin-page-actions">
        @if(Route::has('admin.events.index'))
            <a href="{{ route('admin.events.index') }}" class="btn btn-outline">
                <i class="fas fa-list"></i>
                Events List
            </a>
        @endif
    </div>
</div>

@include('calendar.partials.styles')
<div class="admin-stats-grid compact">
    <x-stat-card label="Events" :value="$stats['other']" icon="fa-calendar-days" :hint="'In '.$calendarStart->format('F Y')" data-no-link />
    <x-stat-card label="Course sessions" :value="$stats['sessions']" icon="fa-graduation-cap" data-no-link />
    <x-stat-card label="Still to come" :value="$stats['upcoming']" icon="fa-hourglass-half" :hint="$stats['today'].' today'" data-no-link />
    <x-stat-card label="Cancelled" :value="$stats['cancelled']" icon="fa-ban" data-no-link />
</div>
<div class="admin-panel"><form method="GET" class="schedule-toolbar" data-auto-filter>
<a class="cal-step" href="{{ route('admin.events.calendar', ['month' => $calendarStart->copy()->subMonth()->format('Y-m')]) }}" title="Previous month" aria-label="Previous month"><i class="fas fa-chevron-left" aria-hidden="true"></i></a>
<input type="month" name="month" value="{{ $calendarStart->format('Y-m') }}" aria-label="Month">
<a class="cal-step" href="{{ route('admin.events.calendar', ['month' => $calendarStart->copy()->addMonth()->format('Y-m')]) }}" title="Next month" aria-label="Next month"><i class="fas fa-chevron-right" aria-hidden="true"></i></a>
<button class="btn btn-primary btn-sm">Show</button>
</form></div>

<div class="event-calendar-grid">
    @foreach(['Mon','Tue','Wed','Thu','Fri','Sat','Sun'] as $day)
        <div class="event-calendar-weekday">{{ $day }}</div>
    @endforeach

    @for($date = $calendarGridStart->copy(); $date->lte($calendarGridEnd); $date->addDay())
        @php
            $key = $date->format('Y-m-d');
            $dayEvents = collect($calendarEvents->get($key, collect()));
            $isOutsideMonth = $date->month !== $calendarStart->month;
        @endphp

        <div class="event-calendar-day {{ $isOutsideMonth ? 'outside' : '' }}">
            <div class="event-calendar-date">{{ $date->day }}</div>

            @forelse($dayEvents as $event)
                @php
                    $eventTime = data_get($event, 'starts_at');

                    if ($eventTime && ! $eventTime instanceof \Carbon\CarbonInterface) {
                        try {
                            $eventTime = \Carbon\Carbon::parse($eventTime);
                        } catch (\Throwable $e) {
                            $eventTime = null;
                        }
                    }
                @endphp

                @if(data_get($event, 'url'))
                    <a
                        href="{{ data_get($event, 'url') }}"
                        class="event-calendar-entry"
                    >
                        @if($eventTime)
                            <strong>{{ $eventTime->format('H:i') }}</strong>
                        @endif

                        <span>{{ data_get($event, 'title', 'Event') }}</span>
                        @if(data_get($event, 'course_title'))<small>{{ data_get($event, 'course_title') }}</small>@endif
                        @if(data_get($event, 'status') === 'cancelled')<small>Cancelled</small>@endif
                    </a>
                @else
                    <div class="event-calendar-entry">
                        @if($eventTime)
                            <strong>{{ $eventTime->format('H:i') }}</strong>
                        @endif

                        <span>{{ data_get($event, 'title', 'Event') }}</span>
                    </div>
                @endif
            @empty
            @endforelse
        </div>
    @endfor
</div>
@endsection
