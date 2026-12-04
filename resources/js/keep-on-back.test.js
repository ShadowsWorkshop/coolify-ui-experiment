import test from 'node:test';
import assert from 'node:assert/strict';
import { keptState, registerKeepOnBack, restoreKeptState, withoutViewQuery } from './keep-on-back.js';

test('keeps only the named properties that the component has', () => {
    const data = { viewMode: 'table', page: 3, sortBy: 'memory-desc', servers: [{ name: 'a' }] };

    assert.deepEqual(JSON.parse(keptState(data, ['viewMode', 'page', 'sortBy', 'missing'])), {
        viewMode: 'table',
        page: 3,
        sortBy: 'memory-desc',
    });
});

test('puts the kept properties back and ignores other or invalid values', () => {
    const data = { viewMode: 'grid', page: 1, search: '' };

    restoreKeptState(data, '{"viewMode":"table","page":2,"servers":[]}', ['viewMode', 'page', 'search']);
    assert.deepEqual(data, { viewMode: 'table', page: 2, search: '' });

    for (const json of [null, '', 'not json', '"table"', 'null']) {
        restoreKeptState(data, json, ['viewMode']);
    }
    assert.deepEqual(data, { viewMode: 'table', page: 2, search: '' });
});

test('removes only the view query from the address', () => {
    assert.equal(withoutViewQuery('http://host/servers?view=grid'), 'http://host/servers');
    assert.equal(withoutViewQuery('http://host/p?a=1&view=table#x'), 'http://host/p?a=1#x');
    assert.equal(withoutViewQuery('http://host/servers'), null);
});

/** A fake Alpine, element and browser around the directive. */
function setup({ attribute = null, href = 'http://host/servers' } = {}) {
    let directive;
    const cleanups = [];
    const data = { viewMode: 'grid', page: 1 };
    const attributes = new Map(attribute === null ? [] : [['data-kept-state', attribute]]);
    const el = {
        isConnected: true,
        getAttribute: (name) => attributes.get(name) ?? null,
        setAttribute: (name, value) => attributes.set(name, value),
    };
    const document = new EventTarget();
    const replaced = [];
    const history = { state: { alpine: { snapshotIdx: 'key' } }, replaceState: (...args) => replaced.push(args) };
    const Alpine = { directive: (name, callback) => (directive = { name, callback }), $data: () => data };

    registerKeepOnBack(Alpine, { document, history, location: { href } });
    assert.equal(directive.name, 'keep-on-back');
    directive.callback(el, { expression: ' viewMode  page ' }, { cleanup: (callback) => cleanups.push(callback) });

    return { data, el, attributes, document, replaced, cleanup: () => cleanups.forEach((callback) => callback()) };
}

test('a page that Back restores gets the view and page it had when the user left it', () => {
    // First visit: the server rendered grid; the user picks table and page 2, then opens a server.
    const first = setup();
    first.data.viewMode = 'table';
    first.data.page = 2;
    first.document.dispatchEvent(new Event('livewire:navigating'));
    const html = first.attributes.get('data-kept-state');
    first.cleanup();

    // Back: Alpine starts again on the kept HTML, whose x-data still says grid and page 1.
    const back = setup({ attribute: html });
    assert.deepEqual(back.data, { viewMode: 'table', page: 2 });
});

test('a fresh page keeps its server-rendered values', () => {
    const { data } = setup();

    assert.deepEqual(data, { viewMode: 'grid', page: 1 });
});

test('stops listening after the Alpine cleanup and on a removed element', () => {
    const cleaned = setup();
    cleaned.cleanup();
    cleaned.data.viewMode = 'table';
    cleaned.document.dispatchEvent(new Event('livewire:navigating'));
    assert.equal(cleaned.attributes.has('data-kept-state'), false);

    const removed = setup();
    removed.el.isConnected = false;
    removed.document.dispatchEvent(new Event('livewire:navigating'));
    removed.el.isConnected = true;
    removed.document.dispatchEvent(new Event('livewire:navigating'));
    assert.equal(removed.attributes.has('data-kept-state'), false);
});

test('removes ?view= from the address and keeps the Livewire history state', () => {
    assert.deepEqual(setup({ href: 'http://host/servers?view=grid' }).replaced, [
        [{ alpine: { snapshotIdx: 'key' } }, '', 'http://host/servers'],
    ]);
    assert.deepEqual(setup().replaced, []);
});
