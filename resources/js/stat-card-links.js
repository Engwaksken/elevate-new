/*
 * Makes every statistics card clickable.
 *
 * Cards that are already links (<a class="admin-stat">, <x-stat-card href>) are left alone.
 * Others pick the first of these that fits:
 *   1. data-href="..."              go there.
 *   2. A filter on the page         "Issued" sets Status = Issued, "Awaiting approval" picks
 *                                   Pending, and so on (the visible option name counts most);
 *                                   "Total ..." / "All ..." clears filters.
 *   3. A tab on the page            clicking opens the tab with a matching name.
 *   4. The page's list or table     clicking scrolls to it.
 * A card with none of these stays as it is. Add data-no-link to opt a card out.
 * The card whose filter is in use is marked .is-active.
 */

const CARDS = '.admin-stat, .admin-auto-stat, .eh-stat, .eh-track-card, .appt-stat, .ml-stat';
const STOP = new Set(['the', 'a', 'an', 'of', 'in', 'on', 'for', 'to', 'and', 'or', 'by', 'with', 'this', 'that', 'these',
    'year', 'month', 'week', 'today', 'quarter', 'my', 'our', 'your', 'number', 'no', 'count', 'records', 'record', 'total',
    'all', 'items', 'item', 'per', 'page', 'so', 'far', 'now', 'currently', 'current', 'statuses', 'status', 'any', 'select']);
const SYNONYMS = [
    ['pending', 'awaiting', 'submitted', 'waiting', 'review', 'reviewing', 'underreview', 'approval', 'queued'],
    ['approved', 'accepted', 'confirmed', 'granted'],
    ['rejected', 'declined', 'denied', 'failed'],
    ['open', 'active', 'ongoing', 'inprogress', 'progress', 'running', 'current'],
    ['closed', 'completed', 'complete', 'done', 'finished', 'resolved', 'passed', 'graduated'],
    ['draft', 'unsubmitted', 'notstarted'],
    ['cancelled', 'canceled', 'withdrawn', 'void'],
    ['overdue', 'late', 'expired', 'missed'],
    ['published', 'live', 'visible'],
    ['unpublished', 'hidden', 'archived'],
    ['inactive', 'suspended', 'disabled', 'blocked'],
    ['issued', 'sent'],
    ['received', 'delivered'],
    ['unpaid', 'outstanding', 'due'],
    ['unread', 'new'],
    ['read', 'seen', 'opened'],
];

function words(text) {
    return String(text || '')
        .toLowerCase()
        .replace(/in[\s_-]progress/g, 'inprogress')
        .replace(/under[\s_-]review/g, 'underreview')
        .replace(/not[\s_-]started/g, 'notstarted')
        .split(/[^a-z]+/)
        .filter((w) => w && !STOP.has(w))
        .map((w) => (w.length > 4 && w.endsWith('s') && !w.endsWith('ss') ? w.slice(0, -1) : w));
}

function synonymsOf(word) {
    const group = SYNONYMS.find((g) => g.includes(word));
    return group ? group : [word];
}

/** 3 per exact word, 1 per synonym. */
function score(labelWords, candidateWords) {
    let total = 0;
    labelWords.forEach((w) => {
        if (candidateWords.includes(w)) total += 3;
        else if (synonymsOf(w).some((s) => candidateWords.includes(s))) total += 1;
    });
    return total;
}

function isFilterForm(form) {
    if ((form.getAttribute('method') || 'get').toLowerCase() !== 'get') return false;
    if (form.closest('header, nav, .modal, dialog, [role="dialog"], .eh-admin-topbar')) return false;
    return form.querySelector('select[name]') !== null;
}

function filterTarget(label, forms) {
    const labelWords = words(label);
    if (!labelWords.length) return null;
    let best = null;
    forms.forEach((form) => {
        form.querySelectorAll('select[name]').forEach((select) => {
            if (/per_page|sort|order|direction/.test(select.name)) return;
            [...select.options].forEach((option) => {
                if (!option.value) return;
                // What people read counts double the hidden value; the same words exactly win outright.
                const textWords = words(option.textContent);
                const valueWords = words(option.value.replace(/[_-]/g, ' '));
                let s = score(labelWords, textWords) * 2 + score(labelWords, valueWords);
                if (s > 0 && textWords.join(' ') === labelWords.join(' ')) s += 20;
                if (s > 0 && (!best || s > best.score)) best = { score: s, form, name: select.name, value: option.value, text: option.textContent.trim() };
            });
        });
    });
    return best;
}

function filterUrl(form, name, value) {
    const url = new URL(form.getAttribute('action') || location.href, location.href);
    const params = new URLSearchParams(location.search);
    params.delete('page');
    if (value === null) {
        [...params.keys()].forEach((key) => { if (key !== 'per_page' && key !== 'tab') params.delete(key); });
    } else {
        params.set(name, value);
    }
    url.search = params.toString();
    url.hash = '';
    return url.toString();
}

function tabTarget(label) {
    const labelWords = words(label);
    if (!labelWords.length) return null;
    let best = null;
    document.querySelectorAll('[role="tab"], [data-eh-tab], [data-tab-target]').forEach((tab) => {
        if (tab.closest('.modal, dialog, [role="dialog"]')) return;
        const s = score(labelWords, words(tab.textContent));
        if (s >= 3 && (!best || s > best.score)) best = { score: s, tab };
    });
    return best?.tab || null;
}

function listTarget(card) {
    const grid = card.parentElement;
    const all = [...document.querySelectorAll('table, .admin-table-wrap, [data-list], .list-group')]
        .filter((el) => !el.closest('.modal, dialog, [role="dialog"], nav, aside'));
    // The first list after the cards on the page.
    return all.find((el) => grid.compareDocumentPosition(el) & Node.DOCUMENT_POSITION_FOLLOWING && !grid.contains(el)) || null;
}

function makeClickable(card, action, hint, run, active = false) {
    card.classList.add('is-clickable');
    if (active) card.classList.add('is-active');
    card.dataset.statAction = hint;
    card.setAttribute('tabindex', '0');
    card.setAttribute('role', action === 'go' ? 'link' : 'button');
    const label = card.querySelector('small, .eh-stat-label')?.textContent.trim() || '';
    const value = card.querySelector('strong, .eh-stat-value')?.textContent.trim() || '';
    card.setAttribute('aria-label', [label, value].filter(Boolean).join(': ') + '. ' + hint);
    card.title = hint;
    card.addEventListener('click', (event) => {
        if (event.target.closest('a, button, input, select, textarea, label')) return;
        run(event);
    });
    card.addEventListener('keydown', (event) => {
        if (event.target !== card || (event.key !== 'Enter' && event.key !== ' ')) return;
        event.preventDefault();
        run(event);
    });
}

function go(url, event) {
    if (event && (event.ctrlKey || event.metaKey)) window.open(url, '_blank');
    else location.href = url;
}

function scrollToEl(el) {
    el.scrollIntoView({ behavior: 'smooth', block: 'start' });
    el.classList.remove('eh-stat-flash');
    void el.offsetWidth;
    el.classList.add('eh-stat-flash');
}

function link(card, forms) {
    if (card.dataset.statLinked || card.matches('a') || card.closest('a') || card.hasAttribute('data-no-link')) return;
    if (card.querySelector('a[href], button, form')) return; // has its own actions
    card.dataset.statLinked = '1';

    if (card.dataset.href) {
        makeClickable(card, 'go', 'View', (e) => go(card.dataset.href, e));
        return;
    }

    const label = card.querySelector('small, .eh-stat-label')?.textContent || '';
    const params = new URLSearchParams(location.search);

    // The automatic "Records on page / Active filters" cards describe the list itself.
    const filter = card.matches('.admin-auto-stat') ? null : filterTarget(label, forms);
    if (filter) {
        const url = filterUrl(filter.form, filter.name, filter.value);
        makeClickable(card, 'go', 'Show ' + filter.text, (e) => go(url, e), params.get(filter.name) === filter.value);
        return;
    }

    const tab = card.matches('.admin-auto-stat') ? null : tabTarget(label);
    if (tab) {
        makeClickable(card, 'tab', 'Open ' + tab.textContent.trim().replace(/\s+/g, ' '), () => { tab.click(); scrollToEl(tab); });
        return;
    }

    if (forms.length && /^\s*(total|all)\b/i.test(label)) {
        const url = filterUrl(forms[0], null, null);
        const filtered = [...params.keys()].some((k) => !['page', 'per_page', 'tab'].includes(k) && params.get(k));
        makeClickable(card, 'go', 'Show all', (e) => go(url, e), !filtered);
        return;
    }

    const list = listTarget(card);
    if (list) {
        makeClickable(card, 'scroll', 'Show list', () => scrollToEl(list));
    }
}

function scan() {
    const forms = [...document.querySelectorAll('form')].filter(isFilterForm);
    document.querySelectorAll(CARDS).forEach((card) => link(card, forms));
}

function start() {
    scan();
    // Cards added after load (auto statistics, tabs filled in later).
    window.addEventListener('load', scan);
    window.ehStatCards = { scan };
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', start);
} else {
    start();
}
