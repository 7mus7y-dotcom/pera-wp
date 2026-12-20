// Run from the repository root. No theme or website guide styles are inspected.
const fs = require('node:fs');
const css = require('postcss');
const names = Object.keys(require('color-name')).join('|');
const colors = new RegExp('(?:#[0-9a-f]{3,8}\\b|(?:rgb|hsl)a?\\(|(?:hwb|lab|lch|oklab|oklch|color)\\(|(?<![-\\w])(?:'+names+')(?![-\\w]))', 'i');
const root = 'wp-content/plugins/';
const exceptions = new Set([
  'pera-manage/assets/website-guide.css', 'pera-multilingual/assets/css/rtl.css',
  'peracrm/assets/frontend/email-preferences.css', 'peracrm/assets/frontend/portfolio-token.css',
  'pera-portal/assets/dist/identity.css' // checked byte-for-byte by sync-ui.py
]);
const tokens = 'pera-ui/assets/css/identity.css';
const portalTokens = 'pera-portal/assets/dist/portal-ui.css';
const supplemental = 'peracrm/assets/frontend/fonts.css';
// Keep the previously shipped SVG state hooks and route-only utilities bounded.
const legacy = {
  'pera-portal/assets/dist/portal-viewer.css': ['.unit','.unit.is-hidden','.unit.is-selected','.status-available','.status-reserved','.status-sold'],
  'peracrm/assets/frontend/crm.css': ['.is-hidden','.mini-btn'],
};
function component(file, selector) {
  if (file === 'peracrm/assets/frontend/appointments.css') return /^\.appointment-/.test(selector);
  if (file === 'peracrm/assets/frontend/slider.css') return /^\.(cards-slider|slider-card)\b/.test(selector);
  if (file === 'peracrm/assets/frontend/crm.css') return /^(body\.page-template-page-crm\b|\[data-(campaign-freeze|freeze-feedback|freeze-heading)\])/.test(selector);
  if (file === 'pera-portal/assets/dist/portal-viewer.css') return /^[.#](portal-print-|pp-find)/.test(selector);
  return false;
}
const violations = [];
const faces = new Map();
let count = 0;

function inspect(file, text) {
  const tree = css.parse(text, {from:file});
  const fail = (node, reason) => violations.push(file + ':' + node.source.start.line + ' ' + reason);
  tree.walkAtRules(rule => {
    if (rule.name.toLowerCase() === 'import') fail(rule,'Use the plugin asset loader instead of @import');
    if (rule.name.toLowerCase() !== 'font-face') return;
    const attrs = Object.fromEntries(rule.nodes.filter(n=>n.type==='decl').map(n=>[n.prop,n.value]));
    const key = [attrs['font-family'],attrs['font-weight'],attrs['font-style']||'normal',attrs['unicode-range']||''].join('/');
    if (![tokens,supplemental].includes(file) || faces.has(key)) fail(rule,'Unexpected or duplicate font '+key);
    faces.set(key,file);
  });
  tree.walkDecls(d => {
    const palette = (file===tokens && d.prop.startsWith('--pera-ui-')) ||
      (file===portalTokens && d.prop.startsWith('--po-'));
    if (!palette && colors.test(d.value.replace(/url\([^)]*\)/gi,''))) fail(d,'Use a palette variable for '+d.prop);
    if (/url\(\s*['"]?(?:https?:)?\/\//i.test(d.value)) fail(d,'External stylesheet asset');
  });
  tree.walkRules(rule => {
    if (/keyframes$/i.test(rule.parent.name||'')) return;
    for (const sel of rule.selectors) {
      if (file==='pera-portal/assets/dist/portal-viewer.css' && rule.parent.name==='media' && rule.parent.params==='print' &&
          ['html','body','body:has(#portal-print-scope) *'].includes(sel)) continue;
      const scoped = /[.#](?:(?:pera|peracrm|crm|pm|po|pr|ps|pd|pui)-|pera(?:crm)?\b)|\[data-(?:pera-|crm-|sales-desk)/i;
      const positive = sel.replace(/:(?:not|has)\([^)]*\)/g,'');
      if (!scoped.test(positive) && !component(file,sel) && !(legacy[file]||[]).includes(sel))
        fail(rule,'Unscoped selector '+sel);
    }
  });
}

for (const name of fs.readdirSync(root)) {
  if (!/^(?:pera-.+|peracrm)$/.test(name)) continue;
  for (const rel of fs.readdirSync(root+name,{recursive:true})) {
    const file=name+'/'+rel;
    if (!file.endsWith('.css') || exceptions.has(file) ||
        /\/(?:vendor[^/]*|node_modules|tests)\//.test(file) ||
        /^([^/]+)\/assets\/pera-admin\.css$/.test(file) && ['peracrm','pera-301-redirects','pera-multilingual','pera-webp-tools'].includes(name)) continue;
    inspect(file,fs.readFileSync(root+file,'utf8'));
    count++;
  }
}
if (!count || !faces.size) throw new Error('Missing plugin styles or fonts');
if (violations.length) throw new Error(violations.join('\n'));
console.log(count+' stylesheets and '+faces.size+' local font faces passed');
