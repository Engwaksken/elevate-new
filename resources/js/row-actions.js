// Table actions behind one "three dots" button, on every page.
//
// Pages keep writing plain links, buttons and forms in their Actions column. This moves
// them into a menu inside the same cell, so page scripts, confirmations and form posts
// keep working. The menu uses the browser's popover layer, so scrolling tables and
// sticky columns cannot cut it off. Without popover support the buttons stay as they were.
// Opt out with data-no-row-menu on the table or cell.

const CONTROL = 'a[href], button, form, details';
const FIELD = 'input:not([type="hidden"]), select, textarea';
let menuCount = 0;

const clean = (value) => (value || '').replace(/\s+/g, ' ').trim();

function actionColumn(table) {
    const headers = [...table.querySelectorAll(':scope > thead > tr:last-child > th')];
    const named = headers.findIndex((th) => th.classList.contains('table-actions') || /^(actions?|manage)$/i.test(clean(th.textContent)));
    if (named >= 0) return { index: named, count: headers.length, named: true };

    // Some tables leave the heading of the last column empty.
    const last = headers[headers.length - 1];
    if (last && table.classList.contains('admin-table') && clean(last.textContent) === '' && !last.querySelector('input')) {
        return { index: headers.length - 1, count: headers.length, named: false };
    }
    return null;
}

function label(control) {
    const hidden = control.querySelector('.sr-only');
    const visible = control.cloneNode(true);
    visible.querySelectorAll('.sr-only').forEach((node) => node.remove());
    if (clean(visible.textContent)) return;

    const text = clean(control.title) || clean(control.getAttribute('aria-label')) || clean(hidden?.textContent);
    if (!text) return;
    const span = document.createElement('span');
    span.className = 'row-menu-label';
    span.textContent = text;
    control.append(span);
}

function buildMenu(cell) {
    if (cell.dataset.rowMenu || cell.closest('[data-no-row-menu]') || cell.querySelector('.dl-dropdown')) return;

    const controls = [...cell.querySelectorAll(CONTROL)].filter((control) => {
        if (control.closest('.eh-modal, .eh-global-modal')) return false;
        const outer = control.parentElement.closest(CONTROL);
        return !outer || !cell.contains(outer);
    });
    if (!controls.length) return;
    cell.dataset.rowMenu = '1';

    const row = cell.parentElement;
    const title = clean((row.querySelector('td strong') || [...row.cells].find((other) => other !== cell && clean(other.textContent)))?.textContent).slice(0, 80);

    const menu = document.createElement('div');
    menu.className = 'row-menu';
    menu.id = `row-menu-${++menuCount}`;
    menu.setAttribute('popover', 'auto');

    const toggle = document.createElement('button');
    toggle.type = 'button';
    toggle.className = 'row-menu-toggle';
    toggle.title = 'Actions';
    toggle.setAttribute('aria-label', title ? `Actions for ${title}` : 'Actions');
    toggle.setAttribute('aria-haspopup', 'true');
    toggle.setAttribute('aria-expanded', 'false');
    toggle.setAttribute('aria-controls', menu.id);
    toggle.setAttribute('popovertarget', menu.id);
    toggle.innerHTML = '<i class="fas fa-ellipsis-vertical" aria-hidden="true"></i>';

    const host = controls[0].parentElement.closest('.action-group') || cell;
    controls.forEach((control) => {
        // Nested dialogs stay in the page: inside a closed menu they could not open.
        control.querySelectorAll('.eh-modal').forEach((modal) => cell.append(modal));
        [control, ...control.querySelectorAll('a[href], button, summary')].forEach((item) => {
            if (!item.matches('form, details')) label(item);
        });
        if (control.matches('form') && control.querySelector(FIELD)) control.classList.add('row-menu-form');
        menu.append(control);
    });
    // Separators and wrappers that only held the buttons.
    [...cell.querySelectorAll('p, div')].forEach((node) => {
        if (node !== host && !node.closest('.row-menu, .eh-modal') && !clean(node.textContent) && !node.querySelector('*')) node.remove();
    });
    [...cell.childNodes].forEach((node) => {
        if (node.nodeType === Node.TEXT_NODE && /^[\s·•|-]*$/.test(node.textContent)) node.remove();
    });

    host.append(toggle, menu);
    cell.classList.add('has-row-menu');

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
    const onResize = () => { if (menu.contains(document.activeElement) && document.activeElement.matches(FIELD)) place(); else close(); };
    const closeOnScroll = (event) => { if (!menu.contains(event.target)) close(); };

    menu.addEventListener('toggle', (event) => {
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
    // Opening "Edit" or "Replace" inside the menu changes its size.
    menu.addEventListener('toggle', (event) => { if (event.target !== menu && menu.matches(':popover-open')) place(); }, true);
    menu.addEventListener('click', (event) => {
        const item = event.target.closest('a[href], button');
        // A form with fields stays open until it is really sent, so the browser can point at a missing field.
        if (item && !item.closest('form')?.querySelector(FIELD)) close();
    });
    menu.addEventListener('submit', close);
    menu.addEventListener('keydown', (event) => {
        if (!['ArrowDown', 'ArrowUp'].includes(event.key) || event.target.matches(FIELD)) return;
        const items = [...menu.querySelectorAll('a[href], button:not([disabled]), summary')].filter((item) => item.offsetParent !== null);
        if (!items.length) return;
        event.preventDefault();
        const step = event.key === 'ArrowDown' ? 1 : -1;
        items[(items.indexOf(document.activeElement) + step + items.length) % items.length].focus();
    });
}

function enhance(table) {
    if (table.dataset.rowMenus || table.closest('[data-no-row-menu]')) return;
    const column = actionColumn(table);
    if (!column) return;
    table.dataset.rowMenus = '1';

    const run = (body) => [...body.rows].forEach((row) => {
        if (row.cells.length !== column.count) return; // empty-state and detail rows span columns
        const cell = row.cells[column.index];
        // In a table that is itself a form (budget lines, KRAs), the last column removes a line: leave it.
        if (!column.named && row.querySelector('input:not([type="hidden"]):not([type="checkbox"]), select, textarea')) return;
        buildMenu(cell);
    });
    [...table.tBodies].forEach((body) => {
        run(body);
        new MutationObserver(() => run(body)).observe(body, { childList: true });
    });
}

document.addEventListener('DOMContentLoaded', () => {
    if (!('popover' in HTMLElement.prototype)) return;
    document.querySelectorAll('table').forEach(enhance);
});
