export function initAdminTabs(doc = document, win = window) {
    const buttons = [...doc.querySelectorAll('[data-admin-tab-btn]')];
    const panes = [...doc.querySelectorAll('[data-admin-tab-pane]')];
    if (!buttons.length) return;
    const paneFor = (hash) => {
        let id;
        try { id = decodeURIComponent(hash.replace(/^#/, '')); } catch { return null; }
        return panes.find((pane) => pane.dataset.adminTabPane === id || pane.id === id)
            ?? doc.getElementById(id)?.closest('[data-admin-tab-pane]');
    };
    const activate = (hash, focus = false) => {
        const pane = paneFor(hash) ?? panes[0];
        for (const item of panes) { item.classList.toggle('is-active', item === pane); item.hidden = item !== pane; }
        for (const button of buttons) {
            const selected = button.dataset.adminTabBtn === pane.dataset.adminTabPane;
            button.classList.toggle('is-active', selected);
            button.setAttribute('aria-selected', String(selected));
            button.tabIndex = selected ? 0 : -1;
            if (selected && focus) button.focus();
        }
        return pane;
    };
    const navigate = (id, focus = false) => {
        if (win.location.hash !== `#${id}`) win.history.pushState(null, '', `#${id}`);
        activate(`#${id}`, focus);
    };
    buttons.forEach((button, index) => {
        button.addEventListener('click', () => navigate(button.dataset.adminTabBtn));
        button.addEventListener('keydown', (event) => {
            const keys = { ArrowRight: (index + 1) % buttons.length, ArrowLeft: (index + buttons.length - 1) % buttons.length, Home: 0, End: buttons.length - 1 };
            if (keys[event.key] === undefined) return;
            event.preventDefault();
            navigate(buttons[keys[event.key]].dataset.adminTabBtn, true);
        });
    });
    doc.querySelectorAll('[data-admin-tab-jump]').forEach((button) => button.addEventListener('click', () => {
        navigate(button.dataset.adminTabJump, true);
        doc.getElementById(`admin-panel-${button.dataset.adminTabJump}`)?.scrollIntoView({ block: 'start', behavior: 'smooth' });
    }));
    doc.querySelectorAll('a[href^="#"]').forEach((link) => link.addEventListener('click', (event) => {
        const hash = link.getAttribute('href');
        if (!paneFor(hash)) return;
        event.preventDefault();
        navigate(hash.slice(1));
        doc.getElementById(hash.slice(1))?.scrollIntoView({ block: 'start' });
    }));
    const feedback = doc.querySelector('[data-feedback-section]')?.dataset.feedbackSection;
    if (feedback) { win.history.replaceState(null, '', `#${feedback}`); activate(`#${feedback}`); }
    else {
        activate(win.location.hash);
        let id;
        try { id = decodeURIComponent(win.location.hash.slice(1)); } catch { id = ''; }
        if (paneFor(win.location.hash)) doc.getElementById(id)?.scrollIntoView({ block: 'start' });
    }
    win.addEventListener('hashchange', () => activate(win.location.hash));
    win.addEventListener('popstate', () => activate(win.location.hash));
}
