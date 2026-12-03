import { createPoller, fetchJson } from './live-polling.js';

export function renderVisitorStatus(root, data) {
    const labels = { WAITING: 'Menunggu', CALLED: 'Dipanggil', SERVING: 'Sedang Dilayan', COMPLETED: 'Selesai', SKIPPED: 'Dilangkau', CANCELLED: 'Dibatalkan' };
    const put = (selector, value) => { const node = root.querySelector(selector); if (node) node.textContent = String(value ?? '—'); };
    const ticket = data.ticket;
    put('[data-ticket-state]', labels[ticket.status] ?? ticket.status);
    put('[data-status-current]', data.current);
    put('[data-status-ahead]', data.ahead);
    put('[data-status-counter]', data.counter_status);
    const range = data.estimate?.range;
    put('[data-status-estimate]', ticket.status !== 'WAITING' ? '' : range
        ? `Anggaran menunggu: ${range[0]}–${range[1]} minit. Anggaran boleh berubah.`
        : data.estimate?.reason ?? 'Data belum mencukupi.');
    const called = root.querySelector('[data-status-called]');
    if (called) { called.hidden = ticket.status !== 'CALLED'; called.textContent = `NOMBOR ANDA DIPANGGIL — SILA KE KAUNTER ${ticket.counter_code}`; }
    const carry = root.querySelector('[data-status-carry]');
    if (carry) {
        carry.hidden = ticket.business_date >= ticket.queue_date;
        carry.textContent = `Giliran asal ${ticket.business_date} dibawa ke ${ticket.queue_date} tanpa menukar nombor atau status perkhidmatan.`;
    }
}

export function initVisitorStatus(root) {
    const connection = root.querySelector('[data-status-connection]');
    const alertToggle = root.querySelector('[data-alert-toggle]');
    let alertsEnabled = false;
    let lastStatus = null;
    let lastAhead = null;

    const triggerVisitorAlert = (urgent) => {
        if (!alertsEnabled) return;
        try {
            if (typeof navigator !== 'undefined' && typeof navigator.vibrate === 'function') {
                navigator.vibrate(urgent ? [250, 120, 250, 120, 350] : [180, 100, 180]);
            }
            const Ctx = window.AudioContext || window.webkitAudioContext;
            if (!Ctx) return;
            const ctx = new Ctx();
            const tones = urgent ? [660, 880, 1046] : [660, 880];
            tones.forEach((freq, i) => {
                const osc = ctx.createOscillator();
                const gain = ctx.createGain();
                osc.type = 'sine';
                osc.frequency.setValueAtTime(freq, ctx.currentTime + i * 0.16);
                gain.gain.setValueAtTime(0.12, ctx.currentTime + i * 0.16);
                gain.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + i * 0.16 + 0.22);
                osc.connect(gain);
                gain.connect(ctx.destination);
                osc.start(ctx.currentTime + i * 0.16);
                osc.stop(ctx.currentTime + i * 0.16 + 0.24);
            });
        } catch {}
    };

    alertToggle?.addEventListener('click', () => {
        alertsEnabled = !alertsEnabled;
        alertToggle.setAttribute('aria-pressed', String(alertsEnabled));
        alertToggle.textContent = alertsEnabled ? '🔔 Bunyi & Getar Aktif' : '🔔 Aktifkan Bunyi & Getar';
        if (alertsEnabled) triggerVisitorAlert(false);
    });

    const poller = createPoller(async (signal) => {
        const data = await fetchJson(root.dataset.stateUrl, { signal });
        if (!data.ticket || !Number.isInteger(data.ahead) || !data.estimate) throw new Error('Invalid visitor state');
        renderVisitorStatus(root, data);
        if (lastStatus !== null && data.ticket.status === 'CALLED' && lastStatus !== 'CALLED') {
            triggerVisitorAlert(true);
        } else if (lastAhead !== null && data.ticket.status === 'WAITING' && data.ahead <= 1 && lastAhead > 1) {
            triggerVisitorAlert(false);
        }
        lastStatus = data.ticket.status;
        lastAhead = data.ahead;
    }, { interval: 5000, onState: (state) => {
        if (!connection) return;
        connection.dataset.state = state.state;
        connection.textContent = state.state === 'connected'
            ? 'Dikemas kini · ' + new Date(state.lastSuccess).toLocaleTimeString('ms-MY')
            : ['retrying', 'disconnected'].includes(state.state) ? 'Sambungan terputus. Mencuba semula…' : 'Mengemas kini…';
    } });
    poller.start();
    return poller;
}
