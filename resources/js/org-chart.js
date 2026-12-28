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
