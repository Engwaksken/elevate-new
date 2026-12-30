@props([
    // The CSV export address; asked for its column names the first time the list is expanded.
    'url',
    // Classes of the toggle when it is not inside a menu.
    'button' => 'btn btn-outline btn-sm',
    // Inside a form: a full-width section whose ticks are sent with the form.
    'inline' => false,
])
{{-- "Columns": expand to tick what an export includes, collapse when done. Works with the export links or form in the same [data-export-group]. --}}
<details {{ $attributes->merge(['class' => 'eh-cols'.($inline ? ' eh-cols-inline' : '')]) }} data-export-columns="{{ $url }}" onclick="event.stopPropagation()">{{-- keeps the three-dots menu open while ticking --}}
    <summary class="{{ $inline ? '' : $button }}"><i class="fas fa-table-columns" aria-hidden="true"></i> <span data-cols-label>{{ $inline ? 'Columns: all' : 'Columns' }}</span> <i class="fas fa-chevron-down eh-cols-arrow" aria-hidden="true"></i></summary>
    <div class="eh-cols-panel">
        <div class="eh-cols-head"><strong>Columns to export</strong><span><button type="button" data-cols-set="1">All</button><button type="button" data-cols-set="">None</button></span></div>
        <div class="eh-cols-list" data-cols-list role="group" aria-label="Columns to export"><p>Loading columns…</p></div>
        <p class="eh-cols-error" data-cols-error role="alert" hidden>Tick at least one column.</p>
    </div>
</details>
@once
<style>
.eh-cols{position:relative;display:inline-block}
.eh-cols>summary{list-style:none;cursor:pointer}
.eh-cols>summary::-webkit-details-marker{display:none}
.eh-cols-arrow{font-size:.65em;transition:transform .15s}
.eh-cols[open] .eh-cols-arrow{transform:rotate(180deg)}
.eh-cols-panel{position:absolute;top:calc(100% + 6px);right:0;z-index:60;width:min(290px,calc(100vw - 24px));padding:12px;border:1px solid #e4e7ec;border-radius:12px;background:#fff;box-shadow:0 12px 32px rgba(16,24,40,.16);text-align:left;font-size:.85rem;color:#344054}
.eh-cols-head{display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:6px}
.eh-cols-head button{border:0;background:none;color:#800000;font:inherit;font-weight:700;cursor:pointer;padding:4px 6px}
.eh-cols-list{display:grid;gap:2px;max-height:260px;overflow:auto}
.eh-cols-list label{display:flex;align-items:flex-start;gap:8px;margin:0;padding:5px 4px;border-radius:6px;font-weight:500;cursor:pointer;overflow-wrap:anywhere}
.eh-cols-list label:hover{background:#fdf2f2}
.eh-cols-list input{flex:none;width:16px;height:16px;min-height:0;margin:2px 0 0;accent-color:#800000}
.eh-cols-list p,.eh-cols-error{margin:4px 0}
.eh-cols-error{color:#b42318;font-weight:700}
.row-menu .eh-cols{display:block}
.row-menu .eh-cols-arrow{margin-left:auto;flex:none!important;width:auto!important}
.row-menu .eh-cols-panel{position:static;width:auto;border:0;border-radius:0;box-shadow:none}
.eh-cols-inline{display:block;margin:14px 0;border:1px solid #e4e7ec;border-radius:10px}
.eh-cols-inline>summary{display:flex;align-items:center;gap:8px;padding:10px 12px;font-weight:700;color:#800000}
.eh-cols-inline>summary .eh-cols-arrow{margin-left:auto}
.eh-cols-inline .eh-cols-panel{position:static;width:auto;border:0;border-top:1px solid #e4e7ec;border-radius:0 0 10px 10px;box-shadow:none}
.eh-cols-inline .eh-cols-list{grid-template-columns:repeat(auto-fill,minmax(150px,1fr))}
</style>
<script>
(() => {
    const boxes = cols => [...cols.querySelectorAll('[data-cols-list] input')];
    const refresh = cols => {
        const all = boxes(cols), on = all.filter(b => b.checked).length;
        const count = on === all.length ? '' : `${on} of ${all.length}`;
        cols.querySelector('[data-cols-label]').textContent = cols.classList.contains('eh-cols-inline') ? `Columns: ${count || 'all'}` : `Columns${count && ` (${count})`}`;
        cols.querySelector('[data-cols-error]').hidden = on > 0 || !all.length;
    };
    const load = async cols => {
        if (cols.dataset.loaded) return;
        cols.dataset.loaded = '1';
        const list = cols.querySelector('[data-cols-list]');
        try {
            const url = new URL(cols.dataset.exportColumns, location.href);
            url.searchParams.set('export_columns', 'list');
            const stop = new AbortController();
            const reply = await fetch(url, { credentials: 'same-origin', signal: stop.signal });
            if (!reply.ok) throw new Error(reply.status);
            if (!(reply.headers.get('content-type') || '').includes('json')) {
                stop.abort();
                list.innerHTML = '<p>This export always includes every column.</p>';
                return;
            }
            const { columns } = await reply.json();
            list.replaceChildren(...columns.map(({ key, label }) => {
                const row = document.createElement('label'), box = document.createElement('input');
                Object.assign(box, { type: 'checkbox', name: 'export_columns[]', value: key, checked: true });
                row.append(box, document.createTextNode(label));
                return row;
            }));
        } catch (error) {
            delete cols.dataset.loaded;
            list.innerHTML = '<p>The columns could not be loaded. Close and open this list to try again.</p>';
        }
    };
    // Nothing ticked: open the list and say so instead of downloading.
    const refuse = (event, cols) => {
        const all = boxes(cols);
        if (!all.length || all.some(b => b.checked)) return false;
        event.preventDefault();
        event.stopPropagation();
        cols.open = true;
        refresh(cols);
        return true;
    };
    document.addEventListener('toggle', event => {
        const cols = event.target;
        if (!cols.matches?.('[data-export-columns]') || !cols.open) return;
        load(cols);
        const panel = cols.querySelector('.eh-cols-panel');
        panel.style.right = '';
        if (getComputedStyle(panel).position === 'absolute') {
            const left = panel.getBoundingClientRect().left;
            if (left < 12) panel.style.right = `${left - 12}px`;
        }
    }, true);
    document.addEventListener('change', event => {
        const cols = event.target.closest?.('[data-export-columns]');
        if (cols) refresh(cols);
    });
    document.addEventListener('click', event => {
        const set = event.target.closest('[data-cols-set]');
        if (set) {
            const cols = set.closest('[data-export-columns]');
            boxes(cols).forEach(b => { b.checked = !!set.dataset.colsSet; });
            refresh(cols);
        }
        document.querySelectorAll('.eh-cols[open]:not(.eh-cols-inline)').forEach(cols => {
            if (!cols.contains(event.target)) cols.open = false;
        });
        const link = event.target.closest('[data-export-link]');
        const cols = link?.closest('[data-export-group]')?.querySelector('[data-export-columns]');
        if (!cols || refuse(event, cols)) return;
        const all = boxes(cols), on = all.filter(b => b.checked);
        const url = new URL(link.href);
        url.searchParams.delete('export_columns');
        if (on.length < all.length) url.searchParams.set('export_columns', on.map(b => b.value).join(','));
        link.href = url;
    }, true);
    document.addEventListener('submit', event => {
        const cols = event.target.querySelector?.('[data-export-columns]');
        if (cols) refuse(event, cols);
    });
    document.addEventListener('keydown', event => {
        const cols = event.key === 'Escape' && event.target.closest?.('.eh-cols[open]');
        if (!cols) return;
        event.stopPropagation();
        cols.open = false;
        cols.querySelector('summary').focus();
    }, true);
})();
</script>
@endonce
