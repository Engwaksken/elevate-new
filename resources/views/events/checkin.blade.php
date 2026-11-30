@extends('layouts.app')
@section('title','Check in: '.$event->title.' | ElevateHer360')
@section('content')
<div class="page-header"><div><span class="eh-kicker">Event check-in</span><h1>{{ $event->title }}</h1><p>{{ $event->starts_at->format('l, d F Y · H:i') }} · {{ $event->venue ?: ucfirst($event->delivery_mode) }}</p></div></div>
@if(session('error'))<div class="alert alert-error">{{ session('error') }}</div>@endif
@if($errors->any())<div class="alert alert-error">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif

<section class="eh-tab-section" style="max-width:560px">
@if($record)
    <div class="alert alert-success" data-no-auto-dismiss="true"><i class="fas fa-circle-check"></i> You are checked in, {{ auth()->user()->name }}. Attendance recorded at {{ $record->check_in_at?->format('H:i') }}@if($record->attendance_status === 'late') (late)@endif.</div>
@elseif(session('success'))
    <div class="alert alert-success" data-no-auto-dismiss="true"><i class="fas fa-circle-check"></i> {{ session('success') }}</div>
@elseif(! $open)
    <div class="alert alert-error">Check-in is open from 3 hours before the event starts until the end of the event day.</div>
@else
    <h2>Record your attendance</h2>
    <p>Have an ElevateHer360 account? <a href="{{ route('login') }}">Sign in</a> and you are checked in straight away. Otherwise, enter the email address or phone number you registered with:</p>
    <form method="POST" action="{{ route('events.checkin.store', [$event, $token]) }}">@csrf
        <div class="form-group"><label for="checkin-email">Email address</label><input id="checkin-email" type="email" name="email" maxlength="190" value="{{ old('email') }}" autocomplete="email"></div>
        <div class="form-group"><label for="checkin-phone">or phone number</label><input id="checkin-phone" type="tel" name="phone" maxlength="40" value="{{ old('phone') }}" autocomplete="tel"></div>
        <div class="form-group"><label for="checkin-name">Full name <small>(only needed if you did not register)</small></label><input id="checkin-name" name="name" maxlength="190" value="{{ old('name') }}" autocomplete="name" @if(session('walk_in')) autofocus required @endif></div>
        <button class="btn btn-primary btn-block"><i class="fas fa-user-check"></i> Check in</button>
    </form>
@endif
</section>
@endsection
