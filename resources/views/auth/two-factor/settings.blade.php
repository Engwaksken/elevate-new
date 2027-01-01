@extends(auth()->user()->isStaff() ? 'layouts.admin' : 'layouts.app')

@section('title','Two-Step Sign-In')

@section('content')
<style>
.ts-wrap{max-width:760px;margin:0 auto;padding:20px 16px 40px}
.ts-card{background:#fff;border:1px solid #e4e7ec;border-radius:14px;padding:22px;margin-top:16px}
.ts-card h2{margin:0 0 6px;font-size:1.15rem}
.ts-card p{margin:0 0 12px;color:#475467}
.ts-wrap .ts-choice{display:flex!important;width:100%;box-sizing:border-box;gap:12px;align-items:flex-start;border:1px solid #d0d5dd;border-radius:12px;padding:14px;margin:0 0 10px!important;cursor:pointer}
.ts-choice input{margin-top:4px;width:auto;flex:none}
.ts-choice small{display:block;color:#667085;margin-top:2px}
.ts-field{margin:14px 0;max-width:360px}
.ts-field label{display:block;font-weight:700;margin-bottom:6px}
.ts-field input{width:100%;padding:10px 12px;border:1px solid #d0d5dd;border-radius:10px;font:inherit}
.ts-codes{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:8px;margin:12px 0;padding:14px;background:#f9fafb;border:1px solid #e4e7ec;border-radius:12px;font-family:monospace;font-size:1rem}
.ts-key{font-family:monospace;word-break:break-all;background:#f9fafb;padding:8px 10px;border-radius:8px;display:inline-block}
.ts-actions{display:flex;gap:10px;flex-wrap:wrap;margin-top:12px}
.ts-card ol{list-style:decimal;margin:0 0 14px;padding-left:20px;color:#344054}
.ts-card li{list-style:decimal;margin-bottom:8px}
.ts-card details{margin-top:12px}
.ts-card summary{cursor:pointer;font-weight:700}
</style>
<div class="ts-wrap">
    <h1>Two-step sign-in</h1>
    <p>Protects your account if someone learns your password: signing in also needs a code only you can get.</p>

    @include('partials.form-feedback')

    @if($recoveryCodes)
        <section class="ts-card">
            <h2>Save your recovery codes now</h2>
            <p>Use one if you lose your phone or cannot open your email. Each works once. <strong>They will not be shown again</strong>, so print them or keep them somewhere safe, not only on your phone.</p>
            <div class="ts-codes" id="recoveryCodes">@foreach($recoveryCodes as $code)<span>{{ $code }}</span>@endforeach</div>
            <div class="ts-actions">
                <button type="button" class="btn btn-outline" id="copyCodes"><i class="fas fa-copy"></i> Copy codes</button>
                <a class="btn btn-primary" href="{{ route('two-factor.settings') }}"><i class="fas fa-check"></i> I have saved them</a>
            </div>
        </section>
    @elseif($setup)
        <section class="ts-card">
            @if($setup === 'app')
                <h2>Connect your authenticator app</h2>
                <ol>
                    <li>On your phone, install Google Authenticator, Microsoft Authenticator or a similar app.</li>
                    <li>In that app, press add (+) and scan this picture.</li>
                    <li>Type the 6-digit code the app shows below.</li>
                </ol>
                <div role="img" aria-label="QR code for your authenticator app">{!! $qr !!}</div>
                <details><summary>Cannot scan it, or using only this phone?</summary>
                    <p style="margin-top:8px">In the authenticator app choose "Enter a setup key", type this key, and choose "Time based":</p>
                    <span class="ts-key">{{ implode(' ', str_split($secret, 4)) }}</span>
                </details>
            @else
                <h2>Check your email</h2>
                <p>We sent a 6-digit code to <strong>{{ $user->email }}</strong>. Type it below. Check your spam folder too.</p>
            @endif
            <form method="POST" action="{{ route('two-factor.confirm') }}">
                @csrf
                <div class="ts-field"><label for="code">6-digit code</label><input id="code" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="10" required autofocus></div>
                <div class="ts-actions"><button class="btn btn-primary"><i class="fas fa-shield-halved"></i> Turn on</button></div>
            </form>
            <form method="POST" action="{{ route('two-factor.cancel') }}" style="margin-top:10px">@csrf<button class="btn btn-outline">Cancel</button></form>
        </section>
    @else
        @if($user->hasTwoFactor())
            <section class="ts-card">
                <h2><i class="fas fa-circle-check" style="color:#067647"></i> On, using your {{ $user->two_factor_method === 'app' ? 'authenticator app' : 'email' }}</h2>
                <p>Since {{ $user->two_factor_confirmed_at?->format('d M Y') }}. Recovery codes left: {{ count($user->two_factor_recovery_codes ?? []) }}.</p>
                <details><summary>Get new recovery codes</summary>
                    <form method="POST" action="{{ route('two-factor.recovery-codes') }}">@csrf
                        <div class="ts-field"><label for="pwCodes">Your password</label><input id="pwCodes" type="password" name="current_password" autocomplete="current-password" required></div>
                        <button class="btn btn-outline">Make new codes</button>
                    </form>
                </details>
                <details><summary>Turn off two-step sign-in</summary>
                    <form method="POST" action="{{ route('two-factor.destroy') }}">@csrf @method('DELETE')
                        <div class="ts-field"><label for="pwOff">Your password</label><input id="pwOff" type="password" name="current_password" autocomplete="current-password" required></div>
                        <button class="btn btn-outline">Turn off</button>
                    </form>
                </details>
            </section>
        @endif
        <section class="ts-card">
            <h2>{{ $user->hasTwoFactor() ? 'Change to another way or another phone' : 'Choose how to get your code' }}</h2>
            <form method="POST" action="{{ route('two-factor.start') }}">
                @csrf
                <label class="ts-choice"><input type="radio" name="method" value="app" @checked(old('method', 'app') === 'app')><span><strong>Authenticator app</strong> (safest)<small>A free app on your phone shows the code. Works without internet.</small></span></label>
                <label class="ts-choice"><input type="radio" name="method" value="email" @checked(old('method') === 'email')><span><strong>Email</strong><small>We email a code to {{ $user->email }} each time you sign in.</small></span></label>
                <div class="ts-field"><label for="pwStart">Your password</label><input id="pwStart" type="password" name="current_password" autocomplete="current-password" required></div>
                <button class="btn btn-primary">Continue</button>
            </form>
        </section>
    @endif
    <p style="margin-top:18px"><a href="{{ route($user->isStaff() ? 'admin.profile.edit' : 'profile.edit') }}">Back to my profile</a></p>
</div>
@endsection

@push('scripts')
<script>
document.getElementById('copyCodes')?.addEventListener('click', async (event) => {
    const button = event.currentTarget;
    const text = [...document.querySelectorAll('#recoveryCodes span')].map((code) => code.textContent).join('\n');
    try { await navigator.clipboard.writeText(text); button.textContent = 'Copied'; }
    catch (e) { button.textContent = 'Could not copy. Write them down.'; }
});
</script>
@endpush
