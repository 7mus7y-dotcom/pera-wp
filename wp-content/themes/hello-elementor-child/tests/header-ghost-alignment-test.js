/* Run with Node, Playwright and Chromium (CHROMIUM_PATH or Playwright default). */
'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { chromium } = require('playwright');

const theme = path.resolve(__dirname, '..');
const css = fs.readFileSync(path.join(theme, 'css/main.css'), 'utf8');
const accounts = fs.readFileSync(path.join(theme, '../../plugins/pera-client-accounts/accounts.css'), 'utf8');
const icon = '<svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/></svg>';
function fixture(account) {
  return `<!doctype html><meta name="viewport" content="width=device-width, initial-scale=1">
    <style>${css}\n${accounts}</style>
    <header id="site-header" class="site-header"><div class="header-icons">
      <nav class="header-language-switcher header-language-switcher--desktop">
        <button class="header-language-switcher__toggle">${icon}<span class="header-language-switcher__chevron">▾</span></button>
      </nav>
      <div class="pera-currency-selector pera-currency-selector--header">
        <button class="pera-currency-selector__trigger">${icon}<span class="pera-currency-selector__chevron">▾</span></button>
      </div>
      ${account ? `<a class="pera-account-link" href="/client-login/">${icon}</a>` : '<a class="header-crm-toggle" href="/crm/">' + icon + '</a>'}
      <a class="header-search-toggle" href="/property/">${icon}</a>
      <button class="header-menu-toggle">${icon}</button>
    </div></header>`;
}

(async () => {
  const browser = await chromium.launch({
    executablePath: process.env.CHROMIUM_PATH || chromium.executablePath(),
    headless: true, args: ['--no-sandbox']
  });
  try {
    for (const width of [320, 390, 640, 1440]) {
      for (const colorScheme of ['light', 'dark']) {
        for (const account of [true, false]) {
          const page = await browser.newPage({ viewport: { width, height: 800 }, colorScheme });
          await page.setContent(fixture(account));
          const row = page.locator('.header-icons');
          assert.equal(await row.evaluate(e => getComputedStyle(e).alignItems), 'flex-start', 'unscrolled alignment unchanged');
          await page.locator('#site-header').evaluate(e => e.classList.add('is-scrolled'));
          assert.equal(await row.evaluate(e => getComputedStyle(e).alignItems), 'center');
          const geometry = await row.evaluate(e => {
            const rect = e.getBoundingClientRect();
            return { center: rect.top + rect.height / 2,
              icons: [...e.querySelectorAll('.icon')].map(icon => {
                const r = icon.getBoundingClientRect();
                return r.top + r.height / 2;
              }) };
          });
          for (const center of geometry.icons) {
            assert.ok(Math.abs(center - geometry.center) <= 1, `ghost icon vertically centred at ${width}px (${colorScheme}, account=${account})`);
          }
          if (account) {
            assert.ok((await page.locator('.pera-account-link').boundingBox()).height >= 40, 'account touch target retained');
          }
          await page.close();
        }
      }
    }
    console.log('Ghost header icon alignment passed (mobile/desktop, light/dark, guest/staff).');
  } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exit(1); });
