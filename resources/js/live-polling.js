export async function fetchJson(url, { signal, fetchImpl = globalThis.fetch } = {}) {
    const response = await fetchImpl(url, { signal, headers: { Accept: 'application/json' }, cache: 'no-store' });
    if (!response.ok) throw new Error(`HTTP ${response.status}`);
    return response.json();
}

export function createPoller(task, {
    interval = 1500, timeout = 10000, maxDelay = 30000, onState = () => {},
    now = Date.now, timers = globalThis,
} = {}) {
    let stopped = true;
    let timer = null;
    let running = null;
    let controller = null;
    let failures = 0;
    let lastSuccess = null;
    const run = () => {
        if (stopped || running) return running;
        timers.clearTimeout(timer);
        controller = new AbortController();
        const signal = controller.signal;
        const deadline = timers.setTimeout(() => controller?.abort(), timeout);
        onState({ state: lastSuccess === null ? 'connecting' : 'updating', lastSuccess });
        running = Promise.resolve().then(async () => {
            let delay = interval;
            try {
                await task(signal);
                if (signal.aborted) throw new Error('Request timed out');
                failures = 0;
                lastSuccess = now();
                if (!stopped) onState({ state: 'connected', lastSuccess });
            } catch (error) {
                failures += 1;
                delay = Math.min(maxDelay, interval * (2 ** Math.min(failures, 10)));
                if (!stopped) onState({ state: failures > 1 ? 'disconnected' : 'retrying', lastSuccess, delay, error });
            } finally {
                timers.clearTimeout(deadline);
                running = null;
                controller = null;
                if (!stopped) timer = timers.setTimeout(run, delay);
            }
        });
        return running;
    };
    return {
        start() { if (stopped) { stopped = false; return run(); } return running; },
        refresh: run,
        stop() { stopped = true; timers.clearTimeout(timer); controller?.abort(); },
    };
}

export function shouldResumeCursor(cursor, lastSuccess, now = Date.now()) {
    return cursor === null || (lastSuccess !== null && now - lastSuccess > 30000);
}

export function consumeCalls(cursor, events, { now = Date.now(), maxAge = 30000 } = {}) {
    const fresh = [];
    let next = cursor;
    for (const event of [...events].sort((a, b) => a.id - b.id)) {
        if (!Number.isSafeInteger(event.id) || event.id <= next) continue;
        next = event.id;
        const age = now - Date.parse(event.created_at);
        if (age >= -5000 && age <= maxAge && typeof event.ticket_no === 'string' && typeof event.counter_code === 'string') fresh.push(event);
    }
    return { cursor: next, events: fresh };
}
