export class Element {
    constructor(tag = 'div') {
        this.tagName = tag; this.dataset = {}; this.children = []; this.attributes = new Map();
        this.listeners = new Map(); this.nodes = new Map(); this.groups = new Map(); this.text = '';
        this.style = {};
        this.classes = new Set(); this.classList = { toggle: (name, active) => active ? this.classes.add(name) : this.classes.delete(name) };
    }
    set textContent(value) { this.text = String(value); this.children = []; }
    get textContent() { return this.text + this.children.map((node) => node.textContent).join(''); }
    set innerHTML(_) { throw Error('HTML parsing forbidden'); }
    append(...nodes) { this.children.push(...nodes); }
    replaceChildren(...nodes) { this.children = nodes; this.text = ''; }
    setAttribute(key, value) { this.attributes.set(key, String(value)); }
    getAttribute(key) { return this.attributes.get(key); }
    querySelector(selector) { return this.nodes.get(selector) ?? null; }
    querySelectorAll(selector) { return this.groups.get(selector) ?? []; }
    addEventListener(name, fn) { this.listeners.set(name, [...(this.listeners.get(name) ?? []), fn]); }
    dispatch(name, details = {}) {
        const event = { ...details, prevented: false, preventDefault() { this.prevented = true; } };
        for (const fn of this.listeners.get(name) ?? []) fn(event);
        return event;
    }
    closest() { return this.parentPane; }
    focus() { this.focused = true; }
    contains(node) { return node === this || this.children.includes(node); }
    scrollIntoView() { this.scrolled = true; }
}

export const fakeWindow = (hash = '') => {
    const win = new Element(); win.location = { hash };
    win.entries = [hash]; win.index = 0;
    win.history = {
        pushState(_, __, next) { win.entries.splice(++win.index); win.entries.push(next); win.location.hash = next; },
        replaceState(_, __, next) { win.entries[win.index] = next; win.location.hash = next; },
    };
    win.back = () => { win.location.hash = win.entries[--win.index]; win.dispatch('popstate'); };
    win.forward = () => { win.location.hash = win.entries[++win.index]; win.dispatch('popstate'); };
    return win;
};
