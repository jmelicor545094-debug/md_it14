const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { join } = require('node:path');
const { test } = require('node:test');
const { runInNewContext } = require('node:vm');

const script = readFileSync(join(__dirname, '../../public/medcare.js'), 'utf8');

function element(attributes = {}) {
    const listeners = new Map();
    return {
        ...attributes,
        addEventListener(type, listener) { listeners.set(type, listener); },
        dispatch(type, event) { listeners.get(type)(event); },
    };
}

function option(value, search, lowStock) {
    return {
        value,
        dataset: {search, lowStock},
        cloneNode() { return option(value, search, lowStock); },
    };
}

test('purchase orders filter low stock by default and can find and keep an active tray selection', () => {
    const placeholder = option('', '', '0');
    const lowStock = option('1', 'Low-stock supply LOW-ITEM', '1');
    const tray = option('2', 'Stainless Steel Tray STEEL-TRAY', '0');
    const select = {
        value: '',
        options: [placeholder, lowStock],
        matches(selector) { return selector === '[data-order-item]'; },
        replaceChildren(...options) { this.options = options; },
    };
    const remove = element();
    const row = {dataset: {line: '0'}, querySelector: (selector) => selector === '[data-remove-line]' ? remove : null};
    const rows = element({
        children: [row],
        querySelectorAll: (selector) => selector === '[data-line]' ? [row] : [select],
    });
    const mode = element({value: 'low'});
    const search = element({value: ''});
    const results = element();
    const fields = new Map([
        ['[data-lines]', rows], ['template', {}], ['[data-add-line]', element()],
        ['[data-order-mode]', mode], ['[data-order-search]', search], ['[data-order-results]', results],
        ['[data-order-options]', {content: {children: [lowStock, tray]}}],
    ]);
    const form = {querySelector: (selector) => fields.get(selector)};
    runInNewContext(script, {
        document: {querySelectorAll: (selector) => selector === '[data-line-form]' ? [form] : []},
    });
    const ids = () => select.options.map((item) => item.value);

    assert.deepEqual(ids(), ['', '1']);
    search.value = 'stainless steel';
    search.dispatch('input');
    assert.deepEqual(ids(), ['']);
    assert.match(results.textContent, /Try All active items/);

    mode.value = 'all';
    mode.dispatch('change');
    assert.deepEqual(ids(), ['', '2']);
    search.value = 'STEEL-TRAY';
    search.dispatch('input');
    assert.deepEqual(ids(), ['', '2']);

    select.value = '2';
    rows.dispatch('change', {target: select});
    search.value = '';
    search.dispatch('input');
    mode.value = 'low';
    mode.dispatch('change');
    assert.equal(select.value, '2');
    assert.ok(ids().includes('1'));
    select.value = '1';
    rows.dispatch('change', {target: select});
    assert.deepEqual(ids(), ['', '1']);
});
