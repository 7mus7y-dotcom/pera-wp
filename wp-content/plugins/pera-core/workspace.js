/* The workspace rail is persistent on desktop and a disclosure on mobile. */
(() => {
    'use strict';
    const toggle = document.getElementById('pw-toggle');
    const links = document.getElementById('pw-links');
    if (!toggle || !links) return;
    const mobile = matchMedia('(max-width: 940px)');
    function show(open) {
        links.hidden = !open;
        toggle.setAttribute('aria-expanded', String(open));
    }
    function sync() {
        toggle.hidden = !mobile.matches;
        show(!mobile.matches);
    }
    sync();
    mobile.addEventListener('change', sync);
    toggle.addEventListener('click', () => show(links.hidden));
    document.addEventListener('keydown', event => {
        if (mobile.matches && event.key === 'Escape' && !links.hidden) {
            show(false);
            toggle.focus();
        }
    });
})();
