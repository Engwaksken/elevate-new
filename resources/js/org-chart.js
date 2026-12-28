// Organisation chart: open and close teams, and find a person.
document.addEventListener('DOMContentLoaded', () => {
    const chart = document.querySelector('[data-oc]');
    if (!chart) return;

    const setOpen = (toggle, open) => {
        toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        toggle.closest('li')?.classList.toggle('is-closed', !open);
    };
    const toggles = [...chart.querySelectorAll('[data-oc-toggle]')];
    toggles.forEach((toggle) => toggle.addEventListener('click', () => setOpen(toggle, toggle.getAttribute('aria-expanded') !== 'true')));
    chart.querySelectorAll('[data-oc-all]').forEach((button) => button.addEventListener('click', () => {
        toggles.forEach((toggle) => setOpen(toggle, button.dataset.ocAll === 'open'));
    }));

    // Print and PDF show the chart alone, with the same teams closed as on the page.
    document.querySelectorAll('[data-oc-export]').forEach((link) => {
        const base = link.href;
        link.addEventListener('click', (event) => {
            const closed = toggles.filter((toggle) => toggle.getAttribute('aria-expanded') !== 'true').map((toggle) => toggle.dataset.ocToggle);
            link.href = closed.length ? `${base}?closed=${closed.join(',')}` : base;
            if (link.dataset.ocExport !== 'print' || event.ctrlKey || event.metaKey || event.shiftKey) return;

            event.preventDefault();
            document.querySelector('[data-oc-print-frame]')?.remove();
            const frame = document.createElement('iframe');
            frame.dataset.ocPrintFrame = '';
            frame.title = 'Org chart to print';
            frame.className = 'oc-print-frame';
            frame.addEventListener('load', () => {
                frame.contentWindow.focus();
                frame.contentWindow.print();
            });
            frame.src = link.href;
            document.body.append(frame);
        });
    });

    const scroll = chart.querySelector('.oc-scroll');
    const centre = (card) => {
        const box = card.getBoundingClientRect();
        const view = scroll.getBoundingClientRect();
        scroll.scrollLeft += box.left + box.width / 2 - (view.left + view.width / 2);
    };
    // A wide chart opens on the person at the top, not on its left edge.
    const top = scroll?.querySelector('[data-oc-card]');
    if (top) centre(top);

    const cards = [...document.querySelectorAll('[data-oc-card]')];
    chart.querySelector('[data-oc-filter]')?.addEventListener('input', (event) => {
        const wanted = event.target.value.trim().toLowerCase();
        const found = cards.filter((card) => {
            const match = wanted !== '' && card.dataset.ocSearch.includes(wanted);
            card.classList.toggle('is-match', match);
            return match;
        });
        // Open every team above a match so it can be seen.
        found.forEach((card) => {
            let item = card.closest('li')?.parentElement?.closest('li');
            while (item) {
                const toggle = item.querySelector(':scope > .oc-card [data-oc-toggle]');
                if (toggle) setOpen(toggle, true);
                item = item.parentElement?.closest('li');
            }
        });
        if (found[0] && scroll?.contains(found[0])) centre(found[0]);
    });
});
