'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const archive = fs.readFileSync(path.join(__dirname, '../archive-property.php'), 'utf8');
const payloadStart = archive.indexOf('function buildPayload(paged)');
const payloadEnd = archive.indexOf('// ---------------------------\n  // Share URL', payloadStart);
assert.ok(payloadStart >= 0 && payloadEnd > payloadStart, 'shared AJAX payload builder exists');
const payload = archive.slice(payloadStart, payloadEnd);
assert.match(payload, /new FormData\(form\)/, 'all AJAX requests serialize the filter form');
assert.match(payload, /fd\.set\('completion_timeframe', String\(completionTimeframeInput\.value \|\| 'any'\)\)/, 'every AJAX request explicitly includes its timeframe');

const runStart = archive.indexOf('function runAjaxFilter(');
const runEnd = archive.indexOf('// ---------------------------\n  // Step 6: Sort menu binding', runStart);
assert.ok(runStart >= 0 && runEnd > runStart, 'all request paths converge on the shared runner');
assert.match(archive.slice(runStart, runEnd), /const payload = buildPayload\(paged\)/, 'request runner uses the shared payload');

const reset = archive.slice(archive.indexOf('// Optional reset button support'), archive.indexOf('// Native input events', archive.indexOf('// Optional reset button support')));
assert.match(reset, /completionTimeframeInput\.value = 'any'/, 'reset clears the completion timeframe');
assert.match(reset, /runAjaxFilter\(1, false\)/, 'reset submits the cleared timeframe');
assert.match(archive, /loadMoreBtn\.addEventListener\('click'[\s\S]*?runAjaxFilter\(next, true\)/, 'load more uses the timeframe-aware request runner');
assert.match(archive, /sortOptions\.forEach\(btn => \{[\s\S]*?runAjaxFilter\(1, false\)/, 'sort changes use the timeframe-aware request runner');
assert.match(archive, /document\.addEventListener\('click'[\s\S]*?property-pagination a[\s\S]*?runAjaxFilter\(pageNum, false\)/, 'pagination uses the timeframe-aware request runner');
assert.match(archive, /window\.addEventListener\('popstate', function \(\) \{[\s\S]*?completionTimeframeInput\.value = params\.get\('completion_timeframe'\) \|\| 'any'[\s\S]*?runAjaxFilter\(1, false\)/, 'browser history restores then submits the timeframe');
assert.match(archive, /completionTimeframeInput\.addEventListener\('change', function \(\) \{[\s\S]*?runAjaxFilter\(1, false\)/, 'timeframe changes trigger filtered result and facet refresh');

console.log('Property completion timeframe request-path tests passed.');
