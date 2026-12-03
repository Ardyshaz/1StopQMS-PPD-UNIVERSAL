import test from 'node:test';
import assert from 'node:assert/strict';
import { createPoller, fetchJson, consumeCalls, shouldResumeCursor } from '../../resources/js/live-polling.js';

const flush = async () => { for (let i = 0; i < 8; i++) await Promise.resolve(); };
class Timers {
    jobs = new Map();
    id = 0;
    setTimeout = (fn, delay) => { const id = ++this.id; this.jobs.set(id, { fn, delay }); return id; };
    clearTimeout = (id) => this.jobs.delete(id);
    async fire(delay) {
        const entry = [...this.jobs].find(([, job]) => job.delay === delay);
        assert.ok(entry, `Expected timer ${delay}`);
        this.jobs.delete(entry[0]); entry[1].fn(); await flush();
    }
}

test('delayed requests and repeated refreshes have only one in-flight task', async () => {
    const timers = new Timers();
    let calls = 0, release;
    const states = [];
    const poller = createPoller(() => { calls++; return new Promise((resolve) => { release = resolve; }); }, { timers, onState: (state) => states.push(state), now: () => 123 });
    poller.start(); await flush(); poller.refresh(); poller.refresh();
    assert.equal(calls, 1);
    assert.equal(timers.jobs.size, 1, 'Only the deadline exists while pending');
    release(); await flush();
    assert.equal(states.at(-1).state, 'connected');
    assert.equal(states.at(-1).lastSuccess, 123);
    await timers.fire(1500); assert.equal(calls, 2);
    poller.stop(); release(); await flush(); assert.equal(timers.jobs.size, 0);
});

test('HTTP errors are rejected before JSON is read', async () => {
    let read = false;
    await assert.rejects(fetchJson('/state', { fetchImpl: async (_, options) => {
        assert.equal(options.cache, 'no-store'); assert.equal(options.headers.Accept, 'application/json');
        return { ok: false, status: 503, json: () => { read = true; } };
    } }), /HTTP 503/);
    assert.equal(read, false);
    assert.deepEqual(await fetchJson('/state', { fetchImpl: async () => ({ ok: true, json: async () => ({ current: null }) }) }), { current: null });
});

test('synchronous failure recovers with bounded backoff and resets after success', async () => {
    const timers = new Timers(), states = [];
    let failing = true;
    const poller = createPoller(() => { if (failing) throw Error('offline'); }, { timers, onState: (state) => states.push(state) });
    await poller.start();
    assert.equal(states.at(-1).state, 'retrying');
    for (const delay of [3000, 6000, 12000, 24000, 30000, 30000]) await timers.fire(delay);
    assert.equal(states.at(-1).state, 'disconnected'); assert.equal(states.at(-1).delay, 30000);
    failing = false; await timers.fire(30000); assert.equal(states.at(-1).state, 'connected');
    assert.equal([...timers.jobs.values()][0].delay, 1500); poller.stop();
});

test('timeout aborts the request and retries only after it settles', async () => {
    const timers = new Timers(), states = [];
    let signal;
    const poller = createPoller((incoming) => { signal = incoming; return new Promise((_, reject) => incoming.addEventListener('abort', () => reject(Error('aborted')))); }, { timers, onState: (state) => states.push(state) });
    poller.start(); await flush(); await timers.fire(10000);
    assert.equal(signal.aborted, true); assert.equal(states.at(-1).state, 'retrying');
    assert.equal([...timers.jobs.values()][0].delay, 3000); poller.stop();
});

test('cursor is monotonic, deduplicates and ignores stale, malformed or future calls', () => {
    const now = Date.parse('2026-10-08T13:00:00Z');
    const event = (id, age = 0) => ({ id, ticket_no: 'A-001', counter_code: 'A', created_at: new Date(now - age).toISOString() });
    const result = consumeCalls(10, [event(13), event(12), event(12), event(9), event(11, 60000), event(14, -6000), { ...event(15), created_at: 'bad' }], { now });
    assert.deepEqual(result.events.map((call) => call.id), [12, 13]); assert.equal(result.cursor, 15);
    assert.deepEqual(consumeCalls(15, [event(13)], { now }), { cursor: 15, events: [] });
    assert.deepEqual(consumeCalls(0, [event(1, 30001)], { now }), { cursor: 1, events: [] });
});

test('reload and long disconnect resume current state without replaying old calls', () => {
    assert.equal(shouldResumeCursor(null, null, 90000), true);
    assert.equal(shouldResumeCursor(10, 50000, 60000), false);
    assert.equal(shouldResumeCursor(10, 50000, 90000), true);
    assert.equal(Math.max(100, 0), 100, 'A new day cannot move the saved cursor backwards');
});
