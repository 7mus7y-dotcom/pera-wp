/* Node + Playwright + Chromium; use CHROMIUM_PATH to select an installed binary. */
'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { chromium } = require('playwright');

const plugin = path.resolve(__dirname, '..');
const read = filename => fs.readFileSync(path.join(plugin, filename), 'utf8');
const ui = path.join(plugin, 'vendor/pera-ui/assets/css');
const css = fs.readdirSync(ui).filter(file => file.endsWith('.css')).map(file => fs.readFileSync(path.join(ui, file), 'utf8')).join('\n') + '\n' + read('assets/manage.css');
// The report uses adjacent labels/controls and strong/span KPI pairs, then
// manage.js adds the shared Pera UI classes. Keep this fixture in that shape.
const cards = [['Total visits','15,441'],['Unique visitors','14,377'],['Previous period visits','7,181'],['% change','+115.0%']];
const fixture = `<!doctype html><html data-pera-ui><meta name="viewport" content="width=device-width,initial-scale=1">
<style>${css}</style><body class="pm-root"><aside class="pm-rail"></aside><main class="pm-content">
<div class="pm-performance">
<form class="pera-performance-filter pm-filters pera-row pera-card">
<input type="hidden" name="country" value="XX">
<label class="pera-field" for="pera-period"><strong>Period:</strong></label><select class="pera-input" id="pera-period" name="period"><option>This month</option></select>
<label class="pera-field" for="pera-report-date"><strong>Date:</strong></label><input class="pera-input" id="pera-report-date" name="report_date" type="date">
<button class="btn btn--solid btn--blue pera-btn pera-btn--primary" type="submit">Apply</button>
</form><div class="pera-performance-kpis pm-stats pera-grid">
${cards.map(([label,value]) => `<div class="card-shell pm-stat pera-card pera-performance-kpi"><strong>${label}</strong><span class="pera-performance-kpi__value">${value}</span></div>`).join('')}
</div></div></main></body></html>`;

(async () => {
  const browser = await chromium.launch({executablePath:process.env.CHROMIUM_PATH || chromium.executablePath(),headless:true,args:['--no-sandbox']});
  try {
    for (const width of [320,390,640,820,1024,1280,1440]) {
      for (const colorScheme of ['light','dark']) {
        const page = await browser.newPage({viewport:{width,height:800},colorScheme});
        await page.setContent(fixture);
        const layout = await page.evaluate(() => {
          const box = selector => document.querySelector(selector).getBoundingClientRect().toJSON();
          const grid = document.querySelector('.pera-performance-kpis');
          return {
            columns:getComputedStyle(grid).gridTemplateColumns.split(' ').length,
            cards:[...grid.children].map(card => ({
              card:card.getBoundingClientRect().toJSON(),
              label:card.firstElementChild.getBoundingClientRect().toJSON(),
              value:card.lastElementChild.getBoundingClientRect().toJSON()
            })),
            labelPeriod:box('label[for="pera-period"]'),period:box('#pera-period'),
            labelDate:box('label[for="pera-report-date"]'),date:box('#pera-report-date'),
            apply:box('button[type=submit]'),
            overflow:document.documentElement.scrollWidth > innerWidth
          };
        });
        assert.equal(layout.columns,width > 1180 ? 4 : 2);
        for (const {card,label,value} of layout.cards) {
          assert.ok(value.top >= label.bottom + 7, 'value is below the label with a gap');
          assert.ok(value.left >= card.left && value.right <= card.right + 1 && value.bottom <= card.bottom, 'value stays inside card');
        }
        assert.ok(layout.period.top > layout.labelPeriod.bottom && layout.date.top > layout.labelDate.bottom, 'labels sit above their own inputs');
        assert.ok(Math.abs(layout.labelPeriod.left-layout.period.left)<1 && Math.abs(layout.labelDate.left-layout.date.left)<1, 'labels and inputs share columns');
        if (width <= 640) {
          assert.ok(layout.date.top > layout.period.bottom && layout.apply.top > layout.date.bottom, 'mobile form has ordered rows');
          assert.ok(Math.abs(layout.apply.width-layout.date.width)<1, 'mobile Apply fills the control column');
        } else {
          assert.ok(Math.abs(layout.apply.bottom-layout.date.bottom)<1, 'desktop Apply aligns with the inputs');
        }
        assert.equal(layout.overflow,false,'no horizontal page overflow');
        await page.close();
      }
    }
    console.log('Site Performance layout passed (7 widths, light and dark).');
  } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exit(1); });
