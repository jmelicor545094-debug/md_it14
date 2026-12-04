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
        addEventListener(name, listener) { listeners.set(name, listener); },
        dispatch(name, properties = {}) {
            const event = {
                defaultPrevented: false,
                preventDefault() { this.defaultPrevented = true; },
                ...properties,
            };
            listeners.get(name)?.(event);
            return event;
        },
    };
}

function setup() {
    const message = {};
    const cancel = control({focus() { page.activeElement = this; }});
    const styles = new Map();
    const proceed = control({classList: {toggle: (style, enabled) => styles.set(style, enabled)}});
    const selectors = {
        '[data-confirmation-message]': message,
        '[data-confirmation-cancel]': cancel,
        '[data-confirmation-proceed]': proceed,
    };
    const dialog = control({
        open: false,
        querySelector: (selector) => selectors[selector],
        showModal() { this.open = true; },
        close() { this.open = false; },
    });
    const page = control({
        querySelectorAll: (selector) => selector === '[data-confirmation-dialog]' ? [dialog] : [],
    });
    runInNewContext(script, {document: page});

    function submitter(textContent, dataset = {}, destructive = false, value = null) {
        return {
            textContent, dataset, name: value ? 'status' : '', value,
            classList: {contains: (style) => style === 'danger' && destructive},
            focus() { page.activeElement = this; },
        };
    }

    function form(dataset = {}) {
        return {
            dataset, valid: true, posted: [],
            requestSubmit(button) {
                if (!this.valid) return;
                const event = page.dispatch('submit', {target: this, submitter: button});
                if (!event.defaultPrevented) {
                    this.posted.push({_token: 'csrf-token', ...(button?.name && {[button.name]: button.value})});
                }
            },
        };
    }

    return {page, dialog, message, cancel, proceed, styles, form, submitter};
}

test('Cancel and Escape keep the original form unsubmitted and restore focus', () => {
    const {page, dialog, message, cancel, proceed, form, submitter} = setup();
    const archive = form({confirm: 'Archive this transaction?'});
    const trigger = submitter('Archive');
    archive.requestSubmit(trigger);
    assert.equal(dialog.open, true);
    assert.equal(message.textContent, 'Archive this transaction?');
    assert.equal(page.activeElement, cancel);
    assert.equal(archive.posted.length, 0);

    cancel.dispatch('click');
    assert.equal(dialog.open, false);
    assert.equal(page.activeElement, trigger);
    proceed.dispatch('click');
    assert.equal(archive.posted.length, 0);

    archive.requestSubmit(trigger);
    assert.equal(dialog.dispatch('cancel').defaultPrevented, true);
    assert.equal(dialog.open, false);
    assert.equal(page.activeElement, trigger);
    assert.equal(archive.posted.length, 0);
});

test('confirmation submits the exact clicked decision, with the original form fields, once', () => {
    const {dialog, message, proceed, styles, form, submitter} = setup();
    const decision = form();
    const approve = submitter('Approve', {confirm: 'Approve this permission request?'}, false, 'approved');
    const reject = submitter('Reject', {confirm: 'Reject this permission request?'}, true, 'rejected');

    decision.requestSubmit(reject);
    assert.equal(message.textContent, 'Reject this permission request?');
    assert.equal(proceed.textContent, 'Reject');
    assert.equal(styles.get('danger'), true);
    proceed.dispatch('click');
    proceed.dispatch('click');
    assert.equal(dialog.open, false);
    assert.deepEqual(decision.posted, [{_token: 'csrf-token', status: 'rejected'}]);

    decision.requestSubmit(approve);
    assert.equal(message.textContent, 'Approve this permission request?');
    assert.equal(proceed.textContent, 'Approve');
    assert.equal(styles.get('primary'), true);
    proceed.dispatch('click');
    assert.deepEqual(decision.posted[1], {_token: 'csrf-token', status: 'approved'});
});

test('ordinary forms proceed and invalid forms still use native validation', () => {
    const {dialog, proceed, form, submitter} = setup();
    const unguarded = form();
    unguarded.requestSubmit();
    assert.equal(unguarded.posted.length, 1);
    assert.equal(dialog.open, false);

    const receipt = form({confirm: 'Post this receipt?'});
    const trigger = submitter('Post receipt');
    receipt.valid = false;
    receipt.requestSubmit(trigger);
    assert.equal(dialog.open, false);
    receipt.valid = true;
    receipt.requestSubmit(trigger);
    receipt.valid = false;
    proceed.dispatch('click');
    assert.equal(receipt.posted.length, 0);

    receipt.valid = true;
    receipt.requestSubmit(trigger);
    assert.equal(dialog.open, true);
    proceed.dispatch('click');
    assert.equal(receipt.posted.length, 1);
});
