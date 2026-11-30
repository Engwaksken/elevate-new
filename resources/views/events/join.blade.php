@extends('layouts.app')
@section('title','Register: '.$event->title.' | ElevateHer360')
@section('content')
<div class="page-header"><div><span class="eh-kicker">Event registration</span><h1>{{ $event->title }}</h1><p>{{ $event->starts_at->format('l, d F Y · H:i') }}@if($event->ends_at) – {{ $event->ends_at->format($event->ends_at->isSameDay($event->starts_at) ? 'H:i' : 'd M Y H:i') }}@endif</p></div></div>
@if(session('success'))<div class="alert alert-success" data-no-auto-dismiss="true">{{ session('success') }}</div>@endif
@if(session('error'))<div class="alert alert-error">{{ session('error') }}</div>@endif
@if($errors->any())<div class="alert alert-error">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif

<div class="event-detail-grid">
<section class="eh-tab-section">
    <h2>About this event</h2>
    <p>{{ $event->description ?: 'No description provided.' }}</p>
    <div class="event-meta-list">
        <span><i class="fas fa-location-dot"></i> {{ $event->venue ?: ucfirst($event->delivery_mode) }}</span>
        @if($event->district)<span><i class="fas fa-map"></i> {{ $event->district }}</span>@endif
        @if($event->capacity)<span><i class="fas fa-users"></i> Capacity {{ $event->capacity }}</span>@endif
    </div>
    <div class="event-calendar-actions"><a href="{{ route('events.calendar',$event) }}" class="btn btn-outline"><i class="fas fa-calendar-plus"></i> Add to Calendar</a></div>
</section>

<aside class="event-register-card">
    <h2>Register</h2>
    @auth
        @if($registration)
            <div class="alert alert-success" data-no-auto-dismiss="true">You are registered, {{ auth()->user()->name }}.</div>
            <p class="form-hint">At the event, scan the check-in QR code to record your attendance.</p>
        @elseif($full)
            <div class="alert alert-error">This event has reached capacity.</div>
        @else
            <p>Registering as <strong>{{ auth()->user()->name }}</strong> ({{ auth()->user()->email }}).</p>
            <form method="POST" action="{{ route('events.join.store', [$event, $token]) }}">@csrf<button class="btn btn-primary btn-block"><i class="fas fa-user-plus"></i> Register for this event</button></form>
        @endif
    @else
        @if($full && ! session('success'))
            <div class="alert alert-error">This event has reached capacity.</div>
        @elseif(! session('success'))
            <p>Have an ElevateHer360 account? <a href="{{ route('login') }}">Sign in</a> to register with it. Otherwise, fill in your details:</p>
            <form method="POST" action="{{ route('events.join.store', [$event, $token]) }}">@csrf
                <div class="form-group"><label for="join-name">Full name *</label><input id="join-name" name="name" required maxlength="190" value="{{ old('name') }}" autocomplete="name"></div>
                <div class="form-group"><label for="join-email">Email address</label><input id="join-email" type="email" name="email" maxlength="190" value="{{ old('email') }}" autocomplete="email"></div>
                <div class="form-group"><label for="join-phone">Phone number</label><input id="join-phone" type="tel" name="phone" maxlength="40" value="{{ old('phone') }}" autocomplete="tel" placeholder="e.g. 0772 123456"><small class="form-hint">Give an email address, a phone number or both. You will use it to check in.</small></div>
                <div class="form-group"><label for="join-org">Organisation (optional)</label><input id="join-org" name="organisation" maxlength="190" value="{{ old('organisation') }}" autocomplete="organization"></div>
                <button class="btn btn-primary btn-block"><i class="fas fa-user-plus"></i> Register</button>
            </form>
        @endif
    @endauth
</aside>
</div>
@endsection
