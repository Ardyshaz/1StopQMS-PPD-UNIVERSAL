import assert from 'node:assert/strict';
import test from 'node:test';
import { createCounterCard, createRecentCallRow } from '../../resources/js/display-counter.js';

// A small DOM test double makes any HTML-parsing sink fail immediately. The
// tests exercise the production renderer without adding a DOM dependency.
class TestElement {
    constructor(tag) {
        this.tagName = tag;
        this.className = '';
        this.attributes = new Map();
        this.children = [];
        this.text = '';
    }

    set textContent(value) {
        this.text = String(value);
        this.children = [];
    }

    get textContent() {
        return this.text + this.children.map((child) => child.textContent).join('');
    }

    set innerHTML(_) { throw new Error('HTML parsing is forbidden for counter data'); }
    set outerHTML(_) { throw new Error('HTML parsing is forbidden for counter data'); }
    insertAdjacentHTML() { throw new Error('HTML parsing is forbidden for counter data'); }

    setAttribute(name, value) {
        this.attributes.set(name, String(value));
    }

    append(...children) {
        this.children.push(...children);
    }
}

const dom = {
    createElement: (tag) => new TestElement(tag),
    createElementNS: (_, tag) => new TestElement(tag),
};
const descendants = (node) => [node, ...node.children.flatMap(descendants)];
const byClass = (node, className) => descendants(node).find((child) => child.className.split(' ').includes(className));
const normalCounter = (changes = {}) => ({
    name: 'Sekolah Rendah',
    staff_name: 'Pn. Nurul Huda',
    status: 'OPEN',
    is_active: true,
    color_theme: 'blue',
    current: { ticket_no: 'A-001', status: 'CALLED' },
    next: ['A-002'],
    waiting_count: 2,
    ...changes,
});

for (const payload of ['<img src=x onerror=alert(1)>', '<script>alert(1)</script>']) {
    test(`editable values remain literal text: ${payload}`, () => {
        const card = createCounterCard(payload, normalCounter({
            name: payload,
            staff_name: payload,
            status: 'PAUSED',
            status_note: payload,
            current: { ticket_no: payload, status: 'CALLED' },
            next: [payload],
            waiting_count: payload,
            color_theme: payload,
        }), dom);

        assert.equal(byClass(card, 'counter-service-title').textContent, payload);
        assert.equal(byClass(card, 'counter-officer-banner').textContent, payload);
        assert.equal(byClass(card, 'display-call').textContent, payload);
        assert.equal(byClass(card, 'big-number').textContent, payload);
        assert.equal(card.attributes.get('data-counter'), payload);
        assert.equal(byClass(card, 'counter-chip').textContent, `KAUNTER ${payload}`);
        assert.ok(card.className.includes('theme-amber'));
        assert.ok(descendants(card).every((node) => !['img', 'script'].includes(node.tagName)));
        assert.ok(descendants(card).every((node) => [...node.attributes.keys()].every((name) => !/^on/i.test(name))));
        assert.ok(descendants(card).filter((node) => node.className === 'queue-val').every((node) => node.textContent.includes(payload)));
    });

    test(`closed counter note remains literal text: ${payload}`, () => {
        const card = createCounterCard('A', normalCounter({ status: 'CLOSED', status_note: payload }), dom);
        assert.equal(byClass(card, 'display-call').textContent, payload);
        assert.ok(descendants(card).every((node) => !['img', 'script'].includes(node.tagName)));
    });
}

test('called counter retains its labels, officer icon, number and queue information', () => {
    const card = createCounterCard('A', normalCounter(), dom);
    assert.equal(card.attributes.get('data-counter'), 'A');
    assert.equal(card.className, 'display-counter theme-blue is-active-call');
    assert.equal(byClass(card, 'counter-service-title').textContent, 'Sekolah Rendah');
    assert.equal(byClass(card, 'big-number').textContent, 'A-001');
    assert.equal(byClass(card, 'display-call').textContent, 'SILA KE KAUNTER A');
    assert.equal(byClass(card, 'counter-state').textContent, 'DIPANGGIL');
    assert.ok(byClass(card, 'call-pulse-beacon'));
    assert.ok(descendants(card).some((node) => node.tagName === 'svg'));
    assert.deepEqual(descendants(card).filter((node) => node.className === 'queue-val').map((node) => node.textContent), ['A-002', '2 Orang']);
});

test('serving, paused, closed and empty counters retain their Malay states', () => {
    const cases = [
        [{ current: { ticket_no: 'A-001', status: 'SERVING' } }, 'DIPANGGIL', 'SILA KE KAUNTER A'],
        [{ status: 'PAUSED', status_note: null }, 'SEDANG REHAT', 'WAKTU REHAT PEGAWAI'],
        [{ status: 'CLOSED', status_note: null }, 'DITUTUP', 'KAUNTER DITUTUP'],
        [{ is_active: false }, 'DITUTUP', 'KAUNTER DITUTUP'],
        [{ current: null, staff_name: null, next: [] }, 'BEROPERASI', 'BELUM ADA GILIRAN'],
    ];
    for (const [changes, state, message] of cases) {
        const card = createCounterCard('A', normalCounter(changes), dom);
        assert.equal(byClass(card, 'counter-state').textContent, state);
        assert.equal(byClass(card, 'display-call').textContent, message);
    }
});

test('additional counter C renders its own identity, theme, officer and queue', () => {
    const card = createCounterCard('C', normalCounter({
        name: 'Unit Tambahan',
        staff_name: 'Petugas C',
        color_theme: 'indigo',
        current: { ticket_no: 'C-001', status: 'CALLED' },
        next: ['C-002'],
    }), dom);
    assert.equal(card.attributes.get('data-counter'), 'C');
    assert.equal(card.className, 'display-counter theme-indigo is-active-call');
    assert.equal(byClass(card, 'counter-chip').textContent, 'KAUNTER C');
    assert.equal(byClass(card, 'counter-service-title').textContent, 'Unit Tambahan');
    assert.equal(byClass(card, 'counter-officer-banner').textContent, 'Petugas C');
    assert.equal(byClass(card, 'big-number').textContent, 'C-001');
    assert.equal(byClass(card, 'display-call').textContent, 'SILA KE KAUNTER C');
    assert.deepEqual(descendants(card).filter((node) => node.className === 'queue-val').map((node) => node.textContent), ['C-002', '2 Orang']);
});

test('recent call rows apply each counter color theme to the row and counter badge', () => {
    const rowA = createRecentCallRow({ ticket_no: '1018', counter_code: 'A', color_theme: 'blue', time: '12:10 PM' }, { isLatest: false }, dom);
    assert.equal(rowA.className, 'recent-call-row theme-blue');
    assert.equal(byClass(rowA, 'recent-call-num').textContent, '1018');
    assert.equal(byClass(rowA, 'recent-call-counter').className, 'recent-call-counter theme-blue');
    assert.equal(byClass(rowA, 'recent-call-counter').textContent, 'KAUNTER A');
    assert.equal(byClass(rowA, 'recent-call-time').textContent, '12:10 PM');

    const rowB = createRecentCallRow({ ticket_no: '2020', counter_code: 'B', time: '12:17 PM' }, { isLatest: true, theme: 'emerald' }, dom);
    assert.equal(rowB.className, 'recent-call-row theme-emerald is-latest');
    assert.equal(byClass(rowB, 'recent-call-counter').className, 'recent-call-counter theme-emerald');
    assert.equal(byClass(rowB, 'recent-call-counter').textContent, 'KAUNTER B');

    const fallback = createRecentCallRow({ ticket_no: '9999', counter_code: 'Z', color_theme: '<script>' }, {}, dom);
    assert.equal(fallback.className, 'recent-call-row theme-amber');
    assert.equal(byClass(fallback, 'recent-call-counter').className, 'recent-call-counter theme-amber');
});
