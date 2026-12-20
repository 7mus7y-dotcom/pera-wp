(() => {
    'use strict';
    const page = document.documentElement;
    const key = page.dataset.peraPreferenceKey || 'pera-ui:appearance';
    const media = matchMedia('(prefers-color-scheme: dark)');
    const valid = ['light', 'dark', 'system'];
    const initial = valid.includes(page.dataset.peraDefault) ? page.dataset.peraDefault : 'system';
    let choice = initial;
    try {
        const saved = localStorage.getItem(key);
        if (valid.includes(saved)) choice = saved;
    } catch (_) { /* A private browser can still switch modes in memory. */ }

    function effective() {
        return choice === 'system' ? (media.matches ? 'dark' : 'light') : choice;
    }
    function apply() {
        if (page.hasAttribute('data-pera-preference-key')) {
            page.dataset.peraResolved = effective();
            page.querySelectorAll('[data-pera-toggle]').forEach(button => {
                button.setAttribute('aria-pressed', String(effective() === 'dark'));
            });
        }
        document.querySelectorAll('[data-pera-ui][data-pera-preference]').forEach(root => {
            root.dataset.appearance = choice;
            root.querySelectorAll('[data-pera-mode]').forEach(button => {
                button.setAttribute('aria-pressed', String(button.dataset.peraMode === choice));
            });
        });
    }
    apply();
    document.addEventListener('DOMContentLoaded', apply);
    media.addEventListener('change', apply);
    document.addEventListener('click', event => {
        const button = event.target.closest('[data-pera-ui][data-pera-preference] [data-pera-mode]');
        if (page.hasAttribute('data-pera-preference-key') && event.target.closest('[data-pera-toggle]')) {
            choice = effective() === 'dark' ? 'light' : 'dark';
        } else if (button && valid.includes(button.dataset.peraMode)) {
            choice = button.dataset.peraMode;
        } else return;
        try { localStorage.setItem(key, choice); } catch (_) {}
        apply();
    });
    window.addEventListener('storage', event => {
        if (event.key === key || event.key === null) {
            choice = valid.includes(event.newValue) ? event.newValue : initial;
            apply();
        }
    });
})();
