{{-- Shared by the sign-in pages and the fingerprint page. Nothing shows on devices that cannot do it. --}}
@once
<script>
window.ehPasskey = (() => {
    const bytes = (text) => Uint8Array.from(atob(text.replace(/-/g, '+').replace(/_/g, '/')), (c) => c.charCodeAt(0));
    const text = (buffer) => btoa(Array.from(new Uint8Array(buffer), (b) => String.fromCharCode(b)).join('')).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
    const post = async (url, body) => {
        let response;
        try {
            response = await fetch(url, {
                method: 'POST', credentials: 'same-origin',
                headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': @json(csrf_token())},
                body: JSON.stringify(body || {}),
            });
        } catch (e) { throw new Error('You seem to be offline. Check your internet and try again.'); }
        const data = await response.json().catch(() => ({}));
        if (response.ok) return data;
        if (response.status === 419) throw new Error('This page has been open too long. Refresh it and try again.');
        if (response.status === 429) throw new Error('Too many tries. Wait a minute and try again.');
        throw new Error(response.status === 422 && data.message ? data.message : 'Something went wrong. Please use your password.');
    };
    return {
        async supported() {
            try {
                return !!window.PublicKeyCredential && 'getPublicKey' in (window.AuthenticatorAttestationResponse?.prototype || {})
                    && await PublicKeyCredential.isUserVerifyingPlatformAuthenticatorAvailable();
            } catch (e) { return false; }
        },
        async add(password, name) {
            const options = await post(@json(route('passkeys.register.options')), {current_password: password});
            options.challenge = bytes(options.challenge);
            options.user.id = bytes(options.user.id);
            options.excludeCredentials = options.excludeCredentials.map((c) => ({...c, id: bytes(c.id)}));
            let made;
            try { made = await navigator.credentials.create({publicKey: options}); }
            catch (e) {
                throw new Error(e.name === 'InvalidStateError' ? 'This device is already set up.' : 'The fingerprint check was cancelled or timed out. Please try again.');
            }
            const key = made.response.getPublicKey();
            if (!key) throw new Error('This device uses a kind of key we cannot accept. Use your password instead.');
            return post(@json(route('passkeys.store')), {
                id: text(made.rawId), clientDataJSON: text(made.response.clientDataJSON),
                authenticatorData: text(made.response.getAuthenticatorData()), publicKey: text(key), name,
            });
        },
        async signIn() {
            const options = await post(@json(route('passkeys.login.options')));
            options.challenge = bytes(options.challenge);
            let found;
            try { found = await navigator.credentials.get({publicKey: options}); }
            catch (e) { throw new Error('No fingerprint was used. If you have not set it up on this device, sign in with your password, then turn it on in your profile.'); }
            return post(@json(route('passkeys.login')), {
                id: text(found.rawId), clientDataJSON: text(found.response.clientDataJSON),
                authenticatorData: text(found.response.authenticatorData), signature: text(found.response.signature),
            });
        },
    };
})();
</script>
@endonce
