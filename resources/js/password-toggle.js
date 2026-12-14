// Show/hide ("eye") toggle for every password field on the site.
// Pages that already render their own toggle (login, register, reset, profile) are left alone;
// any other <input type="password"> gets wrapped and given a button automatically.
const hasOwnToggle = (input) => {
    if (input.id && document.querySelector(`[data-password-toggle="${CSS.escape(input.id)}"]`)) return true;
    const parent = input.parentElement;
    return !!parent?.querySelector('.password-toggle, .eh-auth-password-toggle, [data-password-toggle]');
};

const setState = (button, input, visible) => {
    input.type = visible ? 'text' : 'password';
    button.setAttribute('aria-pressed', visible ? 'true' : 'false');
    button.setAttribute('aria-label', visible ? 'Hide password' : 'Show password');
    button.title = visible ? 'Hide password' : 'Show password';
    button.innerHTML = `<i class="fas ${visible ? 'fa-eye-slash' : 'fa-eye'}" aria-hidden="true"></i>`;
};

const enhance = (input) => {
    if (input.dataset.pwToggleReady || hasOwnToggle(input)) return;
    input.dataset.pwToggleReady = '1';
    input.classList.add('pw-has-toggle');

    const wrap = document.createElement('div');
    wrap.className = 'password-wrap';
    input.parentNode.insertBefore(wrap, input);
    wrap.appendChild(input);

    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'password-toggle';
    button.dataset.pwAuto = '1';
    setState(button, input, false);
    button.addEventListener('click', () => {
        setState(button, input, input.type === 'password');
        input.focus();
    });
    wrap.appendChild(button);

    // Never submit or leave a password showing as plain text after the form is sent.
    input.form?.addEventListener('submit', () => setState(button, input, false));
};

const scan = (root = document) => root.querySelectorAll('input[type="password"]').forEach(enhance);

document.addEventListener('DOMContentLoaded', () => {
    scan();
    // Fields added later (modals, dynamic forms).
    new MutationObserver((mutations) => {
        for (const m of mutations) {
            m.addedNodes.forEach((node) => {
                if (node.nodeType !== 1) return;
                if (node.matches?.('input[type="password"]')) enhance(node);
                else if (node.querySelector) scan(node);
            });
        }
    }).observe(document.body, { childList: true, subtree: true });
});
