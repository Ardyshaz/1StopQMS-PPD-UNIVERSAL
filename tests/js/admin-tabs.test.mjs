import test from 'node:test';
import assert from 'node:assert/strict';
import { initAdminTabs } from '../../resources/js/admin-tabs.js';
import { Element, fakeWindow } from './dom-double.mjs';

function fixture(hash = '') {
    const doc = new Element(), win = fakeWindow(hash);
    const ids = ['tv-control', 'tv-materials', 'counter-management'];
    const panes = ids.map((id) => { const pane = new Element(); pane.dataset.adminTabPane = id; pane.id = 'admin-panel-' + id; return pane; });
    const buttons = ids.map((id) => { const button = new Element('button'); button.dataset.adminTabBtn = id; return button; });
    const target = new Element(); target.parentPane = panes[1]; const link = new Element('a'); link.setAttribute('href', '#display-materials');
    doc.groups.set('[data-admin-tab-btn]', buttons); doc.groups.set('[data-admin-tab-pane]', panes); doc.groups.set('a[href^="#"]', [link]);
    doc.getElementById = (id) => id === 'display-materials' ? target : panes.find((pane) => pane.id === id);
    return { doc, win, panes, buttons, link, target };
}

test('bookmarked nested section activates parent and scrolls to visible target', () => {
    const f = fixture('#display-materials'); initAdminTabs(f.doc, f.win);
    assert.equal(f.panes[1].hidden, false); assert.equal(f.panes[0].hidden, true); assert.equal(f.target.scrolled, true);
    assert.equal(f.buttons[1].getAttribute('aria-selected'), 'true'); assert.equal(f.buttons[1].tabIndex, 0); assert.equal(f.buttons[0].tabIndex, -1);
});

test('direct links, hash changes and browser back/forward activate correct panels', () => {
    const f = fixture(); initAdminTabs(f.doc, f.win);
    assert.equal(f.link.dispatch('click').prevented, true); assert.equal(f.win.location.hash, '#display-materials'); assert.equal(f.panes[1].hidden, false);
    f.buttons[2].dispatch('click'); assert.equal(f.win.location.hash, '#counter-management'); assert.equal(f.panes[2].hidden, false);
    f.win.back(); assert.equal(f.panes[1].hidden, false); f.win.forward(); assert.equal(f.panes[2].hidden, false);
    f.win.location.hash = '#tv-control'; f.win.dispatch('hashchange'); assert.equal(f.panes[0].hidden, false);
});

test('keyboard arrows wrap, Home/End select and move focus with selected state', () => {
    const f = fixture(); initAdminTabs(f.doc, f.win);
    assert.equal(f.buttons[0].dispatch('keydown', { key: 'ArrowLeft' }).prevented, true);
    assert.equal(f.panes[2].hidden, false); assert.equal(f.buttons[2].focused, true);
    f.buttons[2].dispatch('keydown', { key: 'Home' }); assert.equal(f.panes[0].hidden, false);
    f.buttons[0].dispatch('keydown', { key: 'ArrowRight' }); assert.equal(f.panes[1].hidden, false);
    f.buttons[1].dispatch('keydown', { key: 'End' }); assert.equal(f.panes[2].hidden, false);
    assert.equal(f.buttons[2].getAttribute('aria-selected'), 'true'); assert.equal(f.buttons[0].getAttribute('aria-selected'), 'false');
});

test('failed form keeps its section open and invalid hashes fail safely', () => {
    const f = fixture('#tv-control'); const feedback = new Element(); feedback.dataset.feedbackSection = 'counter-management'; f.doc.nodes.set('[data-feedback-section]', feedback);
    initAdminTabs(f.doc, f.win); assert.equal(f.win.location.hash, '#counter-management'); assert.equal(f.panes[2].hidden, false);
    f.win.location.hash = '#%invalid'; f.win.dispatch('hashchange'); assert.equal(f.panes[0].hidden, false);
});
