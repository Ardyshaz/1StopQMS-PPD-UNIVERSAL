const THEMES = new Set(['blue', 'emerald', 'indigo', 'amber', 'rose', 'cyan']);

export const resolveCounterTheme = (theme) => (THEMES.has(theme) ? theme : 'amber');

export const createRecentCallRow = (item, { isLatest = false, theme = null } = {}, dom = document) => {
    const element = (tag, className = '', text = null) => {
        const node = dom.createElement(tag);
        node.className = className;
        if (text !== null) node.textContent = String(text);
        return node;
    };
    const resolvedTheme = resolveCounterTheme(item.color_theme ?? theme);
    const row = element('div', `recent-call-row theme-${resolvedTheme}${isLatest ? ' is-latest' : ''}`);
    const num = element('strong', 'recent-call-num', item.ticket_no ?? '');
    const meta = element('div', 'recent-call-meta');
    const badge = element('span', `recent-call-counter theme-${resolvedTheme}`, `KAUNTER ${item.counter_code ?? ''}`);
    const time = element('span', 'recent-call-time', item.time || '');
    meta.append(badge, time);
    row.append(num, meta);
    return row;
};

// Both the lobby display and admin preview use this renderer. Editable values
// are text nodes or attribute values; they are never parsed as HTML.
export const createCounterCard = (code, info, dom = document) => {
    const element = (tag, className = '', text = null) => {
        const node = dom.createElement(tag);
        node.className = className;
        if (text !== null) node.textContent = String(text);
        return node;
    };
    const current = info.current;
    const called = current?.status === 'CALLED' || current?.status === 'SERVING';
    const paused = info.status === 'PAUSED';
    const closed = info.status === 'CLOSED' || info.is_active === false;
    const theme = resolveCounterTheme(info.color_theme);
    let stateClass = 'state-ready';
    let stateLabel = 'BEROPERASI';
    let callText = 'BELUM ADA GILIRAN';

    if (closed) {
        stateClass = 'state-closed';
        stateLabel = 'DITUTUP';
        callText = info.status_note || 'KAUNTER DITUTUP';
    } else if (paused) {
        stateClass = 'state-paused';
        stateLabel = 'SEDANG REHAT';
        callText = info.status_note || 'WAKTU REHAT PEGAWAI';
    } else if (called) {
        stateClass = 'state-called';
        stateLabel = 'DIPANGGIL';
        callText = `SILA KE KAUNTER ${code}`;
    } else if (current) {
        callText = 'SEDANG MENUNGGU';
    }

    const card = element('section', `display-counter theme-${theme}${called ? ' is-active-call' : ''}${paused ? ' is-paused' : ''}${closed ? ' is-closed' : ''}`);
    card.setAttribute('data-counter', String(code));
    const topLine = element('div', 'counter-topline');
    const badges = element('div', 'counter-badge-group');
    badges.append(element('span', 'counter-chip', `KAUNTER ${code}`), element('span', 'counter-service-title', info.name ?? ''));
    const state = element('div', `counter-state ${stateClass}`);
    state.append(element('span', 'state-dot'), element('span', '', stateLabel));
    topLine.append(badges, state);
    card.append(topLine);

    if (info.staff_name) {
        const officer = element('div', 'counter-officer-banner');
        officer.setAttribute('title', 'Pegawai Bertugas');
        const icon = dom.createElementNS('http://www.w3.org/2000/svg', 'svg');
        for (const [name, value] of Object.entries({ width: '12', height: '12', viewBox: '0 0 24 24', fill: 'none', stroke: 'currentColor', 'stroke-width': '2.5' })) {
            icon.setAttribute(name, value);
        }
        const path = dom.createElementNS('http://www.w3.org/2000/svg', 'path');
        path.setAttribute('d', 'M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2');
        const circle = dom.createElementNS('http://www.w3.org/2000/svg', 'circle');
        circle.setAttribute('cx', '12');
        circle.setAttribute('cy', '7');
        circle.setAttribute('r', '4');
        icon.append(path, circle);
        officer.append(icon, element('span', '', info.staff_name));
        card.append(officer);
    }

    const chamber = element('div', 'counter-chamber');
    const call = element('div', `display-call${called ? ' is-called' : ''}`);
    if (called && !closed && !paused) call.append(element('span', 'call-pulse-beacon'));
    call.append(element('span', '', callText));
    chamber.append(
        element('div', 'counter-ticket-label', 'NOMBOR GILIRAN'),
        element('div', `big-number ${current?.ticket_no ? 'has-ticket' : 'no-ticket'}`, current?.ticket_no ?? '—'),
        call,
    );
    card.append(chamber);

    const strip = element('div', 'queue-strip');
    const next = element('div', 'queue-tile');
    next.append(element('span', 'queue-label', 'SETERUSNYA'), element('strong', 'queue-val', info.next?.[0] ?? '—'));
    const waiting = element('div', 'queue-tile');
    const count = element('strong', 'queue-val', info.waiting_count ?? 0);
    count.append(element('span', 'queue-unit', ' Orang'));
    waiting.append(element('span', 'queue-label', 'MENUNGGU'), count);
    strip.append(next, waiting);
    card.append(strip);
    return card;
};
