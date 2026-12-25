import { createPoller, fetchJson } from './live-polling.js';

const TERMINAL_STATUSES = ['COMPLETED', 'SKIPPED', 'CANCELLED'];

export function renderVisitorStatus(root, data) {
    const labels = { WAITING: 'Menunggu', CALLED: 'Dipanggil', SERVING: 'Sedang Dilayan', COMPLETED: 'Selesai', SKIPPED: 'Dilangkau', CANCELLED: 'Dibatalkan' };
    const badgeClasses = { CALLED: 'badge-warning', SERVING: 'badge-info', COMPLETED: 'badge-success', SKIPPED: 'badge-neutral', CANCELLED: 'badge-danger' };
    const put = (selector, value) => { const node = root.querySelector(selector); if (node) node.textContent = String(value ?? '—'); };
    const ticket = data.ticket;
    const isTerminal = TERMINAL_STATUSES.includes(ticket.status);
    const canRate = ['CALLED', 'SERVING', 'COMPLETED'].includes(ticket.status);
    const stateBadge = root.querySelector('[data-ticket-state]');
    if (stateBadge) {
        stateBadge.textContent = String(labels[ticket.status] ?? ticket.status ?? '—');
        stateBadge.className = `badge ${badgeClasses[ticket.status] ?? 'badge-info'}`;
    }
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
    const liveSection = root.querySelector('[data-status-live-section]');
    if (liveSection) liveSection.hidden = isTerminal;
    const lockedHint = root.querySelector('[data-feedback-locked]');
    if (lockedHint) lockedHint.hidden = ticket.status !== 'WAITING' || !!data.rated;
    const feedbackCard = root.querySelector('[data-feedback-card]');
    if (feedbackCard && (canRate || data.rated)) {
        feedbackCard.hidden = false;
    }
}

export function initVisitorStatus(root) {
    const connection = root.querySelector('[data-status-connection]');
    const alertToggle = root.querySelector('[data-alert-toggle]');
    let alertsEnabled = false;
    let wakeLock = null;
    let lastStatus = null;
    let lastAhead = null;

    const triggerVisitorAlert = (urgent, message = null) => {
        if (!alertsEnabled) return;
        try {
            if (typeof navigator !== 'undefined' && typeof navigator.vibrate === 'function') {
                navigator.vibrate(urgent ? [300, 120, 300, 120, 450] : [180, 100, 180]);
            }
            if (message && typeof Notification !== 'undefined' && Notification.permission === 'granted') {
                new Notification('1Stop QMS — Giliran Anda', { body: message, tag: 'ppdku-qms-turn' });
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

    alertToggle?.addEventListener('click', async () => {
        alertsEnabled = !alertsEnabled;
        alertToggle.setAttribute('aria-pressed', String(alertsEnabled));
        alertToggle.textContent = alertsEnabled ? '🔔 Bunyi & Getar Aktif' : '🔔 Aktifkan Bunyi & Getar';
        if (alertsEnabled) {
            if (typeof Notification !== 'undefined' && Notification.permission === 'default') {
                Notification.requestPermission?.().catch(() => {});
            }
            if (navigator.wakeLock?.request) {
                navigator.wakeLock.request('screen').then((lock) => { wakeLock = lock; }).catch(() => {});
            }
            triggerVisitorAlert(false);
        } else if (wakeLock) {
            wakeLock.release?.().catch(() => {});
            wakeLock = null;
        }
    });

    if (TERMINAL_STATUSES.includes(root.dataset?.ticketStatus || '')) {
        return null;
    }

    let finished = false;
    const poller = createPoller(async (signal) => {
        const data = await fetchJson(root.dataset.stateUrl, { signal });
        if (!data.ticket || !Number.isInteger(data.ahead) || !data.estimate) throw new Error('Invalid visitor state');
        renderVisitorStatus(root, data);
        if (lastStatus !== null && data.ticket.status === 'CALLED' && lastStatus !== 'CALLED') {
            triggerVisitorAlert(true, `Nombor ${data.ticket.ticket_no} dipanggil! Sila ke Kaunter ${data.ticket.counter_code}.`);
        } else if (lastAhead !== null && data.ticket.status === 'WAITING' && data.ahead <= 2 && lastAhead > 2) {
            triggerVisitorAlert(false, `Giliran anda hampir tiba (${data.ahead} orang lagi di hadapan).`);
        }
        lastStatus = data.ticket.status;
        lastAhead = data.ahead;
        if (TERMINAL_STATUSES.includes(data.ticket.status)) {
            finished = true;
            poller.stop();
            if (wakeLock) { wakeLock.release?.().catch(() => {}); wakeLock = null; }
            if (connection) {
                connection.dataset.state = 'done';
                connection.textContent = data.ticket.status === 'COMPLETED'
                    ? 'Urusan giliran telah selesai.'
                    : 'Status giliran telah tamat.';
            }
        }
    }, { interval: 5000, onState: (state) => {
        if (!connection || finished) return;
        connection.dataset.state = state.state;
        connection.textContent = state.state === 'connected'
            ? 'Dikemas kini · ' + new Date(state.lastSuccess).toLocaleTimeString('ms-MY')
            : ['retrying', 'disconnected'].includes(state.state) ? 'Sambungan terputus. Mencuba semula…' : 'Mengemas kini…';
    } });
    poller.start();
    return poller;
}
