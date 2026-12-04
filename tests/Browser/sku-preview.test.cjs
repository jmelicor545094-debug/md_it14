const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { test } = require('node:test');
const { runInNewContext } = require('node:vm');

const script = readFileSync(new URL('../../public/medcare.js', require('node:url').pathToFileURL(__filename)), 'utf8');

function element(value = '') {
    const events = new Map();
    return {
        value,
        addEventListener(name, callback) { events.set(name, callback); },
        dispatch(name, event) { events.get(name)(event); },
    };
}

function addItemForm() {
    const category = element();
    const mode = element('auto');
    const sku = element();
    const reservation = element();
    const status = element();
    const save = element();
    const controls = new Map([
        ['[name="category_id"]', category], ['[name="sku_mode"]', mode],
        ['[name="code"]', sku], ['[name="sku_reservation"]', reservation],
        ['#item-code-help', status], ['.form-actions button', save],
        ['[data-sku-retry]', element()], ['[name="_token"]', element('csrf-token')],
    ]);
    const form = Object.assign(element(), {
        querySelector: (selector) => controls.get(selector),
        dataset: {skuPreviewUrl: '/catalog/items/sku-preview'},
    });
    const requests = [];
    runInNewContext(script, {
        document: {querySelectorAll: (selector) => selector === 'form[data-sku-preview-url]' ? [form] : []},
        fetch: (_, options) => new Promise((resolve) => {
            requests.push({
                category: JSON.parse(options.body).category_id,
                respond: (code, reservation) => resolve({ok: true, json: async () => ({code, reservation})}),
            });
        }),
    });
    return {category, mode, sku, reservation, status, save, requests};
}

const settle = () => new Promise(setImmediate);

test('empty category has no preview; category changes display only the current reserved SKU', async () => {
    const {category, sku, reservation, status, save, requests} = addItemForm();
    assert.equal(status.textContent, 'Select a category to preview the SKU.');
    assert.equal(sku.value, '');
    assert.equal(save.disabled, true);
    assert.equal(requests.length, 0);

    category.value = '1';
    category.dispatch('change');
    requests[0].respond('DMC-PPE-000123', 'ppe-token');
    await settle();
    assert.equal(sku.value, 'DMC-PPE-000123');
    assert.equal(reservation.value, 'ppe-token');
    assert.equal(save.disabled, false);

    category.value = '2';
    category.dispatch('change');
    category.value = '3';
    category.dispatch('change');
    assert.equal(save.disabled, true);
    assert.deepEqual(requests.map((request) => request.category), ['1', '2', '3']);
    requests[2].respond('DMC-CE-000125', 'ce-token');
    requests[1].respond('DMC-MC-000124', 'mc-token');
    await settle();
    assert.equal(sku.value, 'DMC-CE-000125');
    assert.equal(reservation.value, 'ce-token');
    assert.equal(save.disabled, false);
});

test('custom SKU stays editable and survives a category change and an older automatic response', async () => {
    const {category, mode, sku, reservation, requests} = addItemForm();
    category.value = '1';
    category.dispatch('change');
    mode.value = 'custom';
    mode.dispatch('change');
    sku.value = 'INTERNAL-007';
    sku.dispatch('input');
    category.value = '2';
    category.dispatch('change');
    requests[0].respond('DMC-PPE-000123', 'ppe-token');
    await settle();
    assert.equal(sku.readOnly, false);
    assert.equal(sku.value, 'INTERNAL-007');
    assert.equal(reservation.value, '');
    assert.equal(requests.length, 1);
});
