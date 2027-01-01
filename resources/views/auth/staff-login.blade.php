<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Staff Sign In | ElevateHer360</title>
    @vite(['resources/css/app.css','resources/js/app.js'])
    <style>
        .eh-staff-login-form .eh-auth-input-wrap{position:relative;display:flex;align-items:center}
        .eh-cloud-signin{display:flex;flex-direction:column;gap:10px;margin-top:18px}
        .eh-cloud-signin-or{display:flex;align-items:center;gap:10px;color:#667085;font-size:.85rem}
        .eh-cloud-signin-or::before,.eh-cloud-signin-or::after{content:"";flex:1;height:1px;background:#e4e7ec}
        .eh-cloud-signin-btn{display:inline-flex!important;align-items:center;justify-content:center;gap:10px;width:100%}
        .eh-cloud-signin small{color:#667085;text-align:center}
        .eh-staff-login-form .eh-auth-input-wrap>.fa-lock,
        .eh-staff-login-form .eh-auth-input-wrap>.fa-envelope{position:absolute;left:14px;top:50%;transform:translateY(-50%);z-index:2;pointer-events:none}
        .eh-staff-login-form .eh-auth-input-wrap input{width:100%;min-width:0;padding-left:42px}
        .eh-staff-login-form .eh-auth-input-wrap input[type="password"],
        .eh-staff-login-form .eh-auth-input-wrap input[type="text"]{padding-right:48px}
        .eh-staff-login-form .eh-password-toggle{position:absolute;right:8px;top:50%;transform:translateY(-50%);width:36px;height:36px;display:inline-flex!important;align-items:center;justify-content:center;margin:0;padding:0;border:0;border-radius:8px;background:transparent;color:#5f6670;cursor:pointer;z-index:4;line-height:1}
        .eh-staff-login-form .eh-password-toggle:hover,
        .eh-staff-login-form .eh-password-toggle:focus-visible{color:#800000;background:rgba(128,0,0,.07);outline:none}
        .eh-staff-login-form .eh-password-toggle i{position:static!important;transform:none!important;font-size:16px;pointer-events:none}
        .eh-staff-login-brand h1{color:#fff!important}
        .eh-staff-login-brand::before,.eh-staff-login-brand::after,.eh-staff-login-decoration{display:none!important;content:none!important}
    </style>
</head>
<body class="eh-staff-login-body">
<main class="eh-staff-login-shell">
    <section class="eh-staff-login-brand" aria-label="WITU staff portal">
        <div class="eh-staff-login-brand-content">
            <x-back-to-website tone="dark" class="eh-back-home--panel" />
            <div class="eh-staff-login-badge">WITU STAFF PORTAL</div>
            <h1>Manage programmes and participant impact.</h1>
            <p>Secure access for authorised WITU staff, programme teams and administrators.</p>
        </div>
    </section>

    <section class="eh-staff-login-form-side">
        <div class="eh-staff-login-card">
            <div class="eh-staff-login-heading">
                <span class="eh-staff-authorised-badge"><i class="fas fa-shield-halved"></i> Authorised staff only</span>
                <h2>Staff Sign In</h2>
                <p>Enter your authorised WITU staff credentials.</p>
            </div>

            @if(session('success'))
                <div class="form-alert form-alert-success" data-auto-dismiss><i class="fas fa-circle-check"></i><span>{{ session('success') }}</span></div>
            @endif
            @if(session('error'))
                <div class="form-alert form-alert-error" data-auto-dismiss><i class="fas fa-circle-exclamation"></i><span>{{ session('error') }}</span></div>
            @endif
            @if($errors->any())
                <div class="form-alert form-alert-error" data-auto-dismiss><i class="fas fa-circle-exclamation"></i><span>{{ $errors->first() }}</span></div>
            @endif

            <form method="POST" action="{{ route('admin.login.attempt') }}" class="eh-staff-login-form">
                @csrf
                <div class="eh-auth-field">
                    <label for="staffEmail">Work Email *</label>
                    <div class="eh-auth-input-wrap">
                        <i class="fas fa-envelope" aria-hidden="true"></i>
                        <input id="staffEmail" type="email" name="email" value="{{ old('email') }}" autocomplete="username" required autofocus placeholder="name@witu.org">
                    </div>
                </div>

                <div class="eh-auth-field">
                    <label for="staffPassword">Password *</label>
                    <div class="eh-auth-input-wrap">
                        <i class="fas fa-lock" aria-hidden="true"></i>
                        <input id="staffPassword" type="password" name="password" autocomplete="current-password" required placeholder="Enter password">
                        <button type="button" class="eh-password-toggle" data-password-toggle="staffPassword" aria-label="Show password" aria-controls="staffPassword" aria-pressed="false" title="Show password">
                            <i class="fas fa-eye" aria-hidden="true"></i>
                        </button>
                    </div>
                </div>

                <div class="eh-auth-row">
                    <label class="eh-remember">
                        <input type="checkbox" name="remember" value="1" @checked(old('remember'))>
                        <span>Remember me</span>
                    </label>
                    @if(Route::has('admin.password.request'))
                        <a href="{{ route('admin.password.request') }}" class="eh-forgot-link">Forgot password?</a>
                    @endif
                </div>

                <button class="btn btn-primary eh-staff-login-submit"><i class="fas fa-shield-halved"></i> Sign In</button>
            </form>
            @include('partials.passkey-login')
            @if(\App\Services\Auth\CloudSignIn::anyEnabled())
                <div class="eh-cloud-signin">
                    <span class="eh-cloud-signin-or">or</span>
                    @if(\App\Services\Auth\CloudSignIn::enabled('microsoft'))
                        <a class="btn btn-outline eh-cloud-signin-btn" href="{{ route('auth.cloud.redirect', 'microsoft') }}"><svg width="16" height="16" viewBox="0 0 21 21" aria-hidden="true"><rect x="1" y="1" width="9" height="9" fill="#f25022"/><rect x="11" y="1" width="9" height="9" fill="#7fba00"/><rect x="1" y="11" width="9" height="9" fill="#00a4ef"/><rect x="11" y="11" width="9" height="9" fill="#ffb900"/></svg> Sign in with Microsoft</a>
                    @endif
                    @if(\App\Services\Auth\CloudSignIn::enabled('google'))
                        <a class="btn btn-outline eh-cloud-signin-btn" href="{{ route('auth.cloud.redirect', 'google') }}"><svg width="16" height="16" viewBox="0 0 48 48" aria-hidden="true"><path fill="#FFC107" d="M43.6 20.5H42V20H24v8h11.3C33.7 32.7 29.2 36 24 36c-6.6 0-12-5.4-12-12s5.4-12 12-12c3.1 0 5.8 1.2 7.9 3.1l5.7-5.7C34 6.1 29.3 4 24 4 12.9 4 4 12.9 4 24s8.9 20 20 20 20-8.9 20-20c0-1.3-.1-2.4-.4-3.5z"/><path fill="#FF3D00" d="m6.3 14.7 6.6 4.8C14.7 15.1 19 12 24 12c3.1 0 5.8 1.2 7.9 3.1l5.7-5.7C34 6.1 29.3 4 24 4 16.3 4 9.7 8.3 6.3 14.7z"/><path fill="#4CAF50" d="M24 44c5.2 0 9.9-2 13.4-5.2l-6.2-5.2C29.2 35.1 26.7 36 24 36c-5.2 0-9.6-3.3-11.3-7.9l-6.5 5C9.5 39.6 16.2 44 24 44z"/><path fill="#1976D2" d="M43.6 20.5H42V20H24v8h11.3c-.8 2.2-2.2 4.2-4.1 5.6l6.2 5.2C37 39.2 44 34 44 24c0-1.3-.1-2.4-.4-3.5z"/></svg> Sign in with Google</a>
                    @endif
                    <small>Use the Microsoft or Google account with the same email as your staff account.</small>
                </div>
            @endif

            @include('partials.login-guides', ['audience' => 'staff'])

            <p class="eh-staff-login-footnote">This portal is restricted to authorised WITU staff accounts. Not staff? <a href="{{ route('login') }}">Participant sign in</a></p>
        </div>
    </section>
</main>
<script>
document.addEventListener('DOMContentLoaded',()=>{
    document.querySelectorAll('[data-password-toggle]').forEach((button)=>{
        button.addEventListener('click',()=>{
            const input=document.getElementById(button.dataset.passwordToggle);
            if(!input)return;
            const show=input.type==='password';
            input.type=show?'text':'password';
            const icon=button.querySelector('i');
            icon?.classList.toggle('fa-eye',!show);
            icon?.classList.toggle('fa-eye-slash',show);
            const label=show?'Hide password':'Show password';
            button.setAttribute('aria-label',label);
            button.setAttribute('title',label);
            button.setAttribute('aria-pressed',show?'true':'false');
        });
    });
    document.querySelectorAll('[data-auto-dismiss]').forEach((message)=>{
        setTimeout(()=>{message.classList.add('is-fading');setTimeout(()=>message.remove(),450)},5000);
    });
});
</script>
</body>
</html>
