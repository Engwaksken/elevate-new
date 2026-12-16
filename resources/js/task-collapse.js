// My Tasks: "Expand all / Collapse all", and remember which sections were left closed.
document.addEventListener('DOMContentLoaded', () => {
    const root = document.querySelector('[data-task-sections]');
    if (!root) return;

    const key = 'eh-task-sections';
    let closed = {};
    try { closed = JSON.parse(localStorage.getItem(key)) || {}; } catch { /* storage unavailable */ }

    root.querySelectorAll('details[data-section]').forEach((section) => {
        if (section.dataset.section in closed) section.open = !closed[section.dataset.section];
        section.addEventListener('toggle', () => {
            closed[section.dataset.section] = !section.open;
            try { localStorage.setItem(key, JSON.stringify(closed)); } catch { /* storage unavailable */ }
        });
    });

    root.querySelectorAll('[data-toggle-all]').forEach((button) => button.addEventListener('click', () => {
        const open = button.dataset.toggleAll === 'open';
        root.querySelectorAll('details').forEach((item) => { item.open = open; });
    }));
});
