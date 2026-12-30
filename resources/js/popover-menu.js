// Behaviour shared by every three-dots menu (table rows, and export / import on page headers):
// placed next to its button, closes on scroll, arrow keys move between the choices.

export const MENU_FIELD = 'input:not([type="hidden"]), select, textarea';

export function wireMenu(toggle, menu) {
    const place = () => {
        const button = toggle.getBoundingClientRect();
        const gap = 4;
        const below = window.innerHeight - button.bottom - gap - 8;
        const above = button.top - gap - 8;
        const height = menu.scrollHeight + 2;
        const up = height > below && above > below;
        menu.style.maxHeight = `${Math.max(120, up ? above : below)}px`;
        const shown = menu.getBoundingClientRect();
        menu.style.left = `${Math.max(8, Math.min(button.right - shown.width, window.innerWidth - shown.width - 8))}px`;
        menu.style.top = `${up ? button.top - gap - shown.height : button.bottom + gap}px`;
    };
    const close = () => { if (menu.matches(':popover-open')) menu.hidePopover(); };
    // A phone keyboard opening for a field in the menu also counts as a resize: stay open then.
    const onResize = () => { if (menu.contains(document.activeElement) && document.activeElement.matches(MENU_FIELD)) place(); else close(); };
    const closeOnScroll = (event) => { if (!menu.contains(event.target)) close(); };

    menu.addEventListener('toggle', (event) => {
        if (event.target !== menu) return;
        const open = event.newState === 'open';
        toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        if (open) {
            place();
            window.addEventListener('scroll', closeOnScroll, true);
            window.addEventListener('resize', onResize);
            menu.querySelector('a[href], button:not([disabled]), summary')?.focus({ preventScroll: true });
        } else {
            window.removeEventListener('scroll', closeOnScroll, true);
            window.removeEventListener('resize', onResize);
        }
    });
    // Opening "Edit", "Replace" or "Columns" inside the menu changes its size.
    menu.addEventListener('toggle', (event) => { if (event.target !== menu && menu.matches(':popover-open')) place(); }, true);
    menu.addEventListener('click', (event) => {
        const item = event.target.closest('a[href], button');
        // A form with fields stays open until it is really sent, so the browser can point at a missing field.
        if (item && !item.closest('form')?.querySelector(MENU_FIELD)) close();
    });
    menu.addEventListener('submit', close);
    menu.addEventListener('keydown', (event) => {
        if (!['ArrowDown', 'ArrowUp'].includes(event.key) || event.target.matches(MENU_FIELD)) return;
        const items = [...menu.querySelectorAll('a[href], button:not([disabled]), summary')].filter((item) => item.offsetParent !== null);
        if (!items.length) return;
        event.preventDefault();
        const step = event.key === 'ArrowDown' ? 1 : -1;
        items[(items.indexOf(document.activeElement) + step + items.length) % items.length].focus();
    });
}

// Menus written in the page itself: <x-export-buttons>.
document.addEventListener('DOMContentLoaded', () => {
    if (!('popover' in HTMLElement.prototype)) return;
    document.querySelectorAll('[data-tools-menu]').forEach((menu) => {
        const toggle = document.querySelector(`[popovertarget="${menu.id}"]`);
        if (toggle) wireMenu(toggle, menu);
    });
});
