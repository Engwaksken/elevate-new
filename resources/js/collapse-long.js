/*
 * Collapse and expand long content on every page.
 *
 * 1. Long text (report sections, comments, descriptions, feedback): anything longer than about
 *    seven lines is cut to five, with a fade and a "Show more" button.
 * 2. Long cards (.admin-panel, .card, ...): cards still taller than 640px after that are cut to
 *    380px with a fade and a "Show all" button underneath.
 *
 * Left alone: forms, tables and lists with pagination, page-wrapper cards (with an <h1>),
 * editors, modals, navigation, reading pages (lessons, policies, library, legal text) and
 * anything inside [data-no-collapse]. Force it on with [data-collapse-text] (text) or
 * [data-collapse] (card, optional data-collapse-height="px").
 *
 * Content inside tabs that are hidden at load is checked again after any click.
 */

const TEXT = 'p, dd, blockquote, .whitespace-pre-line, .whitespace-pre-wrap, [style*="pre-wrap"], [style*="pre-line"], [data-collapse-text]';
const CARDS = '.admin-panel, .card, .eh-support-card, .impact-card, .icm-card, .icm-panel, .ws-card, [data-collapse]';
const SKIP = [
    'nav', 'aside', 'header', 'footer', 'form', 'dialog', '[role="dialog"]', '.modal', '[contenteditable]',
    '.tox', '.ql-editor', '.CodeMirror', 'article', '.lesson-content', '.lesson-body', '.library-reader',
    '.policy-content', '.policy-body', '.legal-content', '.cms-content', '.eh-clamp', '[data-no-collapse]',
].join(',');
const CARD_BLOCKERS = 'h1, table, .pagination, nav, input:not([type="hidden"]), textarea, select, iframe, video, [data-tt-panel]';

const TEXT_LINES_MIN = 7;   // collapse only text longer than this many lines
const TEXT_LINES_SHOWN = 5;
const CARD_MIN = 640;
const CARD_SHOWN = 380;

let uid = 0;

function lineHeight(el) {
    const style = getComputedStyle(el);
    const lh = parseFloat(style.lineHeight);
    return Number.isFinite(lh) ? lh : parseFloat(style.fontSize) * 1.5;
}

function makeButton(target, kind) {
    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'eh-clamp-toggle eh-clamp-toggle--' + kind;
    if (!target.id) target.id = 'eh-clamp-' + (++uid);
    button.setAttribute('aria-controls', target.id);
    button.setAttribute('aria-expanded', 'false');
    const labels = kind === 'card' ? ['Show all', 'Show less'] : ['Show more', 'Show less'];
    const render = (open) => {
        button.innerHTML = '<span>' + (open ? labels[1] : labels[0]) + '</span><i class="fas fa-chevron-down" aria-hidden="true"></i>';
        button.setAttribute('aria-expanded', String(open));
        button.classList.toggle('is-open', open);
    };
    render(false);
    button.addEventListener('click', () => {
        const open = !target.classList.contains('is-expanded');
        target.classList.toggle('is-expanded', open);
        render(open);
        if (!open) {
            const top = target.getBoundingClientRect().top;
            if (top < 0) target.scrollIntoView({ block: 'start', behavior: 'smooth' });
        }
    });
    return button;
}

function clampText(el) {
    if (el.dataset.ehClamp || el.closest(SKIP) && !el.hasAttribute('data-collapse-text')) return;
    if (!el.offsetParent || el.querySelector(TEXT)) return; // hidden now, or a wrapper of other text
    if ((el.textContent || '').trim().length < 280 && !el.hasAttribute('data-collapse-text')) {
        el.dataset.ehClamp = 'short';
        return;
    }
    const lh = lineHeight(el);
    if (el.scrollHeight < lh * TEXT_LINES_MIN) {
        el.dataset.ehClamp = 'short';
        return;
    }
    el.dataset.ehClamp = 'text';
    el.style.setProperty('--eh-clamp-height', Math.round(lh * TEXT_LINES_SHOWN) + 'px');
    el.classList.add('eh-clamp', 'eh-clamp--text');
    el.insertAdjacentElement('afterend', makeButton(el, 'text'));
}

function clampCard(card) {
    if (card.dataset.ehClamp) return;
    const forced = card.hasAttribute('data-collapse');
    if (!forced && (card.closest(SKIP) || card.querySelector(CARD_BLOCKERS) || card.querySelector(CARDS))) return;
    if (!card.offsetParent) return;
    const shown = parseInt(card.dataset.collapseHeight, 10) || CARD_SHOWN;
    if (card.scrollHeight < Math.max(CARD_MIN, shown + 160)) {
        card.dataset.ehClamp = 'short';
        return;
    }
    card.dataset.ehClamp = 'card';
    card.style.setProperty('--eh-clamp-height', shown + 'px');
    card.classList.add('eh-clamp', 'eh-clamp--card');
    const body = document.createElement('div');
    body.className = 'eh-clamp-body';
    while (card.firstChild) body.appendChild(card.firstChild);
    card.appendChild(body);
    const bar = document.createElement('div');
    bar.className = 'eh-clamp-bar';
    bar.appendChild(makeButton(card, 'card'));
    card.appendChild(bar);
}

function scan(root = document) {
    // Text first, so a report's sections each shorten on their own; then any card still too tall.
    root.querySelectorAll(TEXT).forEach(clampText);
    root.querySelectorAll(CARDS).forEach(clampCard);
}

function openForHash() {
    if (!location.hash) return;
    let target = null;
    try { target = document.querySelector(location.hash); } catch (e) { return; }
    const clamp = target?.closest('.eh-clamp:not(.is-expanded)');
    if (clamp) {
        const button = clamp.querySelector(':scope > .eh-clamp-bar > .eh-clamp-toggle') || clamp.nextElementSibling;
        button?.click();
    }
}

function start() {
    scan();
    openForHash();
    window.addEventListener('hashchange', openForHash);
    // Tabs and accordions reveal hidden content on click: check again once it has laid out.
    let pending = null;
    document.addEventListener('click', (event) => {
        if (event.target.closest('.eh-clamp-toggle')) return;
        clearTimeout(pending);
        pending = setTimeout(() => scan(), 120);
    }, true);
    window.addEventListener('load', () => scan());
    window.ehCollapse = { scan };
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', start);
} else {
    start();
}
