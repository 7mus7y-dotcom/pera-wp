(() => {
    const form = document.getElementById('pm-access');
    if (!form) return;
    function preview() {
        let total = 0;
        for (const section of form.querySelectorAll('[data-app]')) {
            const app = section.dataset.app;
            const enabled = form.querySelector('input[value="' + app + '"]').checked;
            section.hidden = !enabled;
            let count = 0;
            for (const row of section.querySelectorAll('tbody tr')) {
                const [module, ...actions] = row.querySelectorAll('input');
                module.disabled = !enabled;
                for (const action of actions) {
                    action.disabled = !enabled || !module.checked;
                    if (!action.disabled && action.checked) count++;
                }
            }
            form.querySelector('[data-preview="' + app + '"]').textContent =
                enabled ? count + (count === 1 ? ' action' : ' actions') : 'No access';
            total += count;
        }
        for (const button of form.querySelectorAll('button[name="operation"]:not([value="delete"])')) {
            button.disabled = total === 0;
        }
    }
    form.addEventListener('change', preview);
    window.addEventListener('pageshow', preview);
    preview();
})();
