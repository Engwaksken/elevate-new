@extends(auth()->user()->isStaff() ? 'layouts.admin' : 'layouts.app')

@section('title','Fingerprint Sign-In')

@section('content')
<style>
.pk-wrap{max-width:760px;margin:0 auto;padding:20px 16px 40px}
.pk-card{background:#fff;border:1px solid #e4e7ec;border-radius:14px;padding:22px;margin-top:16px}
.pk-card h2{margin:0 0 6px;font-size:1.15rem}
.pk-card p{margin:0 0 12px;color:#475467}
.pk-field{margin:14px 0;max-width:360px}
.pk-field label{display:block;font-weight:700;margin-bottom:6px}
.pk-field input{width:100%;padding:10px 12px;border:1px solid #d0d5dd;border-radius:10px;font:inherit}
.pk-device{display:flex;gap:12px;align-items:center;justify-content:space-between;flex-wrap:wrap;border-top:1px solid #e4e7ec;padding:12px 0}
.pk-device small{display:block;color:#667085}
</style>
<div class="pk-wrap">
    <h1>Fingerprint sign-in</h1>
    <p>Sign in with your fingerprint, face or screen lock instead of typing your password. Your fingerprint stays on your device and is never sent to us.</p>

    @include('partials.form-feedback')

    @if($passkeys->isNotEmpty())
        <section class="pk-card">
            <h2>Your devices</h2>
            @foreach($passkeys as $passkey)
                <div class="pk-device">
                    <div><strong>{{ $passkey->name }}</strong><small>Added {{ $passkey->created_at->format('d M Y') }}. {{ $passkey->last_used_at ? 'Last used '.$passkey->last_used_at->format('d M Y H:i').'.' : 'Not used yet.' }}</small></div>
                    <form method="POST" action="{{ route('passkeys.destroy', $passkey->id) }}">@csrf @method('DELETE')<button class="btn btn-outline btn-sm" aria-label="Remove {{ $passkey->name }}"><i class="fas fa-trash"></i> Remove</button></form>
                </div>
            @endforeach
        </section>
    @endif

    <section class="pk-card">
        <h2>Add this device</h2>
        <p id="pkUnsupported">This device or browser cannot sign in with a fingerprint. Set up a fingerprint, face or screen lock in your device settings, or open this page in an up-to-date Chrome, Edge or Safari on your own phone.</p>
        <form id="pkForm" hidden>
            <p>Only add a phone or computer that is yours. Anyone who can unlock it could sign in as you.</p>
            <div class="pk-field"><label for="pkName">Name for this device</label><input id="pkName" maxlength="80" required></div>
            <div class="pk-field"><label for="pkPassword">Your password</label><input id="pkPassword" type="password" autocomplete="current-password" required></div>
            <p id="pkMessage" role="alert" style="color:#b42318"></p>
            <button class="btn btn-primary" id="pkButton"><i class="fas fa-fingerprint"></i> Turn on for this device</button>
        </form>
    </section>
    <p style="margin-top:18px;color:#475467">Changing your password removes all devices here, so add them again afterwards.</p>
    <p><a href="{{ route($user->isStaff() ? 'admin.profile.edit' : 'profile.edit') }}">Back to my profile</a></p>
</div>
@include('partials.passkey-script')
<script>
(async () => {
    if (!await ehPasskey.supported()) return;
    document.getElementById('pkUnsupported').hidden = true;
    const form = document.getElementById('pkForm');
    form.hidden = false;
    const agent = navigator.userAgent;
    document.getElementById('pkName').value = /iPhone/.test(agent) ? 'My iPhone' : /iPad/.test(agent) ? 'My iPad' : /Android/.test(agent) ? 'My Android phone' : /Windows/.test(agent) ? 'My Windows computer' : /Mac/.test(agent) ? 'My Mac' : 'My device';
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        const button = document.getElementById('pkButton');
        const message = document.getElementById('pkMessage');
        button.disabled = true;
        message.textContent = '';
        try { location.assign((await ehPasskey.add(document.getElementById('pkPassword').value, document.getElementById('pkName').value)).redirect); }
        catch (e) { message.textContent = e.message; button.disabled = false; }
    });
})();
</script>
@endsection
