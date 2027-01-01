@extends('layouts.app')
@section('auth_back_inline', '1')

@section('title','Enter Your Code | '.config('app.name', 'ElevateHer360'))

@php
    $byEmail = $user->two_factor_method === 'email';
    $logoutRoute = match ($user->user_type) {
        'staff' => 'admin.logout',
        'mentor', 'employer' => 'partners.logout',
        default => 'logout',
    };
    [$mailbox, $domain] = array_pad(explode('@', $user->email, 2), 2, '');
    $maskedEmail = mb_substr($mailbox, 0, 2).'***@'.$domain;
@endphp

@section('content')
<div class="eh-auth-shell">
    <section class="eh-auth-hero">
        <div class="eh-auth-hero-inner">
            <div class="eh-auth-gold-line"></div>
            <span class="eh-auth-badge"><i class="fas fa-shield-halved"></i> TWO-STEP SIGN-IN</span>
            <h1>One more step.</h1>
            <p>Your password was correct. Now enter your code, so nobody else can get in with your password alone.</p>
        </div>
    </section>

    <section class="eh-auth-form-side">
        <div class="eh-auth-form-inner">
            <div class="eh-auth-heading">
                <h2>Enter your code</h2>
                @if($byEmail)
                    <p>Type the 6-digit code we emailed to <strong>{{ $maskedEmail }}</strong>. It works for {{ \App\Services\TwoFactor::EMAIL_CODE_MINUTES }} minutes. Check your spam folder too.</p>
                @else
                    <p>Open your authenticator app and type the 6-digit code it shows for {{ config('app.name', 'ElevateHer360') }}.</p>
                @endif
            </div>

            @include('partials.form-feedback')
            @if($emailFailed)
                <div class="form-alert form-alert-error" role="alert"><div class="form-alert-content">We could not email your code. Press "Email me a new code", or use a recovery code.</div></div>
            @endif

            <form method="POST" action="{{ route('two-factor.verify') }}" class="eh-auth-form">
                @csrf
                <div class="eh-auth-field">
                    <label for="code">Code <span>*</span></label>
                    <div class="eh-auth-input-wrap">
                        <i class="fas fa-key"></i>
                        <input id="code" type="text" name="code" autocomplete="one-time-code" autocapitalize="none" spellcheck="false" maxlength="40" placeholder="6-digit code" required autofocus>
                    </div>
                </div>
                <button type="submit" class="eh-auth-submit"><i class="fas fa-right-to-bracket"></i> Continue</button>
            </form>

            @if($byEmail)
                <form method="POST" action="{{ route('two-factor.resend') }}" style="margin-top:14px;text-align:center">
                    @csrf
                    <button type="submit" style="background:none;border:0;color:#800000;font-weight:700;cursor:pointer">Email me a new code</button>
                </form>
            @endif

            <details style="margin-top:16px;color:#475467">
                <summary style="cursor:pointer">{{ $byEmail ? 'I cannot open my email' : 'I do not have my phone' }}</summary>
                <p style="margin:8px 0 0">Type one of your recovery codes in the box above. You saved them when you turned on two-step sign-in, and each works once. If you have none left, ask an administrator to turn off two-step sign-in for your account.</p>
            </details>

            <form method="POST" action="{{ route($logoutRoute) }}" style="margin-top:16px;text-align:center">
                @csrf
                <button type="submit" style="background:none;border:0;color:#667085;text-decoration:underline;cursor:pointer">Sign out instead</button>
            </form>
        </div>
    </section>
</div>
@endsection
