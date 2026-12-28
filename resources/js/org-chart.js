// Organisation chart: open and close teams, and find a person.
document.addEventListener('DOMContentLoaded', () => {
    const chart = document.querySelector('[data-oc]');
    if (!chart) return;

    const setOpen = (toggle, open) => {
        toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        toggle.closest('li')?.classList.toggle('is-closed', !open);
    };
    const toggles = [...chart.querySelectorAll('[data-oc-toggle]')];
    const isOpen = (toggle) => toggle.getAttribute('aria-expanded') === 'true';
    const closedTeams = () => toggles.filter((toggle) => !isOpen(toggle)).map((toggle) => toggle.dataset.ocToggle);

    // Wide screens: the A4 pages of the PDF, one at a time and scaled to fit the window.
    const holder = chart.querySelector('[data-oc-pages]');
    const pager = chart.querySelector('[data-oc-pager]');
    const select = chart.querySelector('[data-oc-select]');
    const pages = () => (holder ? [...holder.querySelectorAll('[data-oc-page]')] : []);
    let current = '';
    let wanted = '';
    let loading = null;

    const fit = () => {
        if (!holder?.clientWidth) return;
        const full = document.fullscreenElement === chart;
        // In full screen the search bar stays above the page; otherwise only the site's top bar does.
        const above = full ? holder.getBoundingClientRect().top - chart.getBoundingClientRect().top + 24 : 88;
        const scale = Math.min((holder.clientWidth - 2) / 1122, Math.max(320, window.innerHeight - above) / 793);
        pages().forEach((page) => page.style.setProperty('--oc-fit', scale.toFixed(4)));
    };
    const show = (key) => {
        const all = pages();
        if (!all.length) return;
        const index = Math.max(0, all.findIndex((page) => page.dataset.ocPage === key));
        current = all[index].dataset.ocPage;
        all.forEach((page, i) => { page.hidden = i !== index; });
        select.value = String(index);
        pager.querySelector('[data-oc-step="-1"]').disabled = index === 0;
        pager.querySelector('[data-oc-step="1"]').disabled = index === all.length - 1;
    };
    // Marks the people searched for and turns to the first page that has one.
    const mark = () => {
        let first = null;
        holder?.querySelectorAll('[data-oc-found]').forEach((card) => {
            const match = wanted !== '' && card.dataset.ocFound.includes(wanted);
            card.classList.toggle('is-match', match);
            if (match) first ??= card.closest('[data-oc-page]').dataset.ocPage;
        });
        if (first !== null) show(first);
    };
    const setUpPages = () => {
        const all = pages();
        if (!all.length) return;
        select.replaceChildren(...all.map((page, i) => new Option(all.length > 1 ? `${i + 1}. ${page.dataset.ocLabel}` : page.dataset.ocLabel, String(i))));
        pager.hidden = all.length < 2;
        show(current);
        fit();
        mark();
    };
    const reload = async () => {
        if (!holder) return;
        loading?.abort();
        const request = loading = new AbortController();
        holder.classList.add('is-loading');
        try {
            const url = new URL(holder.dataset.ocUrl);
            url.searchParams.set('closed', closedTeams().join(','));
            const response = await fetch(url, { signal: request.signal, headers: { 'X-Requested-With': 'XMLHttpRequest' } });
            if (!response.ok || response.redirected) throw new Error('The chart could not be loaded.');
            holder.innerHTML = await response.text();
            setUpPages();
        } catch (error) {
            // Signed out or offline: opening the page again says which.
            if (error.name !== 'AbortError') window.location.reload();
        } finally {
            if (loading === request) holder.classList.remove('is-loading');
        }
    };

    toggles.forEach((toggle) => toggle.addEventListener('click', () => {
        setOpen(toggle, !isOpen(toggle));
        reload();
    }));
    chart.querySelectorAll('[data-oc-all]').forEach((button) => button.addEventListener('click', () => {
        toggles.forEach((toggle) => setOpen(toggle, button.dataset.ocAll === 'open'));
        reload();
    }));
    holder?.addEventListener('click', (event) => {
        const go = event.target.closest('[data-oc-goto]');
        const change = event.target.closest('[data-oc-switch]');
        if (go) show(go.dataset.ocGoto);
        if (change) toggles.find((toggle) => toggle.dataset.ocToggle === change.dataset.ocSwitch)?.click();
    });
    select?.addEventListener('change', () => show(pages()[Number(select.value)].dataset.ocPage));
    pager?.querySelectorAll('[data-oc-step]').forEach((button) => button.addEventListener('click', () => {
        const page = pages()[Number(select.value) + Number(button.dataset.ocStep)];
        if (page) show(page.dataset.ocPage);
    }));
    const full = chart.querySelector('[data-oc-full]');
    if (full && holder && document.fullscreenEnabled) {
        full.hidden = false;
        full.addEventListener('click', () => (document.fullscreenElement ? document.exitFullscreen() : chart.requestFullscreen()));
        document.addEventListener('fullscreenchange', () => {
            full.lastChild.textContent = document.fullscreenElement ? ' Close full screen' : ' Full screen';
            fit();
        });
    }
    if (holder) new ResizeObserver(fit).observe(holder);
    window.addEventListener('resize', fit);
    setUpPages();

    // Print and PDF show the chart alone, with the same teams closed as on the page.
    document.querySelectorAll('[data-oc-export]').forEach((link) => {
        const base = link.href;
        link.addEventListener('click', (event) => {
            const closed = closedTeams();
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

    const cards = [...document.querySelectorAll('[data-oc-card]')];
    chart.querySelector('[data-oc-filter]')?.addEventListener('input', (event) => {
        wanted = event.target.value.trim().toLowerCase();
        const before = closedTeams().length;
        // Open every team above a match so it can be seen.
        cards.filter((card) => {
            const match = wanted !== '' && card.dataset.ocSearch.includes(wanted);
            card.classList.toggle('is-match', match);
            return match;
        }).forEach((card) => {
            let item = card.closest('li')?.parentElement?.closest('li');
            while (item) {
                const toggle = item.querySelector(':scope > .oc-card [data-oc-toggle]');
                if (toggle) setOpen(toggle, true);
                item = item.parentElement?.closest('li');
            }
        });
        if (closedTeams().length !== before) reload();
        else mark();
    });
});
