@extends(auth()->check() && method_exists(auth()->user(), 'isStaff') && auth()->user()->isStaff() ? 'layouts.admin' : 'layouts.app')
@php
    $employerName = $job->employer?->company_name ?: \App\Support\Seo::ORGANISATION;
    $place = $job->work_arrangement === 'remote' ? 'Remote' : ($job->location ?: $job->employer?->location);
    $type = $job->employment_type ? ucfirst(str_replace('_', ' ', $job->employment_type)) : null;
    $closed = $job->application_deadline && $job->application_deadline->lt(today());
    $salary = null;
    if ((float) $job->salary_min > 0 || (float) $job->salary_max > 0) {
        $currency = strtoupper($job->salary_currency ?: 'UGX');
        $fmt = fn ($v) => number_format((float) $v);
        $salary = $currency.' '.collect([(float) $job->salary_min ?: null, (float) $job->salary_max ?: null])->filter()->map($fmt)->implode(' – ');
    }
    $summary = trim(collect([$type, $employerName, $place])->filter()->implode(' · '));
@endphp
@section('title', $job->title.' at '.$employerName.($place ? ', '.$place : '').' | ElevateHer360 Jobs')
@section('meta_description', \Illuminate\Support\Str::limit(($type ? $type.' ' : '').'opportunity at '.$employerName.($place ? ' in '.$place : '').'. '.\App\Support\Seo::plain($job->description, 200), 158))
@section('og_type', 'article')
@if($closed)@section('noindex', '1')@endif
@push('head')
@unless($closed){!! \App\Support\Seo::script(\App\Support\Seo::jobPosting($job)) !!}@endunless
@endpush
@section('content')
<div class="page-header"><div>
    <span class="eh-kicker">{{ $type ?: 'Opportunity' }}</span>
    <h1>{{ $job->title }}</h1>
    <p>{{ $summary }}</p>
</div></div>

<article class="card job-detail">
    <ul class="job-facts">
        <li><i class="fas fa-building" aria-hidden="true"></i><span><small>Employer</small>{{ $employerName }}</span></li>
        @if($place)<li><i class="fas fa-location-dot" aria-hidden="true"></i><span><small>Location</small>{{ $place }}@if($job->work_arrangement === 'hybrid') (hybrid)@endif</span></li>@endif
        @if($type)<li><i class="fas fa-briefcase" aria-hidden="true"></i><span><small>Type</small>{{ $type }}</span></li>@endif
        @if($salary)<li><i class="fas fa-money-bill-wave" aria-hidden="true"></i><span><small>Salary</small>{{ $salary }}</span></li>@endif
        @if($job->application_deadline)<li><i class="fas fa-calendar-day" aria-hidden="true"></i><span><small>Apply by</small>{{ $job->application_deadline->format('d M Y') }}</span></li>@endif
        @if($job->positions > 1)<li><i class="fas fa-users" aria-hidden="true"></i><span><small>Positions</small>{{ $job->positions }}</span></li>@endif
    </ul>

    @if($closed)<div class="warning-box" style="margin:16px 0"><i class="fas fa-circle-info"></i> Applications for this opportunity have closed. <a href="{{ route('jobs.index') }}">See current opportunities</a>.</div>@endif

    @if(filled($job->description))<h2>About the role</h2><div class="job-text">{!! nl2br(e($job->description)) !!}</div>@endif
    @if(filled($job->responsibilities))<h2>Responsibilities</h2><div class="job-text">{!! nl2br(e($job->responsibilities)) !!}</div>@endif
    @if(filled($job->requirements))<h2>Requirements</h2><div class="job-text">{!! nl2br(e($job->requirements)) !!}</div>@endif
    @if(! empty($job->skills))<h2>Skills</h2><p class="job-skills">@foreach((array) $job->skills as $skill)<span class="status-chip">{{ $skill }}</span> @endforeach</p>@endif

    @unless($closed)
    <section class="job-apply">
        <h2>Apply</h2>
        @auth
        <form method="POST" action="{{ route('jobs.apply',$job) }}">@csrf
            <label for="cover_letter">Cover letter</label>
            <textarea id="cover_letter" name="cover_letter" rows="6"></textarea>
            <button class="btn btn-primary"><i class="fas fa-paper-plane"></i> Apply</button>
        </form>
        @else
        <p>Sign in or create a free ElevateHer360 account to apply. Your profile and CV are shared with the employer.</p>
        <p><a class="btn btn-primary" href="{{ route('login') }}"><i class="fas fa-right-to-bracket"></i> Sign in to apply</a> <a class="btn btn-outline" href="{{ route('register') }}">Create an account</a></p>
        @endauth
    </section>
    @endunless
    <p><a href="{{ route('jobs.index') }}"><i class="fas fa-arrow-left"></i> All opportunities</a></p>
</article>
<style>
.job-detail{max-width:56rem;margin:0 auto 32px}
.job-facts{list-style:none;padding:0;margin:0 0 18px;display:grid;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));gap:10px}
.job-facts li{display:flex;gap:10px;align-items:flex-start;padding:12px;border:1px solid #e4e7ec;border-radius:10px;background:#fcfcfd}
.job-facts i{color:#800000;margin-top:3px}
.job-facts span{display:flex;flex-direction:column;font-weight:600}
.job-facts small{font-weight:500;color:#667085}
.job-detail h2{font-size:1.15rem;margin:20px 0 8px}
.job-text{line-height:1.6;color:#344054}
.job-apply{margin-top:24px;padding-top:16px;border-top:1px solid #e4e7ec}
.job-apply textarea{width:100%;margin:6px 0 12px}
</style>
@endsection
