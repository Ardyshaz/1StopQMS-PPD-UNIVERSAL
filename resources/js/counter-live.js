import { createPoller, fetchJson } from './live-polling.js';

export function validateCounterState(state) {
    if (!state?.counter || !Array.isArray(state.waiting) || !['OPEN', 'PAUSED', 'CLOSED'].includes(state.counter.status)
        || !Number.isSafeInteger(state.waiting_count) || typeof state.business_day !== 'string') throw new Error('Invalid counter state');
}

export function updateCounterView(root, state, doc = document) {
    validateCounterState(state);
    const { counter, current, waiting } = state;
    const text = (selector, value) => { const node = root.querySelector(selector); if (node) node.textContent = value ?? ''; };
    const label = !counter.is_active || counter.status === 'CLOSED' ? 'Ditutup' : counter.status === 'PAUSED' ? 'Sedang Rehat' : 'Beroperasi';
    text('[data-counter-name]', String(counter.name).toUpperCase());
    text('[data-counter-officer]', counter.staff_name);
    root.querySelector('[data-counter-officer-row]').hidden = !counter.staff_name;
    text('[data-counter-status-label]', label);
    text('[data-counter-status-note]', counter.status_note);
    text('[data-counter-intake]', counter.accepting_tickets === false ? 'Tiket baharu dihentikan. Teruskan giliran sedia ada.' : 'Penerimaan tiket baharu dibenarkan jika kaunter beroperasi.');
    const badge = root.querySelector('[data-counter-status-badge]');
    badge.textContent = label;
    badge.className = 'status-pill ' + (label === 'Ditutup' ? 'status-closed' : counter.status === 'PAUSED' ? 'status-paused' : 'status-open');
    const canCall = counter.is_active && counter.status === 'OPEN';
    text('[data-current-label]', 'SEKARANG DIPANGGIL');
    text('[data-current-number]', current?.ticket_no ?? '—');
    text('[data-current-service]', current?.service_type ?? 'Belum ada nombor aktif');
    text('[data-counter-workflow]', !current
        ? (canCall ? 'Panggil nombor teratas apabila anda bersedia.' : 'Kaunter tidak menerima panggilan baharu. Selesaikan urusan aktif jika ada.')
        : canCall
            ? 'Nombor sedang dipanggil & dilayan. Klik Selesai apabila urusan tamat, atau Ulang Panggilan jika pelanggan belum tiba.'
            : 'Kaunter tidak beroperasi. Selesaikan atau uruskan giliran aktif dengan berhati-hati.');
    const carry = root.querySelector('[data-current-carry]');
    carry.hidden = !current || current.business_date >= state.business_day;
    carry.textContent = current ? 'Giliran dari ' + current.business_date + ' dibawa ke hari ini. Perkhidmatan diteruskan.' : '';
    const timer = root.querySelector('[data-current-timer]');
    if (timer) {
        const since = current ? (current.status === 'SERVING' ? current.serving_at : current.called_at) : null;
        timer.hidden = !current || !since;
        timer.dataset.since = since ?? '';
    }
    const isActive = current?.status === 'CALLED' || current?.status === 'SERVING';
    for (const form of root.querySelectorAll('[data-queue-action]')) {
        const action = form.dataset.queueAction;
        const target = action === 'next' ? waiting[0] : current;
        for (const [name, value] of Object.entries({ ticket_id: target?.id ?? '', expected_status: target?.status ?? '', expected_version: target?.version ?? '' })) form.querySelector('[name="' + name + '"]').value = value;
        const button = form.querySelector('button');
        form.hidden = action === 'next' ? !!current
            : action === 'recall' || action === 'serving' ? current?.status !== 'CALLED'
            : action === 'complete' ? !isActive
            : action === 'complete-next' ? !isActive || !canCall || !waiting.length
            : !current;
        button.disabled = action === 'next' ? !!current || !canCall || !target
            : action === 'skip' || action === 'transfer' ? !current
            : action === 'complete' ? !isActive
            : action === 'complete-next' ? !isActive || !canCall || !waiting.length
            : !canCall || current?.status !== 'CALLED';
        if (action === 'next') button.textContent = 'PANGGIL NOMBOR SETERUSNYA ' + (target?.ticket_no ?? '');
    }
    const skippedDrawer = root.querySelector('[data-skipped-drawer]');
    const skippedList = root.querySelector('[data-skipped-list]');
    const skippedItems = Array.isArray(state.skipped) ? state.skipped : null;
    if (skippedDrawer && skippedList && skippedItems) {
        skippedDrawer.hidden = skippedItems.length === 0;
        text('[data-skipped-count]', skippedItems.length);
        const recallUrl = skippedList.dataset.recallUrl || '';
        const csrf = doc.querySelector?.('meta[name="csrf-token"]')?.getAttribute?.('content') || '';
        skippedList.replaceChildren(...skippedItems.map((ticket) => {
            const li = doc.createElement('li');
            const info = doc.createElement('div');
            const num = doc.createElement('strong');
            num.textContent = ticket.ticket_no;
            const svc = doc.createElement('span');
            svc.className = 'muted';
            svc.textContent = ' — ' + ticket.service_type;
            info.append(num, svc);
            const form = doc.createElement('form');
            form.method = 'post';
            form.action = recallUrl;
            form.dataset.recallSkippedForm = '';
            for (const [k, v] of Object.entries({ _token: csrf, ticket_id: ticket.id, expected_version: ticket.version })) {
                const input = doc.createElement('input');
                input.type = 'hidden';
                input.name = k;
                input.value = String(v);
                form.append(input);
            }
            const btn = doc.createElement('button');
            btn.type = 'submit';
            btn.className = 'button secondary btn-xs';
            btn.disabled = !!current || !canCall;
            btn.textContent = 'Panggil Semula';
            form.append(btn);
            li.append(info, form);
            return li;
        }));
    }
    for (const form of root.querySelectorAll('[data-counter-status-action]')) form.hidden = form.dataset.counterStatusAction === 'OPEN' ? counter.status === 'OPEN' : counter.status !== 'OPEN';
    text('[data-waiting-count]', state.waiting_count);
    text('[data-waiting-count-inline]', state.waiting_count);
    text('[data-services-handled]', counter.services_handled ? 'Urusan: ' + counter.services_handled : '');
    root.querySelector('[data-waiting-empty]').hidden = waiting.length > 0;
    const clearWaitingForm = root.querySelector('[data-clear-waiting-form]');
    if (clearWaitingForm) clearWaitingForm.hidden = waiting.length === 0;
    const list = root.querySelector('[data-waiting-list]');
    list.replaceChildren(...waiting.map((ticket) => {
        const item = doc.createElement('li');
        item.style.cssText = 'font-size:0.98rem;padding:4px 0';
        const number = doc.createElement('strong');
        number.textContent = ticket.ticket_no;
        const description = doc.createElement('span');
        description.className = 'muted';
        description.textContent = (ticket.business_date < state.business_day ? ' (dibawa dari ' + ticket.business_date + ')' : '') + ' — ' + ticket.service_type;
        const time = doc.createElement('span');
        time.className = 'badge';
        time.style.cssText = 'font-size:0.75rem;margin-left:8px';
        time.textContent = ticket.time;
        item.append(number, description, time);
        return item;
    }));
}

export function initCounterLive(doc = document, win = window, { pollerFactory = createPoller, requestJson = fetchJson } = {}) {
    const root = doc.querySelector('[data-counter-live]');
    if (!root) return;
    const forms = [...root.querySelectorAll('[data-queue-action]')];
    const statusForms = [...root.querySelectorAll('[data-counter-status-action]')];
    const feedback = root.querySelector('[data-counter-feedback]');
    const baseTitle = typeof doc.title === 'string' ? doc.title.replace(/^\(\d+\)\s*/, '') : '';
    let pending = false;
    let lastApplied = null;
    let previousWaiting = null;
    let feedbackTimer = null;

    const showFeedback = (message, isError = false) => {
        if (!feedback) return;
        feedback.hidden = false;
        feedback.className = isError ? 'error counter-ajax-feedback' : 'notice counter-ajax-feedback';
        feedback.textContent = message;
        if (feedbackTimer && win.clearTimeout) win.clearTimeout(feedbackTimer);
        if (win.setTimeout) feedbackTimer = win.setTimeout(() => { feedback.hidden = true; }, 4000);
    };

    const playArrivalBeep = () => {
        try {
            const Ctx = win.AudioContext || win.webkitAudioContext;
            if (!Ctx) return;
            const ctx = new Ctx();
            const osc = ctx.createOscillator();
            const gain = ctx.createGain();
            osc.type = 'sine';
            osc.frequency.setValueAtTime(880, ctx.currentTime);
            gain.gain.setValueAtTime(0.08, ctx.currentTime);
            gain.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + 0.25);
            osc.connect(gain);
            gain.connect(ctx.destination);
            osc.start();
            osc.stop(ctx.currentTime + 0.26);
        } catch {}
    };

    const applyState = (state) => {
        updateCounterView(root, state, doc);
        lastApplied = Date.now();
        if (typeof doc.title === 'string' && baseTitle) {
            doc.title = state.waiting_count > 0 ? `(${state.waiting_count}) ${baseTitle}` : baseTitle;
        }
        if (previousWaiting === 0 && state.waiting_count > 0) playArrivalBeep();
        previousWaiting = state.waiting_count;
    };

    const locked = () => pending || forms.some((form) => form.contains(doc.activeElement));

    const submitAjax = async (form) => {
        const res = await win.fetch(form.action, {
            method: 'POST',
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            body: new FormData(form),
            credentials: 'same-origin',
        });
        const data = await res.json().catch(() => ({}));
        if (!res.ok) {
            const firstErr = data.errors ? Object.values(data.errors).flat()[0] : data.message;
            throw new Error(firstErr || 'Tindakan gagal. Sila cuba semula.');
        }
        if (data.state) applyState(data.state);
        if (data.message) showFeedback(data.message);
    };

    forms.forEach((form) => form.addEventListener('submit', (event) => {
        if (pending) { event.preventDefault(); return; }
        pending = true;
        forms.forEach((item) => { item.querySelector('button').disabled = true; });
        if (form.action && typeof win.fetch === 'function' && typeof FormData === 'function') {
            event.preventDefault();
            submitAjax(form)
                .catch((err) => { showFeedback(err.message, true); poller.refresh(); })
                .finally(() => { pending = false; });
        }
    }));

    statusForms.forEach((form) => form.addEventListener('submit', (event) => {
        if (!form.action || typeof win.fetch !== 'function' || typeof FormData !== 'function') return;
        event.preventDefault();
        submitAjax(form).catch((err) => showFeedback(err.message, true));
    }));

    // Delegated AJAX handler for dynamically rendered recall-skipped and clear-waiting forms
    if (typeof root.addEventListener === 'function') {
        root.addEventListener('submit', (event) => {
            const form = event.target?.closest?.('[data-recall-skipped-form], [data-clear-waiting-form]');
            if (!form || !form.action || typeof win.fetch !== 'function' || typeof FormData !== 'function') return;
            event.preventDefault();
            if (pending) return;
            pending = true;
            submitAjax(form)
                .catch((err) => { showFeedback(err.message, true); poller.refresh(); })
                .finally(() => { pending = false; });
        });
    }

    // Elapsed timer tick for active CALLED / SERVING ticket
    const timerNode = root.querySelector('[data-current-timer]');
    if (timerNode && typeof win.setInterval === 'function') {
        const updateTimer = () => {
            const since = timerNode.dataset.since;
            if (!since || timerNode.hidden) return;
            const secs = Math.max(0, Math.floor((Date.now() - Date.parse(since)) / 1000));
            const mins = String(Math.floor(secs / 60)).padStart(2, '0');
            const rem = String(secs % 60).padStart(2, '0');
            timerNode.textContent = `${mins}:${rem}`;
        };
        updateTimer();
        win.setInterval(updateTimer, 1000);
    }

    // Keyboard shortcuts (N = next, R = recall, C = complete)
    if (typeof win.addEventListener === 'function') {
        win.addEventListener('keydown', (event) => {
            if (event.ctrlKey || event.metaKey || event.altKey) return;
            const tag = event.target?.tagName?.toUpperCase?.() ?? '';
            if (['INPUT', 'TEXTAREA', 'SELECT'].includes(tag)) return;
            const key = String(event.key || '').toLowerCase();
            const map = { n: 'next', r: 'recall', c: 'complete' };
            const action = map[key];
            if (!action) return;
            const form = forms.find((item) => item.dataset.queueAction === action);
            const btn = form?.querySelector('button');
            if (!form || form.hidden || !btn || btn.disabled) return;
            event.preventDefault();
            btn.click();
        });
    }

    const connection = root.querySelector('[data-counter-connection]');
    const poller = pollerFactory(async (signal) => {
        const state = await requestJson(root.dataset.stateUrl, { signal });
        validateCounterState(state);
        if (!locked()) applyState(state);
    }, { onState: (status) => {
        connection.dataset.state = status.state;
        if (status.state === 'connected') connection.textContent = 'Status disambung'
            + (lastApplied ? ' · kemas kini terakhir ' + new Date(lastApplied).toLocaleTimeString('ms-MY') : '')
            + (locked() ? ' · tindakan mengekalkan tiket yang dipaparkan' : '');
        else if (['retrying', 'disconnected'].includes(status.state)) {
            connection.textContent = 'Sambungan terputus · data mungkin lapuk' + (lastApplied ? ' · kemas kini terakhir ' + new Date(lastApplied).toLocaleTimeString('ms-MY') : '');
            forms.forEach((item) => { item.querySelector('button').disabled = true; });
        }
    } });
    poller.start();
    win.addEventListener('online', () => poller.refresh());
    win.addEventListener('pagehide', () => poller.stop());
    win.addEventListener('pageshow', (event) => {
        if (event.persisted) { pending = false; poller.start(); }
    });
}
