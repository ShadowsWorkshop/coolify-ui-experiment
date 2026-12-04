// x-keep-on-back: a list page keeps its view state (view, sort, page, search …) when the user comes
// back with the browser Back or Forward button.
//
// For Back and Forward, wire:navigate keeps a copy of the page HTML and starts Alpine again on that
// copy. Without this, x-data starts again from its server-rendered values: the view of the first
// load (RemembersCanvasView::listView, not the view chosen after it) and page 1. Just before
// Livewire takes the copy (livewire:navigating), the directive writes the named properties into an
// attribute of the element; when Alpine starts on the copy, it puts them back.
//
//   <div x-data="{ viewMode: 'table', page: 1 }" x-keep-on-back="viewMode page">
//
// It also removes ?view= (the "List view" link of a canvas) from the address: the server has
// remembered that view in its cookie. Else a reload, or a Back that Livewire loads again from the
// server, opens that view again and not the one the user chose later.

const ATTRIBUTE = 'data-kept-state';

/** The named properties of an Alpine component as JSON. */
export function keptState(data, names) {
    return JSON.stringify(Object.fromEntries(names.filter((name) => name in data).map((name) => [name, data[name]])));
}

/** Puts the named properties of keptState() JSON back; invalid or missing JSON changes nothing. */
export function restoreKeptState(data, json, names) {
    let saved;
    try {
        saved = JSON.parse(json ?? 'null');
    } catch {
        return;
    }
    if (!saved || typeof saved !== 'object') return;
    for (const name of names) {
        if (Object.hasOwn(saved, name)) data[name] = saved[name];
    }
}

/** The address without its ?view= query, or null when it has none. */
export function withoutViewQuery(href) {
    const url = new URL(href);
    if (!url.searchParams.has('view')) return null;
    url.searchParams.delete('view');
    return url.toString();
}

export function registerKeepOnBack(Alpine, { document = window.document, history = window.history, location = window.location } = {}) {
    Alpine.directive('keep-on-back', (el, { expression }, { cleanup }) => {
        const names = expression.split(/\s+/).filter(Boolean);
        const data = Alpine.$data(el);
        restoreKeptState(data, el.getAttribute(ATTRIBUTE), names);

        const address = withoutViewQuery(location.href);
        if (address) history.replaceState(history.state, '', address);

        const keep = () => {
            // A Back or Forward swap removes the page without an Alpine cleanup.
            if (!el.isConnected) return document.removeEventListener('livewire:navigating', keep);
            el.setAttribute(ATTRIBUTE, keptState(data, names));
        };
        document.addEventListener('livewire:navigating', keep);
        cleanup(() => document.removeEventListener('livewire:navigating', keep));
    });
}
