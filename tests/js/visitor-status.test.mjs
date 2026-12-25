import test from 'node:test';
import assert from 'node:assert/strict';
import { renderVisitorStatus } from '../../resources/js/visitor-status.js';
import { Element } from './dom-double.mjs';

function fixture() {
    const root = new Element();
    for (const name of ['ticket-state', 'status-current', 'status-ahead', 'status-counter', 'status-estimate', 'status-called', 'status-carry', 'status-live-section', 'feedback-locked', 'feedback-card']) {
        const el = new Element();
        if (name === 'feedback-card') el.hidden = true;
        root.nodes.set(`[data-${name}]`, el);
    }
    return root;
}
const data = { ticket: { status: 'WAITING', counter_code: 'A', business_date: '2026-10-08', queue_date: '2026-10-09' }, current: 'A-001', ahead: 2, counter_status: 'Beroperasi', estimate: { range: [5, 12] } };
test('visitor status updates counts, range and carried-day message without page reload', () => {
    const root = fixture(); renderVisitorStatus(root, data);
    assert.equal(root.querySelector('[data-status-current]').textContent, 'A-001');
    assert.equal(root.querySelector('[data-status-ahead]').textContent, '2');
    assert.match(root.querySelector('[data-status-estimate]').textContent, /5–12/);
    assert.equal(root.querySelector('[data-status-carry]').hidden, false);
    assert.equal(root.querySelector('[data-status-called]').hidden, true);
    assert.equal(root.querySelector('[data-status-live-section]').hidden, false);
    assert.equal(root.querySelector('[data-feedback-locked]').hidden, false);
    assert.equal(root.querySelector('[data-feedback-card]').hidden, true);
    renderVisitorStatus(root, { ...data, ticket: { ...data.ticket, status: 'CALLED' } });
    assert.equal(root.querySelector('[data-status-called]').hidden, false);
    assert.equal(root.querySelector('[data-ticket-state]').textContent, 'Dipanggil');
    assert.equal(root.querySelector('[data-status-estimate]').textContent, '');
    assert.equal(root.querySelector('[data-status-live-section]').hidden, false);
    assert.equal(root.querySelector('[data-feedback-locked]').hidden, true);
    assert.equal(root.querySelector('[data-feedback-card]').hidden, false);
    renderVisitorStatus(root, { ...data, ticket: { ...data.ticket, status: 'COMPLETED' } });
    assert.equal(root.querySelector('[data-ticket-state]').textContent, 'Selesai');
    assert.equal(root.querySelector('[data-ticket-state]').className, 'badge badge-success');
    assert.equal(root.querySelector('[data-status-live-section]').hidden, true);
    assert.equal(root.querySelector('[data-feedback-locked]').hidden, true);
    assert.equal(root.querySelector('[data-feedback-card]').hidden, false);
});
test('visitor endpoint strings stay literal text and unavailable estimate is explained', () => {
    const root = fixture(); const injection = '<img src=x onerror=alert(1)>';
    renderVisitorStatus(root, { ...data, current: injection, counter_status: injection, estimate: { range: null, reason: '<script>alert(1)</script>' } });
    assert.equal(root.querySelector('[data-status-current]').textContent, injection);
    assert.equal(root.querySelector('[data-status-counter]').textContent, injection);
    assert.equal(root.querySelector('[data-status-estimate]').textContent, '<script>alert(1)</script>');
    assert.equal(root.querySelector('[data-status-current]').children.length, 0);
});
