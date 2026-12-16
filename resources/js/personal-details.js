// Gender / PWD fields (partials/personal-details-fields): the type of impairment
// is asked for only when "Person with disability" is Yes.
function sync(details) {
    const form = details.closest('form');
    const isPwd = form?.querySelector('[data-pwd-select]')?.value === '1';
    const fieldset = details.querySelector('fieldset');
    const boxes = [...details.querySelectorAll('input[type="checkbox"]')];
    const otherWrap = details.querySelector('[data-pwd-other]');
    const otherTicked = boxes.some((box) => box.value === 'other' && box.checked);
    const required = fieldset.hasAttribute('data-pwd-required');

    details.hidden = !isPwd;
    fieldset.disabled = !isPwd;
    otherWrap.hidden = !otherTicked;
    otherWrap.querySelector('input').required = otherTicked && required;
    boxes[0]?.setCustomValidity(isPwd && required && !boxes.some((box) => box.checked) ? 'Choose the type of impairment.' : '');
}

document.addEventListener('change', (event) => {
    const details = event.target.matches('[data-pwd-select], [data-pwd-details] input')
        && event.target.closest('form')?.querySelector('[data-pwd-details]');
    if (details) sync(details);
});

function syncAll() { document.querySelectorAll('[data-pwd-details]').forEach(sync); }
if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', syncAll); else syncAll();
