/*
 * Popup notifications on every signed-in page.
 *
 * Checks /notifications/feed when the page opens and then about every 45 seconds (every 2
 * minutes while the tab is in the background). Each new unread notification pops up in the
 * corner with Open and Dismiss; the bell's count updates without a reload. While the tab is in
 * the background, and once the person has allowed it, the browser shows a system notification
 * instead. Each notification pops up once per browser (ids are remembered in localStorage).
 *
 * Needs <meta name="eh-notification-feed"> (partials/notification-feed-meta.blade.php).
 */

const SEEN_KEY = 'eh-notification-popups-seen';
const ASKED_KEY = 'eh-notification-popups-asked';
const VISIBLE_EVERY = 45000;
const HIDDEN_EVERY = 120000;
const AUTO_HIDE = 12000;
const MAX_TOASTS = 3;

function start() {
    const meta = document.querySelector('meta[name="eh-notification-feed"]');
    if (!meta || !window.fetch) return;

    const feedUrl = meta.content;
    const allUrl = meta.dataset.all || '/notifications';
    const csrf = meta.dataset.csrf || '';
    const onListPage = location.pathname.replace(/\/$/, '') === new URL(allUrl, location.href).pathname.replace(/\/$/, '');

    let latestId = 0;
    let timer = null;
    let stopped = false;

    const seen = new Set(readSeen());
    function readSeen() {
        try { return JSON.parse(localStorage.getItem(SEEN_KEY) || '[]'); } catch (e) { return []; }
    }
    function remember(id) {
        seen.add(id);
        try { localStorage.setItem(SEEN_KEY, JSON.stringify([...seen].slice(-100))); } catch (e) {}
    }

    // ------------------------------------------------------------------ container
    const stack = document.createElement('div');
    stack.className = 'eh-popups';
    stack.setAttribute('role', 'region');
    stack.setAttribute('aria-label', 'New notifications');
    stack.setAttribute('aria-live', 'polite');
    document.body.appendChild(stack);

    function escape(text) {
        const div = document.createElement('div');
        div.textContent = text == null ? '' : String(text);
        return div.innerHTML;
    }

    function markReadAndOpen(item) {
        const go = () => { location.href = item.url || allUrl; };
        if (!item.read_url) return go();
        const body = new FormData();
        body.append('_token', csrf);
        body.append('_method', 'PATCH');
        fetch(item.read_url, { method: 'POST', body, credentials: 'same-origin', headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
            .catch(() => {})
            .finally(go);
    }

    function close(toast) {
        if (!toast.isConnected) return;
        toast.classList.add('is-leaving');
        setTimeout(() => toast.remove(), 220);
    }

    function autoHide(toast) {
        let left = AUTO_HIDE;
        let startedAt = Date.now();
        let handle = setTimeout(() => close(toast), left);
        const pause = () => { clearTimeout(handle); left -= Date.now() - startedAt; };
        const resume = () => { startedAt = Date.now(); handle = setTimeout(() => close(toast), Math.max(3000, left)); };
        toast.addEventListener('mouseenter', pause);
        toast.addEventListener('mouseleave', resume);
        toast.addEventListener('focusin', pause);
        toast.addEventListener('focusout', resume);
    }

    function askLink() {
        if (!('Notification' in window) || Notification.permission !== 'default') return '';
        if (stack.querySelector('[data-ask]')) return ''; // one offer at a time
        try { if (localStorage.getItem(ASKED_KEY)) return ''; } catch (e) { return ''; }
        return '<button type="button" class="eh-popup__ask" data-ask>Also alert me when this tab is in the background</button>';
    }

    function toast(item) {
        const el = document.createElement('div');
        el.className = 'eh-popup';
        el.innerHTML =
            '<span class="eh-popup__icon" aria-hidden="true"><i class="fas fa-bell"></i></span>' +
            '<div class="eh-popup__body">' +
                '<strong class="eh-popup__title">' + escape(item.title) + '</strong>' +
                (item.message ? '<p class="eh-popup__text">' + escape(item.message) + '</p>' : '') +
                '<div class="eh-popup__actions">' +
                    '<button type="button" class="eh-popup__open" data-open>Open</button>' +
                    (item.time ? '<span class="eh-popup__time">' + escape(item.time) + '</span>' : '') +
                '</div>' +
                askLink() +
            '</div>' +
            '<button type="button" class="eh-popup__close" data-close aria-label="Dismiss notification"><i class="fas fa-xmark" aria-hidden="true"></i></button>';
        el.querySelector('[data-open]').addEventListener('click', () => markReadAndOpen(item));
        el.querySelector('[data-close]').addEventListener('click', () => close(el));
        el.querySelector('[data-ask]')?.addEventListener('click', (event) => {
            try { localStorage.setItem(ASKED_KEY, '1'); } catch (e) {}
            Notification.requestPermission().finally(() => event.target.remove());
        });
        if (el.querySelector('[data-ask]') === null && stack.querySelector('[data-ask]')) {
            // Keep the offer on the newest popup.
            const ask = stack.querySelector('[data-ask]');
            el.querySelector('.eh-popup__body').appendChild(ask);
        }
        stack.prepend(el);
        while (stack.children.length > MAX_TOASTS + 1) stack.lastElementChild.remove();
        requestAnimationFrame(() => el.classList.add('is-in'));
        autoHide(el);
    }

    function summary(count) {
        toast({ title: 'You have ' + count + ' new notifications', message: 'Open your notifications to see them all.', url: allUrl, read_url: null });
    }

    function systemNotification(item) {
        try {
            const n = new Notification(item.title || 'ElevateHer360', { body: item.message || '', tag: 'eh-' + item.id, icon: '/favicon.ico' });
            n.onclick = () => { window.focus(); markReadAndOpen(item); n.close(); };
        } catch (e) {}
    }

    function updateBadges(count) {
        document.querySelectorAll('a > i.fa-bell').forEach((icon) => {
            const link = icon.parentElement;
            if (link.closest('.eh-popups')) return;
            let badge = link.querySelector('.notification-count-badge');
            if (count > 0) {
                if (!badge) {
                    badge = document.createElement('span');
                    badge.className = 'notification-count-badge';
                    link.appendChild(badge);
                }
                badge.textContent = count > 99 ? '99+' : String(count);
            } else if (badge) {
                badge.remove();
            }
            const label = (link.getAttribute('aria-label') || 'Notifications').split(',')[0];
            link.setAttribute('aria-label', count > 0 ? label + ', ' + count + ' unread' : label);
        });
    }

    function show(items) {
        const fresh = items.filter((item) => !seen.has(item.id));
        fresh.forEach((item) => remember(item.id));
        if (!fresh.length || onListPage) return;
        if (document.hidden && 'Notification' in window && Notification.permission === 'granted') {
            fresh.slice(0, MAX_TOASTS).forEach(systemNotification);
            return;
        }
        if (fresh.length > MAX_TOASTS) {
            summary(fresh.length);
            return;
        }
        fresh.slice().reverse().forEach(toast);
    }

    function poll() {
        if (stopped) return;
        const url = new URL(feedUrl, location.href);
        if (latestId) url.searchParams.set('after', String(latestId));
        fetch(url, { credentials: 'same-origin', headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
            .then((response) => {
                const type = response.headers.get('content-type') || '';
                if (response.status === 401 || response.status === 403 || response.status === 419 || !type.includes('json')) {
                    stopped = true; // signed out or not allowed: stop checking
                    return null;
                }
                return response.ok ? response.json() : null;
            })
            .then((data) => {
                if (!data) return;
                latestId = Math.max(latestId, data.latest_id || 0);
                updateBadges(data.unread || 0);
                show(data.items || []);
            })
            .catch(() => {})
            .finally(schedule);
    }

    function schedule() {
        clearTimeout(timer);
        if (!stopped) timer = setTimeout(poll, document.hidden ? HIDDEN_EVERY : VISIBLE_EVERY);
    }

    document.addEventListener('visibilitychange', () => {
        if (!document.hidden) { clearTimeout(timer); poll(); }
    });

    setTimeout(poll, 1500);
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', start);
} else {
    start();
}
