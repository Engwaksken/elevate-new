// Choosing a programme leaves only its projects in the project list of the same form.
document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-programme-select]').forEach((programme) => {
        const project = programme.closest('form')?.querySelector('[data-project-select]');
        if (!project) return;
        const sync = () => {
            [...project.options].forEach((option) => {
                const fits = !option.value || !programme.value || option.dataset.programme === programme.value;
                option.hidden = !fits;
                option.disabled = !fits;
            });
            if (project.selectedOptions[0]?.disabled) project.value = '';
        };
        programme.addEventListener('change', sync);
        project.addEventListener('change', () => {
            const owner = project.selectedOptions[0]?.dataset.programme;
            if (owner && !programme.value) { programme.value = owner; sync(); }
        });
        sync();
    });
});
