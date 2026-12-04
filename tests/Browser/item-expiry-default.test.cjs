const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { join } = require('node:path');
const { test } = require('node:test');
const { runInNewContext } = require('node:vm');

const script = readFileSync(join(__dirname, '../../public/medcare.js'), 'utf8');

test('Clinical Equipment defaults to FIFO while explicit choices survive category changes', () => {
    function field(attributes) {
        const events = new Map();
        return {
            ...attributes,
            addEventListener(event, handler) { events.set(event, handler); },
            change() { events.get('change')(); },
        };
    }

    const equipment = {dataset: {expiryDefault: '0'}};
    const other = {dataset: {}};
    const category = field({selectedOptions: [other]});
    const tracking = field({value: ''});
    const fields = new Map([['[name="category_id"]', category], ['[name="expiry_tracked"]', tracking]]);
    const form = {querySelector: (selector) => fields.get(selector)};
    runInNewContext(script, {
        document: {querySelectorAll: (selector) => selector === 'form[data-item-expiry-default]' ? [form] : []},
    });

    assert.equal(tracking.value, '');
    category.selectedOptions = [equipment];
    category.change();
    assert.equal(tracking.value, '0');
    category.selectedOptions = [other];
    category.change();
    assert.equal(tracking.value, '');
    category.selectedOptions = [equipment];
    category.change();
    tracking.value = '1';
    tracking.change();
    category.selectedOptions = [other];
    category.change();
    category.selectedOptions = [equipment];
    category.change();
    assert.equal(tracking.value, '1');
});
