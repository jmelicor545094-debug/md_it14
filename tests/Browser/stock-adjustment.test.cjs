const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { join } = require('node:path');
const { test } = require('node:test');
const { runInNewContext } = require('node:vm');

const script = readFileSync(join(__dirname, '../../public/medcare.js'), 'utf8');

function control(attributes = {}) {
    const listeners = new Map();
    return {
        ...attributes,
        addEventListener(event, listener) { listeners.set(event, listener); },
        dispatch(event) { listeners.get(event)(); },
    };
}

function adjustmentForm() {
    const batch = control({value: '', selectedOptions: [{dataset: {}}]});
    const direction = control({value: ''});
    const quantity = control({value: '9', setCustomValidity(message) { this.error = message; }});
    const reason = control({value: ''});
    const notes = control({value: '', setCustomValidity(message) { this.error = message; }});
    const noteLabel = {};
    const noteHelp = {};
    const details = ['item', 'lot', 'expiry', 'balance'].map((name) => ({dataset: {batchDetail: name}}));
    const panel = {querySelectorAll() { return details; }};
    const fields = new Map([
        ['[name="batch_id"]', batch], ['[name="direction"]', direction], ['[name="quantity"]', quantity],
        ['[name="reason"]', reason], ['[name="notes"]', notes], ['[data-adjustment-details]', panel],
        ['[data-adjustment-note-label]', noteLabel], ['#adjustment-note-help', noteHelp],
    ]);
    const form = {querySelector(selector) { return fields.get(selector); }};
    runInNewContext(script, {document: {
        querySelectorAll(selector) { return selector === '[data-stock-adjustment]' ? [form] : []; },
    }});
    return {batch, direction, quantity, reason, notes, noteLabel, noteHelp, details, panel};
}

test('selecting a batch shows its details and a decrease is limited to its balance', () => {
    const {batch, direction, quantity, details, panel} = adjustmentForm();
    assert.equal(panel.hidden, true);

    batch.value = '1';
    batch.selectedOptions = [{dataset: {item: 'Sterile gauze', lot: 'LOT-01', expiry: '2027-03-01', balance: '8'}}];
    batch.dispatch('change');
    assert.equal(panel.hidden, false);
    assert.deepEqual(details.map((field) => field.textContent), ['Sterile gauze', 'LOT-01', '2027-03-01', '8']);

    direction.value = 'decrease';
    direction.dispatch('change');
    assert.equal(quantity.max, '8');
    assert.match(quantity.error, /cannot exceed/);
    quantity.value = '8';
    quantity.dispatch('input');
    assert.equal(quantity.error, '');
    direction.value = 'increase';
    direction.dispatch('change');
    assert.equal(quantity.max, '1000000');
});

test('Other shows a required explanation and rejects empty or whitespace-only input', () => {
    const {reason, notes, noteLabel, noteHelp} = adjustmentForm();
    assert.equal(noteHelp.hidden, true);
    assert.equal(noteLabel.textContent, 'Note (optional)');

    reason.value = 'other';
    reason.dispatch('change');
    assert.equal(notes.required, true);
    assert.equal(noteLabel.textContent, 'Explanation (required)');
    assert.equal(noteHelp.hidden, false);
    assert.match(notes.error, /Enter an explanation/);

    notes.value = ' \t\n';
    notes.dispatch('input');
    assert.match(notes.error, /Enter an explanation/);
    notes.value = 'Training supplies returned.';
    notes.dispatch('input');
    assert.equal(notes.error, '');

    reason.value = 'damaged';
    reason.dispatch('change');
    assert.equal(notes.required, false);
    assert.equal(noteHelp.hidden, true);
    assert.equal(notes.value, 'Training supplies returned.');
});
