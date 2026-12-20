(() => {
    'use strict';
    const one = selector => document.querySelector(selector);
    const all = selector => [...document.querySelectorAll(selector)];
    const dialog = one('#pmg-source');
    const area = dialog.querySelector('textarea');
    const status = one('output');
    let timer;
    function show(text) {
        area.value = text;
        if (!dialog.open) dialog.showModal();
        area.select();
    }
    async function copy(text) {
        try {
            await navigator.clipboard.writeText(text);
            if (dialog.open) dialog.close();
            status.textContent = 'Copied to clipboard';
            status.hidden = false;
            clearTimeout(timer);
            timer = setTimeout(() => { status.hidden = true; }, 2200);
        } catch (_) {
            show(text);
        }
    }
    one('#pmg-copy').onclick = () => copy(area.value);
    all('[data-snippet]').forEach(sample => {
        const button = document.createElement('button');
        button.className = 'pmg-code';
        button.textContent = 'View code · ' + sample.dataset.snippet;
        const markup = sample.innerHTML.trim();
        button.onclick = () => show(sample.classList.contains('pmg-row') || sample.classList.contains('pmg-sample') || !sample.className
            ? markup : '<div class="' + sample.className + '">\n' + markup + '\n</div>');
        sample.after(button);
    });

    const swatches = all('[data-site-token]');
    for (const button of swatches) {
        const value = 'var(--' + button.dataset.siteToken + ')';
        button.querySelector('span').style.background = value;
        button.onclick = () => copy(value);
    }
    function values() {
        const style = getComputedStyle(document.documentElement);
        swatches.forEach(button => {
            button.querySelector('code').textContent = style.getPropertyValue('--' + button.dataset.siteToken).trim();
        });
    }

    // Only change the current private document's in-memory media conditions.
    // Retain all theme declarations, ordering and non-colour breakpoints.
    const mode = one('#pmg-mode');
    const queries = [];
    function collect(rules) {
        for (const rule of rules) {
            if (rule instanceof CSSMediaRule && rule.conditionText.includes('prefers-color-scheme')) {
                queries.push([rule.media,rule.media.mediaText]);
            }
            if (rule.cssRules) collect(rule.cssRules);
        }
    }
    try {
        for (const link of all('link[data-site-sheet]')) collect(link.sheet.cssRules);
        if (!queries.length) throw new Error('No colour queries');
        mode.onchange = () => {
            for (const [media,original] of queries) {
                media.mediaText = mode.value === 'system' ? original :
                    original.replace(/\(prefers-color-scheme:\s*(light|dark)\)/g,
                        (_,scheme) => scheme === mode.value ? '(min-width: 0px)' : '(max-width: 0px)');
            }
            values();
        };
    } catch (_) {
        mode.disabled = true;
        one('#pmg-note').hidden = false;
        one('#pmg-note').textContent = 'Manual preview is unavailable for these stylesheets. Change your device appearance to compare modes.';
    }
    values();
    matchMedia('(prefers-color-scheme: dark)').addEventListener('change',values);
})();
