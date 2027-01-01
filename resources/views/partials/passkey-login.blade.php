<div id="passkeyLogin" hidden style="margin-top:14px">
    <button type="button" id="passkeyLoginButton" class="btn btn-outline" style="width:100%;display:inline-flex;align-items:center;justify-content:center;gap:10px"><i class="fas fa-fingerprint" aria-hidden="true"></i> <span>Sign in with fingerprint</span></button>
    <p id="passkeyLoginMessage" role="alert" style="margin:8px 0 0;color:#b42318;font-size:.9rem;text-align:center"></p>
</div>
@include('partials.passkey-script')
<script>
(async () => {
    if (!await ehPasskey.supported()) return;
    const button = document.getElementById('passkeyLoginButton');
    const message = document.getElementById('passkeyLoginMessage');
    document.getElementById('passkeyLogin').hidden = false;
    button.addEventListener('click', async () => {
        button.disabled = true;
        message.textContent = '';
        try { location.assign((await ehPasskey.signIn()).redirect); }
        catch (e) { message.textContent = e.message; button.disabled = false; }
    });
})();
</script>
