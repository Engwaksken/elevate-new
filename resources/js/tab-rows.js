// Tab rows scroll sideways when they do not fit (resources/css/tabs.css). This keeps
// the open tab in view and fades the edge that has more tabs behind it.
const ROWS = '.admin-tab-nav,.admin-tabs,.eh-tab-nav,.eh-detail-tabs,.eh-profile-tabs,.appraisal-kra-tabs,.appraisal-admin-kra-tabs,.pa-tabs,.st-tabs,.es-tabs,.appt-tabs,.notification-tabs,.icm-tabs,.mc-tabs,.calendar-view-tabs';
const OPEN = '.active,.is-active,[aria-current="page"],[aria-selected="true"]';

document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll(ROWS).forEach((row) => {
        const fade = () => {
            row.classList.toggle('tabs-more-left', row.scrollLeft > 2);
            row.classList.toggle('tabs-more-right', row.scrollLeft + row.clientWidth < row.scrollWidth - 2);
        };
        // Moves only the row, never the page.
        const reveal = (tab, behavior) => {
            if (!tab || row.scrollWidth <= row.clientWidth) return;
            const box = row.getBoundingClientRect();
            const item = tab.getBoundingClientRect();
            row.scrollBy({ left: item.left - box.left - (box.width - item.width) / 2, behavior });
        };

        row.addEventListener('scroll', fade, { passive: true });
        row.addEventListener('click', (event) => {
            const tab = event.target.closest('a,button');
            if (tab && row.contains(tab)) reveal(tab, 'smooth');
        });
        // Also runs once at the start, and when a row inside a closed dialog or tab is first shown.
        new ResizeObserver(() => {
            reveal(row.querySelector(OPEN), 'instant');
            fade();
        }).observe(row);
    });
});

// Tabs inside an asset or workplan: show the pane named by the button.
document.addEventListener('click', (event) => {
    const button = event.target.closest('[data-admin-tabs] [data-admin-tab]');
    if (!button) return;
    const panes = [...document.querySelectorAll('[data-admin-pane]')];
    button.closest('[data-admin-tabs]').querySelectorAll('[data-admin-tab]').forEach((tab) => {
        const open = tab === button;
        tab.classList.toggle('active', open);
        tab.setAttribute('aria-selected', open ? 'true' : 'false');
        panes.find((pane) => pane.dataset.adminPane === tab.dataset.adminTab)?.classList.toggle('active', open);
    });
});
