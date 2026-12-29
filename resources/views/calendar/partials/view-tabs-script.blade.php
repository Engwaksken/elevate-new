{{-- Switches between the month grid and the list, shared by the general calendar and the leave calendar. --}}
@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
    const tabs = [...document.querySelectorAll('[data-calendar-tab]')];
    const panels = [...document.querySelectorAll('[data-calendar-panel]')];
    const activate = (view, updateUrl = true) => {
        tabs.forEach((tab) => {
            const selected = tab.dataset.calendarTab === view;
            tab.setAttribute('aria-selected', selected ? 'true' : 'false');
            tab.tabIndex = selected ? 0 : -1;
        });
        panels.forEach((panel) => { panel.hidden = panel.dataset.calendarPanel !== view; });
        if (updateUrl) {
            const url = new URL(window.location.href);
            url.searchParams.set('view', view);
            window.history.replaceState({}, '', url);
            const field = document.querySelector('input[name="view"]');
            if (field) field.value = view;
        }
    };
    tabs.forEach((tab, index) => {
        tab.addEventListener('click', () => activate(tab.dataset.calendarTab));
        tab.addEventListener('keydown', (event) => {
            let target = null;
            if (event.key === 'ArrowRight') target = tabs[(index + 1) % tabs.length];
            if (event.key === 'ArrowLeft') target = tabs[(index - 1 + tabs.length) % tabs.length];
            if (event.key === 'Home') target = tabs[0];
            if (event.key === 'End') target = tabs[tabs.length - 1];
            if (target) {
                event.preventDefault();
                target.focus();
                activate(target.dataset.calendarTab);
            }
        });
    });
});
</script>
@endpush
