<div style="margin:16px 0;padding:16px;border:1px solid #e4e7ec;border-radius:12px;display:flex;gap:12px;align-items:center;justify-content:space-between;flex-wrap:wrap">
    <div>
        <strong>Two-step sign-in is {{ auth()->user()->hasTwoFactor() ? 'on' : 'off' }}</strong>
        <div style="color:#667085">Ask for a code from an authenticator app or your email when you sign in.</div>
    </div>
    <a class="btn btn-outline" href="{{ route('two-factor.settings') }}"><i class="fas fa-shield-halved"></i> {{ auth()->user()->hasTwoFactor() ? 'Manage' : 'Turn on' }}</a>
</div>
