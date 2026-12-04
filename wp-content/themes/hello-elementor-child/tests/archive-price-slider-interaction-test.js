'use strict';

const fs = require('fs');
const path = require('path');

const theme = path.resolve(__dirname, '..');
const archive = fs.readFileSync(path.join(theme, 'archive-property.php'), 'utf8');
const css = fs.readFileSync(path.join(theme, 'css/property.css'), 'utf8');

function expect(condition, label) {
  if (!condition) throw new Error('FAIL ' + label);
}

const inputRule = css.match(/\.filter-price__slider input\[type="range"\]\{([\s\S]*?)\n\}/);
expect(inputRule && /pointer-events:\s*none;/.test(inputRule[1]), 'overlaid input rectangles do not intercept pointers');
expect(/::-webkit-slider-thumb\{\s*pointer-events:\s*auto;\s*\}/.test(css), 'WebKit and Blink thumbs accept pointers');
expect(/::-moz-range-thumb\{\s*pointer-events:\s*auto;\s*\}/.test(css), 'Firefox thumbs accept pointers');
expect(/::-webkit-slider-runnable-track\{[\s\S]*?background:\s*transparent;/.test(css), 'WebKit and Blink native tracks are transparent');
expect(/::-moz-range-track\{[\s\S]*?background:\s*transparent;/.test(css), 'Firefox native tracks are transparent');
expect(/\.filter-price__slider::after\{[\s\S]*?z-index:\s*0;/.test(css), 'one neutral base track occupies the bottom layer');
expect(/\.filter-price__slider::before\{[\s\S]*?z-index:\s*1;/.test(css), 'selected-range fill occupies the middle layer');
expect(/#price-min-range,\s*\n#price-max-range\{\s*z-index:\s*2;/.test(css), 'both interactive thumbs occupy the top layer');
expect(archive.includes("style.setProperty('--fill-left'") && archive.includes("style.setProperty('--fill-right'"), 'selected-range fill follows both slider values');
expect(archive.includes("priceMinRange.step = priceMaxRange.step = '1000'"), 'both rendered sliders move in 1,000-unit increments');
expect(!archive.includes("priceMinRange.step = priceMaxRange.step = '1'"), 'single-unit slider increments are not restored');
expect((archive.match(/step="1000"/g) || []).length >= 2, 'both server-rendered price sliders declare a 1,000-unit step');
expect(archive.includes('normalizeDisplayPrice(convertedDisplayMin') && archive.includes('normalizeDisplayPrice(convertedDisplayMax'), 'URL-derived and converted prices are normalized to attainable slider values');
expect(archive.includes('Math.min(displayMax, normalizeDisplayPrice(convertedDisplayMin'), 'the displayed minimum cannot exceed the displayed maximum');

for (const id of ['priceMinRange', 'priceMaxRange']) {
  expect(archive.includes(`${id}.addEventListener('input', handlePriceInput)`), `${id} uses the live input handler`);
  expect(!archive.includes(`${id}.addEventListener('change'`), `${id} does not trigger a second request on release`);
}
expect(archive.includes("fd.set('action', 'pera_filter_properties_v2')"), 'slider changes retain the property AJAX endpoint');

const vm = require('node:vm');
const handler = archive.match(/  function handlePriceInput\(\) \{[\s\S]*?\n  \}/);
expect(handler, 'live handler is defined');
let previewCount = 0;
let requestCount = 0;
let pending = new Map();
let nextId = 0;
const context = {
  sliderDebounceT: null,
  updateCanonicalPriceFromDisplay() { previewCount++; },
  runAjaxFilter(page, append) {
    expect(page === 1 && !append, 'price changes replace results from page one');
    requestCount++;
  },
  clearTimeout(id) { pending.delete(id); },
  setTimeout(fn, delay) {
    expect(delay === 500, 'the next AJAX request waits for a half-second pause');
    pending.set(++nextId, fn);
    return nextId;
  },
};
vm.runInNewContext(handler[0] + '\nhandlePriceInput(); handlePriceInput();', context);
expect(previewCount === 2 && requestCount === 0, 'both movements update the preview synchronously without dispatching');
expect(pending.size === 1, 'rapid input replaces the pending AJAX refresh');
pending.values().next().value();
expect(requestCount === 1, 'only one AJAX refresh runs after the pause');

console.log('Archive price slider interaction tests passed');
