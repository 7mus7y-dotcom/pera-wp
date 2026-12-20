document.addEventListener('DOMContentLoaded', () => {
    'use strict';
    const one = selector => document.querySelector(selector);
    const all = selector => [...document.querySelectorAll(selector)];
    const source = one('#source');
    const code = source.querySelector('textarea');
    const notice = one('output');
    let timer;
    function announce(message) {
        clearTimeout(timer);
        notice.textContent = message;
        notice.hidden = false;
        timer = setTimeout(() => { notice.hidden = true; }, 2400);
    }
    function showCode(text) {
        code.value = text;
        if (!source.open) source.showModal();
        code.select();
    }
    async function copy(text) {
        try {
            await navigator.clipboard.writeText(text);
            if (source.open) source.close();
            announce('Copied to clipboard');
        } catch (_) {
            showCode(text);
        }
    }
    one('#copy').onclick = () => copy(code.value);
    all('[data-example]').forEach(sample => {
        const button = document.createElement('button');
        button.className = 'pui-code';
        button.textContent = 'View code · ' + sample.dataset.example;
        button.onclick = () => {
            const clone = sample.cloneNode(true);
            clone.removeAttribute('data-example');
            clone.querySelectorAll('tr').forEach(row => { row.hidden = false; });
            showCode(clone.outerHTML);
        };
        sample.after(button);
    });
    const swatches = all('[data-token]');
    swatches.forEach(button => {
        const token = 'var(--pera-ui-' + button.dataset.token + ')';
        button.title = token;
        button.querySelector('span').style.backgroundColor = token;
        button.onclick = () => copy(token);
    });
    const ctx = document.createElement('canvas').getContext('2d');
    function repaint() {
        if (!ctx) return;
        swatches.forEach(button => {
            ctx.fillStyle = getComputedStyle(button.querySelector('span')).backgroundColor;
            ctx.fillRect(0,0,1,1);
            const rgb = ctx.getImageData(0,0,1,1).data.slice(0,3);
            button.querySelector('code').textContent = '#' + Array.from(rgb, n => n.toString(16).padStart(2,'0')).join('').toUpperCase();
        });
    }
    new MutationObserver(repaint).observe(document.documentElement, {attributes:true,attributeFilter:['data-appearance']});
    matchMedia('(prefers-color-scheme: dark)').addEventListener('change', repaint);
    repaint();
    all('[data-icon]').forEach(button => {
        button.onclick = () => copy(button.querySelector('svg').outerHTML);
    });
    one('#status').onchange = event => {
        all('#inventory tbody tr').forEach(row => {
            row.hidden = !!event.target.value && row.querySelector('.pera-badge').textContent !== event.target.value;
        });
    };
    const dialog = one('dialog[data-example]');
    one('#preview').onclick = () => dialog.showModal();
    dialog.onclose = () => {
        if (dialog.returnValue === 'ok') announce('Preview complete. No changes saved.');
        dialog.returnValue = '';
    };
    const links = all('.pera-nav a');
    function currentSection() {
        const current = links.filter(link => one(link.hash).getBoundingClientRect().top <= 100).pop() || links[0];
        links.forEach(link => {
            if (link === current) link.setAttribute('aria-current','location');
            else link.removeAttribute('aria-current');
        });
    }
    window.addEventListener('scroll',currentSection,{passive:true});
    currentSection();
});
