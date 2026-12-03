import test from 'node:test';
import assert from 'node:assert/strict';
import { initCounterLive, updateCounterView } from '../../resources/js/counter-live.js';
import { Element, fakeWindow } from './dom-double.mjs';

const state = (changes = {}) => ({ counter: { code: 'A', name: 'Kaunter A', status: 'OPEN', is_active: true, staff_name: 'Pegawai', status_note: '', services_handled: 'Lain-lain' }, current: null,
    waiting: [{ id: 10, ticket_no: 'A-001', status: 'WAITING', version: 2, service_type: 'Lain-lain', business_date: '2026-10-08', time: '09:00 AM' }], waiting_count: 1, business_day: '2026-10-08', ...changes });
function fixture() {
    const root = new Element(), doc = new Element(), win = fakeWindow();
    root.dataset.stateUrl = '/kaunter/A/keadaan'; doc.nodes.set('[data-counter-live]', root); doc.createElement = (tag) => new Element(tag);
    for (const selector of ['counter-intake','counter-name','counter-officer','counter-officer-row','counter-status-label','counter-status-note','counter-status-badge','current-label','current-number','current-service','current-carry','waiting-count','services-handled','waiting-empty','waiting-list','counter-connection']) root.nodes.set('[data-'+selector+']', new Element());
    const forms = ['next','recall','serving','skip','complete'].map((action) => {
        const form = new Element('form'); form.dataset.queueAction = action;
        for (const name of ['ticket_id','expected_status','expected_version']) form.nodes.set('[name="'+name+'"]', new Element('input'));
        const button = new Element('button'); form.nodes.set('button', button); form.append(button); return form;
    });
    const statusForms = ['OPEN','PAUSED','CLOSED'].map((status) => { const form = new Element('form'); form.dataset.counterStatusAction = status; return form; });
    root.groups.set('[data-queue-action]', forms); root.groups.set('[data-counter-status-action]', statusForms);
    return { root, doc, win, forms, statusForms };
}
const field = (form, name) => form.querySelector('[name="'+name+'"]');

test('live state updates visible ticket and submitted snapshot together', () => {
    const f = fixture(); updateCounterView(f.root, state(), f.doc);
    assert.equal(field(f.forms[0], 'ticket_id').value, 10); assert.equal(field(f.forms[0], 'expected_version').value, 2); assert.equal(f.forms[0].querySelector('button').disabled, false);
    const current = { ...state().waiting[0], status: 'CALLED', version: 3 };
    updateCounterView(f.root, state({ current, waiting: [], waiting_count: 0 }), f.doc);
    assert.equal(f.root.querySelector('[data-current-number]').textContent, 'A-001');
    assert.equal(field(f.forms[1], 'ticket_id').value, 10); assert.equal(field(f.forms[1], 'expected_status').value, 'CALLED'); assert.equal(field(f.forms[1], 'expected_version').value, 3);
    assert.equal(f.forms[0].querySelector('button').disabled, true); assert.equal(f.forms[1].querySelector('button').disabled, false);
});

test('paused, closed and inactive counters disable calls while serving completion remains available', () => {
    for (const availability of [{ status: 'PAUSED', is_active: true }, { status: 'CLOSED', is_active: true }, { status: 'OPEN', is_active: false }]) {
        const f = fixture(); const serving = { ...state().waiting[0], status: 'SERVING' };
        updateCounterView(f.root, state({ counter: { ...state().counter, ...availability }, current: serving }), f.doc);
        for (const index of [0,1,2]) assert.equal(f.forms[index].querySelector('button').disabled, true);
        assert.equal(f.forms[4].querySelector('button').disabled, false); assert.equal(f.forms[3].querySelector('button').disabled, false);
    }
});

test('disabled intake is explained while staff can continue calling the existing queue', () => {
    const f = fixture();
    updateCounterView(f.root, state({ counter: { ...state().counter, accepting_tickets: false } }), f.doc);
    assert.match(f.root.querySelector('[data-counter-intake]').textContent, /Tiket baharu dihentikan/);
    assert.equal(f.forms[0].querySelector('button').disabled, false);
});

test('editable strings are literal text and carried ticket is visible', () => {
    const f = fixture(); const injection = '<img src=x onerror=alert(1)>';
    const waiting = [{ ...state().waiting[0], service_type: injection, business_date: '2026-10-07' }];
    updateCounterView(f.root, state({ counter: { ...state().counter, staff_name: injection, status_note: '<script>alert(1)</script>' }, waiting, current: { ...waiting[0], status: 'SERVING' } }), f.doc);
    assert.equal(f.root.querySelector('[data-counter-officer]').textContent, injection);
    assert.equal(f.root.querySelector('[data-counter-status-note]').textContent, '<script>alert(1)</script>');
    assert.ok(f.root.querySelector('[data-waiting-list]').textContent.includes(injection));
    assert.equal(f.root.querySelector('[data-current-carry]').hidden, false);
    assert.throws(() => updateCounterView(f.root, {}, f.doc), /Invalid counter state/);
});

test('focused/submitting actions preserve displayed ticket; disconnect disables actions and recovery refreshes', async () => {
    const f = fixture(); let task, options, nextState = state(); let starts = 0, stops = 0;
    initCounterLive(f.doc, f.win, { requestJson: async () => nextState, pollerFactory: (incoming, settings) => {
        task = incoming; options = settings; return { start: () => starts++, stop: () => stops++, refresh() {} };
    } });
    await task(); assert.equal(field(f.forms[0], 'ticket_id').value, 10);
    f.doc.activeElement = f.forms[0].querySelector('button');
    nextState = state({ waiting: [{ ...state().waiting[0], id: 11, ticket_no: 'A-002' }] }); await task();
    assert.equal(field(f.forms[0], 'ticket_id').value, 10, 'Focused action retains the ticket staff saw');
    f.doc.activeElement = null; await task(); assert.equal(field(f.forms[0], 'ticket_id').value, 11);
    options.onState({ state: 'disconnected' }); assert.equal(f.forms[0].querySelector('button').disabled, true); assert.match(f.root.querySelector('[data-counter-connection]').textContent, /data mungkin lapuk/);
    await task(); options.onState({ state: 'connected' }); assert.equal(f.forms[0].querySelector('button').disabled, false);
    assert.equal(f.forms[0].dispatch('submit').prevented, false); assert.equal(f.forms[0].dispatch('submit').prevented, true);
    nextState = state(); await task(); assert.equal(field(f.forms[0], 'ticket_id').value, 11, 'Pending POST retains snapshot');
    f.win.dispatch('pagehide'); f.win.dispatch('pageshow', { persisted: true }); assert.equal(stops, 1); assert.equal(starts, 2);
    await task(); assert.equal(field(f.forms[0], 'ticket_id').value, 10);
});
