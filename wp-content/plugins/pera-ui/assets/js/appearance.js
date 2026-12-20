(() => {
    'use strict';
    const key = 'pera-ui:appearance';
    const valid = ['light', 'dark', 'system'];
    let choice = 'system';
    try {
        const saved = localStorage.getItem(key);
        if (valid.includes(saved)) choice = saved;
    } catch (_) { /* A private browser can still switch modes in memory. */ }

    function apply() {
        document.querySelectorAll('[data-pera-ui][data-pera-preference]').forEach(root => {
            root.dataset.appearance = choice;
            root.querySelectorAll('[data-pera-mode]').forEach(button => {
                button.setAttribute('aria-pressed', String(button.dataset.peraMode === choice));
            });
        });
    }
    apply();
    document.addEventListener('DOMContentLoaded', apply);
    document.addEventListener('click', event => {
        const button = event.target.closest('[data-pera-ui][data-pera-preference] [data-pera-mode]');
        if (!button || !valid.includes(button.dataset.peraMode)) return;
        choice = button.dataset.peraMode;
        try { localStorage.setItem(key, choice); } catch (_) {}
        apply();
    });
    window.addEventListener('storage', event => {
        if (event.key === key || event.key === null) {
            choice = valid.includes(event.newValue) ? event.newValue : 'system';
            apply();
        }
    });
})();
