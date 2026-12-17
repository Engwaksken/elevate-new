/*
 * Notification bell on every signed-in page.
 *
 * New notifications never open over the page: they only raise the count on the bell. Clicking
 * the bell lists the latest ones; choosing one marks it read and opens it. The count is checked
 * when the page opens, then about every 45 seconds (every 2 minutes in a background tab).
 *
 * Needs <meta name="eh-notification-feed"> (partials/notification-feed-meta.blade.php) and
 * links marked data-notification-bell. Without JavaScript the bell is a link to the full list.
 */

const VISIBLE_EVERY = 45000;
const HIDDEN_EVERY = 120000;

function start() {
    const meta = document.querySelector('meta[name="eh-notification-feed"]');
    if (!meta || !window.fetch) return;

    const feedUrl = meta.content;
    const allUrl = meta.dataset.all || '/notifications';
    const csrf = meta.dataset.csrf || '';
    const ajax = { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' };

    let timer = null;
    let stopped = false;
    let data = null;
    let failed = false;
    let openBell = null;

    // ---------------------------------------------------------------------- panel
    const panel = document.createElement('div');
    panel.className = 'eh-bell-panel';
    panel.id = 'eh-bell-panel';
    panel.hidden = true;
    panel.tabIndex = -1;
    panel.setAttribute('role', 'dialog');
    panel.setAttribute('aria-label', 'Notifications');
    document.body.appendChild(panel);

    function node(tag, className, text) {
        const el = document.createElement(tag);
        if (className) el.className = className;
        if (text != null) el.textContent = String(text);
        return el;
    }

    function patch(url) {
        const body = new FormData();
        body.append('_token', csrf);
        body.append('_method', 'PATCH');
        return fetch(url, { method: 'POST', body, credentials: 'same-origin', headers: ajax });
    }

    function openItem(item) {
        const go = () => { location.href = item.url || allUrl; };
        if (item.read || !item.read_url) return go();
        patch(item.read_url).catch(() => {}).finally(go);
    }

    function render() {
        const head = node('div', 'eh-bell-panel__head');
        head.append(node('strong', '', 'Notifications'));
        if (data?.unread > 0 && data.read_all_url) {
            const readAll = node('button', 'eh-bell-panel__link', 'Mark all as read');
            readAll.type = 'button';
            readAll.addEventListener('click', () => {
                readAll.disabled = true;
                patch(data.read_all_url).catch(() => {}).finally(() => { panel.focus(); poll(); });
            });
            head.append(readAll);
        }

        const list = node('div', 'eh-bell-panel__list');
        if (!data) {
            list.append(node('p', 'eh-bell-panel__empty', failed ? 'Notifications could not be loaded. Use "View all" below.' : 'Loading…'));
        } else if (!data.items?.length) {
            list.append(node('p', 'eh-bell-panel__empty', 'You have no notifications.'));
        } else {
            data.items.forEach((item) => {
                const row = node('button', 'eh-bell-item' + (item.read ? '' : ' is-unread'));
                row.type = 'button';
                row.append(node('strong', '', item.title));
                if (!item.read) row.append(node('span', 'sr-only', ' (unread)'));
                if (item.message) row.append(node('span', 'eh-bell-item__text', item.message));
                if (item.time) row.append(node('small', '', item.time));
                row.addEventListener('click', () => openItem(item));
                list.append(row);
            });
        }

        const all = node('a', 'eh-bell-panel__all', 'View all notifications');
        all.href = allUrl;

        panel.replaceChildren(head, list, all);
    }

    function place() {
        if (!openBell) return;
        const box = openBell.getBoundingClientRect();
        const width = panel.offsetWidth;
        const left = Math.min(Math.max(8, box.right - width), document.documentElement.clientWidth - width - 8);
        const top = box.bottom + 8;
        panel.style.left = Math.max(8, left) + 'px';
        panel.style.top = top + 'px';
        panel.style.maxHeight = Math.max(200, window.innerHeight - top - 12) + 'px';
    }

    function close(returnFocus) {
        if (!openBell) return;
        openBell.setAttribute('aria-expanded', 'false');
        if (returnFocus) openBell.focus();
        openBell = null;
        panel.hidden = true;
    }

    function open(bell) {
        close(false);
        openBell = bell;
        bell.setAttribute('aria-expanded', 'true');
        render();
        panel.hidden = false;
        place();
        panel.focus({ preventScroll: true });
        poll();
    }

    document.querySelectorAll('a[data-notification-bell]').forEach((bell) => {
        bell.setAttribute('role', 'button');
        bell.setAttribute('aria-haspopup', 'dialog');
        bell.setAttribute('aria-expanded', 'false');
        bell.setAttribute('aria-controls', panel.id);
        bell.addEventListener('click', (event) => {
            if (event.ctrlKey || event.metaKey || event.shiftKey) return; // open the full list in a new tab
            event.preventDefault();
            if (openBell === bell) close(true); else open(bell);
        });
        bell.addEventListener('keydown', (event) => {
            if (event.key === ' ') { event.preventDefault(); bell.click(); }
        });
    });

    document.addEventListener('click', (event) => {
        // composedPath: a re-rendered row is no longer inside the panel by the time this runs.
        const path = event.composedPath();
        if (openBell && !path.includes(panel) && !path.includes(openBell)) close(false);
    });
    document.addEventListener('keydown', (event) => { if (event.key === 'Escape') close(true); });
    window.addEventListener('resize', place);
    window.addEventListener('scroll', place, { passive: true });

    // ---------------------------------------------------------------------- count
    function updateBadges(count) {
        document.querySelectorAll('a[data-notification-bell]').forEach((bell) => {
            let badge = bell.querySelector('.notification-count-badge');
            if (count > 0) {
                if (!badge) {
                    badge = node('span', 'notification-count-badge');
                    bell.appendChild(badge);
                }
                badge.textContent = count > 99 ? '99+' : String(count);
            } else if (badge) {
                badge.remove();
            }
            bell.setAttribute('aria-label', count > 0 ? 'Notifications, ' + count + ' unread' : 'Notifications');
        });
    }

    function poll() {
        if (stopped) return;
        clearTimeout(timer);
        fetch(feedUrl, { credentials: 'same-origin', headers: ajax })
            .then((response) => {
                const type = response.headers.get('content-type') || '';
                if (response.status === 401 || response.status === 403 || response.status === 419 || (response.ok && !type.includes('json'))) {
                    stopped = true; // signed out or not allowed: stop checking
                }
                if (stopped || !response.ok) throw new Error('feed unavailable');
                return response.json();
            })
            .then((fresh) => {
                const changed = JSON.stringify(fresh) !== JSON.stringify(data);
                data = fresh;
                failed = false;
                updateBadges(fresh.unread || 0);
                if (openBell && changed) refresh();
            })
            .catch(() => {
                failed = true;
                if (openBell && !data) refresh();
            })
            .finally(schedule);
    }

    /** Redraw the open panel without losing the reader's place. */
    function refresh() {
        const focused = [...panel.querySelectorAll('button, a')].indexOf(document.activeElement);
        const scroll = panel.querySelector('.eh-bell-panel__list')?.scrollTop || 0;
        render();
        panel.querySelector('.eh-bell-panel__list').scrollTop = scroll;
        if (focused >= 0) ([...panel.querySelectorAll('button, a')][focused] || panel).focus({ preventScroll: true });
        place();
    }

    function schedule() {
        clearTimeout(timer);
        if (!stopped) timer = setTimeout(poll, document.hidden ? HIDDEN_EVERY : VISIBLE_EVERY);
    }

    document.addEventListener('visibilitychange', () => { if (!document.hidden) poll(); });

    setTimeout(poll, 1500);
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', start);
} else {
    start();
}
