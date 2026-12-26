'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');

const source = fs.readFileSync(path.join(__dirname, '..', 'archive-property.php'), 'utf8');
const start = source.indexOf('function getCompletionTimeframe()');
const end = source.indexOf('\n  }', source.indexOf('function setCompletionTimeframe(value)', start)) + '\n  }'.length;
assert.ok(start >= 0 && end > start, 'actual completion pill helpers exist');
const values = ['any', 'key_ready', 'within_6_months', 'within_12_months', 'within_24_months'];
const paints = new Map();
const inputs = values.map(value => ({
    value,
    checked: value === 'within_6_months',
    closest: () => ({classList: {toggle: (name, active) => paints.set(value, active)}})
}));
const context = vm.createContext({completionTimeframeInputs: inputs});
vm.runInContext(source.slice(start, end), context);
assert.equal(context.getCompletionTimeframe(), 'within_6_months');
for (const value of [...values, 'unrecognized']) {
    context.setCompletionTimeframe(value);
    const expected = values.includes(value) ? value : 'any';
    assert.equal(context.getCompletionTimeframe(), expected);
    assert.deepEqual(inputs.filter(input => input.checked).map(input => input.value), [expected]);
    assert.deepEqual([...paints].filter(([, active]) => active).map(([key]) => key), [expected]);
}
assert.match(source, /bindPillRows\(\);/, 'existing radio-row change handler is initialized');
console.log('Completion pill state and default restoration passed.');
