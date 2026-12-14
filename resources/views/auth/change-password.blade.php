@extends('layouts.app')
@section('auth_back_inline', '1')

@section('title','Change Your Password | '.config('app.name', 'ElevateHer360'))

@php
    $logoutRoute = match ($user->user_type) {
        'staff' => 'admin.logout',
        'mentor', 'employer' => 'partners.logout',
        default => 'logout',
    };
@endphp

@section('content')
<div class="eh-auth-shell">
    <section class="eh-auth-hero">
        <div class="eh-auth-hero-inner">
            <div class="eh-auth-gold-line"></div>
            <span class="eh-auth-badge"><i class="fas fa-shield-halved"></i> ACCOUNT SECURITY</span>
            <h1>Choose your own password.</h1>
            <p>You signed in with a temporary password. Set a new one to continue.</p>
        </div>
    </section>

    <section class="eh-auth-form-side">
        <div class="eh-auth-form-inner">
            <div class="eh-auth-heading">
                <h2>Change your password</h2>
                <p>Signed in as <strong>{{ $user->email }}</strong>. Use at least 8 characters with upper- and lower-case letters and a number.</p>
            </div>

            @include('partials.form-feedback')

            <form method="POST" action="{{ route('password.change.update') }}" class="eh-auth-form">
                @csrf

                <div class="eh-auth-field">
                    <label for="password">New password <span>*</span></label>
                    <div class="eh-auth-input-wrap">
                        <i class="fas fa-lock"></i>
                        <input id="password" type="password" name="password" placeholder="Enter a new password" autocomplete="new-password" required autofocus>
                        <button type="button" class="eh-auth-password-toggle" data-password-toggle="password" aria-label="Show or hide password"><i class="fas fa-eye"></i></button>
                    </div>
                </div>

                <div class="eh-auth-field">
                    <label for="password_confirmation">Confirm new password <span>*</span></label>
                    <div class="eh-auth-input-wrap">
                        <i class="fas fa-lock"></i>
                        <input id="password_confirmation" type="password" name="password_confirmation" placeholder="Repeat the new password" autocomplete="new-password" required>
                        <button type="button" class="eh-auth-password-toggle" data-password-toggle="password_confirmation" aria-label="Show or hide password"><i class="fas fa-eye"></i></button>
                    </div>
                </div>

                <button type="submit" class="eh-auth-submit"><i class="fas fa-floppy-disk"></i> Save new password</button>
            </form>

            <form method="POST" action="{{ route($logoutRoute) }}" style="margin-top:16px;text-align:center">
                @csrf
                <button type="submit" class="btn btn-outline" style="background:none;border:0;color:#667085;text-decoration:underline;cursor:pointer">Sign out instead</button>
            </form>
        </div>
    </section>
</div>
@endsection
