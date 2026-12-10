@extends('layouts.app')
@php
    $siteName = app(\App\Services\CmsContentService::class)->siteChrome()['site_name'];
@endphp
@section('title', 'Download the '.$siteName.' app for Android | Women in Technology Uganda')
@section('meta_description', 'Get the free '.$siteName.' app on Google Play: courses, mentorship, jobs and career tools for young women in technology, built to work with limited data.')
@push('head')
<link rel="canonical" href="{{ route('public.app') }}">
<meta property="og:title" content="Download the {{ $siteName }} app">
<meta property="og:description" content="Courses, mentorship, jobs and career tools for young women in technology. Free on Google Play.">
<meta property="og:url" content="{{ route('public.app') }}">
<meta property="og:type" content="website">
@endpush
@section('content')
<div class="app-page">
    <section class="container app-hero">
        <div class="app-hero-copy">
            <span class="app-eyebrow"><i class="fab fa-android" aria-hidden="true"></i> Free for Android</span>
            <h1>{{ $app['heading'] }}</h1>
            <p class="app-lead">Learn, find a mentor and apply for jobs from your phone. The {{ $siteName }} app uses the same account as this website and is built to work with limited data.</p>
            <a class="play-badge app-badge" href="{{ $app['play_url'] }}" target="_blank" rel="noopener" aria-label="Get it on Google Play"><i class="fab fa-google-play" aria-hidden="true"></i><span><small>GET IT ON</small>Google Play</span></a>
            <p class="app-note">Already have an account? Sign in with the same email and password you use here.</p>
        </div>
        @if($qr)
        <figure class="app-qr">
            <div class="app-qr-code" role="img" aria-label="QR code that opens the app on Google Play">{!! $qr !!}</div>
            <figcaption>On a computer? Scan this with your phone's camera to open the app on Google Play.</figcaption>
        </figure>
        @endif
    </section>

    <section class="container app-features" aria-labelledby="app-features-title">
        <h2 id="app-features-title">What you can do in the app</h2>
        <ul>
            <li><i class="fas fa-graduation-cap" aria-hidden="true"></i><strong>Take your courses</strong><span>Lessons, files and assignments, with downloads for offline reading.</span></li>
            <li><i class="fas fa-handshake" aria-hidden="true"></i><strong>Work with a mentor</strong><span>See your mentorship sessions and track your goals.</span></li>
            <li><i class="fas fa-briefcase" aria-hidden="true"></i><strong>Find jobs</strong><span>Browse opportunities and apply from your phone.</span></li>
            <li><i class="fas fa-bell" aria-hidden="true"></i><strong>Never miss a class</strong><span>Reminders for your timetable, appointments and deadlines.</span></li>
            <li><i class="fas fa-award" aria-hidden="true"></i><strong>Keep your certificates</strong><span>View and share the certificates you earn.</span></li>
            <li><i class="fas fa-signal" aria-hidden="true"></i><strong>Made for limited data</strong><span>Light pages and offline files, so it works on slow connections.</span></li>
        </ul>
    </section>
</div>
<style>
.app-page { padding: 32px 0 48px; }
.app-hero { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 32px; align-items: center; }
.app-eyebrow { display: inline-flex; gap: 8px; align-items: center; font-weight: 700; color: #800000; font-size: .9rem; }
.app-hero h1 { margin: 8px 0 12px; font-size: clamp(1.8rem, 4vw, 2.6rem); line-height: 1.15; }
.app-lead { max-width: 560px; font-size: 1.05rem; color: #344054; }
.app-badge { margin: 12px 0; }
.app-note { color: #667085; font-size: .9rem; }
.app-qr { margin: 0; text-align: center; max-width: 240px; }
.app-qr-code { display: inline-block; padding: 10px; border-radius: 12px; background: #fff; box-shadow: 0 2px 10px rgba(16, 24, 40, .12); }
.app-qr-code svg { display: block; width: 200px; height: 200px; }
.app-qr figcaption { margin-top: 10px; font-size: .85rem; color: #475467; }
.app-features { margin-top: 40px; }
.app-features h2 { font-size: 1.4rem; }
.app-features ul { list-style: none; padding: 0; margin: 16px 0 0; display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 16px; }
.app-features li { display: grid; grid-template-columns: 36px 1fr; column-gap: 12px; padding: 16px; border: 1px solid #e4e7ec; border-radius: 12px; background: #fff; }
.app-features li i { grid-row: span 2; display: grid; place-items: center; width: 36px; height: 36px; border-radius: 10px; background: rgba(128, 0, 0, .08); color: #800000; }
.app-features li span { color: #475467; font-size: .9rem; }
@media (max-width: 720px) { .app-hero { grid-template-columns: 1fr; } .app-qr { display: none; } }
</style>
@endsection
