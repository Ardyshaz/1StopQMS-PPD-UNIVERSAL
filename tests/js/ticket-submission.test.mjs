import assert from 'node:assert/strict';
import test from 'node:test';
import { preventDuplicateSubmission } from '../../resources/js/ticket-submission.js';

const setup = (disabled = false) => {
    const handlers = {};
    const attributes = new Map();
    const button = { disabled };
    const form = {
        querySelectorAll: () => [button],
        addEventListener: (name, handler) => { handlers[name] = handler; },
        setAttribute: (name, value) => attributes.set(name, value),
        removeAttribute: (name) => attributes.delete(name),
    };
    const page = { addEventListener: (name, handler) => { handlers[name] = handler; } };
    preventDuplicateSubmission(form, page);
    const submit = (alreadyPrevented = false) => {
        const event = { defaultPrevented: alreadyPrevented, preventDefault() { this.defaultPrevented = true; } };
        handlers.submit(event);
        return event;
    };
    return { handlers, attributes, button, submit };
};

test('first submit proceeds and disables submit while a repeated submit is prevented', () => {
    const fixture = setup();
    assert.equal(fixture.submit().defaultPrevented, false);
    assert.equal(fixture.button.disabled, true);
    assert.equal(fixture.attributes.get('aria-busy'), 'true');
    assert.equal(fixture.submit().defaultPrevented, true);
});

test('a cancelled submission does not mark the form pending', () => {
    const fixture = setup();
    fixture.submit(true);
    assert.equal(fixture.button.disabled, false);
    assert.equal(fixture.attributes.has('aria-busy'), false);
    assert.equal(fixture.submit().defaultPrevented, false);
});

test('browser back restores submission controls while the server key remains unchanged', () => {
    const fixture = setup();
    fixture.submit();
    fixture.handlers.pageshow({ persisted: true });
    assert.equal(fixture.button.disabled, false);
    assert.equal(fixture.attributes.has('aria-busy'), false);
    assert.equal(fixture.submit().defaultPrevented, false);
});

test('restoring the page preserves an initially unavailable submit button', () => {
    const fixture = setup(true);
    fixture.handlers.pageshow({ persisted: true });
    assert.equal(fixture.button.disabled, true);
});
