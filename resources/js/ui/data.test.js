import { test } from 'node:test';
import assert from 'node:assert/strict';

import { gauge } from './data.js';

test('gauge takes a free unit for static readouts', () => {
    const g = gauge(12, 16, 'GB');
    assert.equal(g.text, '12');
    assert.equal(g.unit, 'GB');
    assert.equal(g.tone, 'warn');
    assert.equal(gauge(null).tone, 'none');
});

import { tableCompare, tableNextSort, tableParseSort, tableSortValue, tableTemplate } from './data.js';

test('table sort values parse numbers and dates, empty is null', () => {
    assert.equal(tableSortValue(' 12 ', 'number'), 12);
    assert.equal(tableSortValue('1,204', 'number'), 1204);
    assert.equal(tableSortValue('n/a', 'number'), null);
    assert.equal(tableSortValue('-', 'text'), null);
    assert.equal(tableSortValue('2026-01-02', 'date'), Date.parse('2026-01-02'));
    assert.equal(tableSortValue('1700000000', 'date'), 1700000000);
    assert.equal(tableSortValue('  web   2 '), 'web 2');
});

test('table compare: numbers, natural text, empty last in both directions', () => {
    const sort = (values, dir) => [...values].sort((a, b) => tableCompare(a, b, dir));
    assert.deepEqual(sort([10, null, 2, 33], 'asc'), [2, 10, 33, null]);
    assert.deepEqual(sort([10, null, 2, 33], 'desc'), [33, 10, 2, null]);
    assert.deepEqual(sort(['web-10', 'Web-2', 'api'], 'asc'), ['api', 'Web-2', 'web-10']);
});

test('table sort cycle follows Gitbay: numbers start high to low, same column flips', () => {
    assert.deepEqual(tableNextSort(null, 'name'), { key: 'name', dir: 'asc' });
    assert.deepEqual(tableNextSort(null, 'resources', 'number'), { key: 'resources', dir: 'desc' });
    assert.deepEqual(tableNextSort({ key: 'name', dir: 'asc' }, 'name'), { key: 'name', dir: 'desc' });
    assert.deepEqual(tableNextSort({ key: 'name', dir: 'desc' }, 'name'), { key: 'name', dir: 'asc' });
    assert.deepEqual(tableParseSort('created-at-desc'), { key: 'created-at', dir: 'desc' });
    assert.deepEqual(tableParseSort('name'), { key: 'name', dir: 'asc' });
    assert.equal(tableParseSort(''), null);
});

test('table template: kept widths in px, the last column takes the rest', () => {
    assert.equal(tableTemplate(['a', 'b', 'c'], { a: 200, c: 90 }), '200px minmax(0, 1fr) minmax(0, 1fr)');
});

import {
    tableCanHide,
    tableDefaultHidden,
    tableHiddenColumns,
    tableSortFallback,
    tableToggleColumn,
    tableTrackMin,
    tableTracks,
} from './data.js';

// Server table: Server (first, locked), five usage columns, Updates, Actions (hideable=false).
const serverColumns = [
    { key: 'name', label: 'Server', locked: true },
    ...['cpu', 'memory', 'disk', 'inbound', 'outbound', 'updates'].map((key) => ({ key, label: key, locked: false })),
    { key: 'actions', label: 'Actions', locked: true },
];

test('column visibility: locked columns never hide, one other column always stays', () => {
    assert.equal(tableCanHide(serverColumns, [], 'name'), false);
    assert.equal(tableCanHide(serverColumns, [], 'actions'), false);
    assert.equal(tableCanHide(serverColumns, [], 'cpu'), true);
    const allButUpdates = ['cpu', 'memory', 'disk', 'inbound', 'outbound'];
    assert.equal(tableCanHide(serverColumns, allButUpdates, 'updates'), false);
    assert.deepEqual(tableToggleColumn(serverColumns, allButUpdates, 'updates'), allButUpdates);
    assert.deepEqual(tableToggleColumn(serverColumns, ['cpu'], 'cpu'), []);
    assert.deepEqual(tableToggleColumn(serverColumns, ['cpu'], 'disk'), ['cpu', 'disk']);
    assert.deepEqual(tableToggleColumn(serverColumns, [], 'name'), []);
});

test('column visibility: kept keys are cleaned (unknown, locked, duplicate, all hidden)', () => {
    assert.deepEqual(tableHiddenColumns(serverColumns, ['gone', 'name', 'cpu', 'cpu', 'actions']), ['cpu']);
    const every = ['cpu', 'memory', 'disk', 'inbound', 'outbound', 'updates'];
    assert.deepEqual(tableHiddenColumns(serverColumns, every), every.slice(0, -1));
    assert.deepEqual(tableHiddenColumns(serverColumns, null), []);
    // Default (no choice yet): all columns show. The hook for viewport defaults.
    assert.deepEqual(tableDefaultHidden(serverColumns), []);
});

test('column visibility: a sort by a hidden column goes back to the first sort, else the first visible column', () => {
    const sortable = [
        { key: 'name', type: 'text' },
        { key: 'cpu', type: 'number' },
        { key: 'memory', type: 'number' },
    ];
    const byCpu = { key: 'cpu', dir: 'desc' };
    assert.equal(tableSortFallback(byCpu, ['memory'], sortable, 'name-asc'), byCpu);
    assert.deepEqual(tableSortFallback(byCpu, ['cpu'], sortable, 'memory-asc'), { key: 'memory', dir: 'asc' });
    assert.deepEqual(tableSortFallback(byCpu, ['cpu'], sortable, null), { key: 'name', dir: 'asc' });
    assert.deepEqual(tableSortFallback(byCpu, ['cpu', 'name'], sortable, 'name-asc'), { key: 'memory', dir: 'desc' });
    assert.equal(tableSortFallback(byCpu, ['cpu', 'name', 'memory'], sortable), null);
    assert.equal(tableSortFallback(null, ['cpu'], sortable), null);
});

test('grid template tracks: top level, repeat() expanded, minimum widths', () => {
    const server = ' minmax(12rem, 3fr) repeat(3, minmax(7.75rem, 1fr)) 7rem 7rem 5.75rem 5.25rem';
    const tracks = tableTracks(server);
    assert.equal(tracks.length, 8);
    assert.deepEqual(tracks.slice(0, 3), ['minmax(12rem, 3fr)', 'minmax(7.75rem, 1fr)', 'minmax(7.75rem, 1fr)']);
    assert.deepEqual(tableTracks('minmax(0,1fr) 7rem 4.5rem'), ['minmax(0,1fr)', '7rem', '4.5rem']);
    assert.deepEqual(tableTracks('repeat(2, 1fr 2rem) auto'), ['1fr', '2rem', '1fr', '2rem', 'auto']);
    assert.deepEqual(tableTracks(''), []);
    assert.equal(tableTrackMin('minmax(7.75rem, 1fr)'), 124);
    assert.equal(tableTrackMin('7rem', 10), 70);
    assert.equal(tableTrackMin('932px'), 932);
    assert.equal(tableTrackMin(' 932px '), 932);
    assert.equal(tableTrackMin('1fr'), 0);
    assert.equal(tableTrackMin('minmax(0, 1fr)'), 0);
    assert.equal(tableTrackMin('calc(100% - 2rem)'), 0);
});

import { tableWithHidden } from './data.js';

test('column visibility: a new set of visible columns drops the kept widths, the same set keeps them', () => {
    // Resized with CPU hidden (the first resize measured every visible column), then "Show all columns".
    const resized = { widths: { name: 364, memory: 172, updates: 96, actions: 64 }, sort: 'name-asc', hidden: ['cpu'] };
    const shown = tableWithHidden(resized, []);
    assert.deepEqual(shown.widths, {});
    assert.deepEqual(shown.hidden, []);
    assert.equal(shown.sort, 'name-asc');
    // Without kept widths there is no resized template: every column takes its template track (CPU is not 64px).
    assert.equal(Object.keys(shown.widths).length, 0);
    // Hiding one more column drops them too; the same set (any order) keeps them.
    assert.deepEqual(tableWithHidden(resized, ['cpu', 'disk']).widths, {});
    assert.deepEqual(tableWithHidden({ ...resized, hidden: ['disk', 'cpu'] }, ['cpu', 'disk']).widths, resized.widths);
    // No choice yet (null) is the same as nothing hidden.
    assert.deepEqual(tableWithHidden({ widths: { name: 300 }, hidden: null }, []).widths, { name: 300 });
    // Before the fix the kept widths stayed: the column that came back got the rest of a full row.
    assert.equal(tableTemplate(['name', 'cpu', 'memory', 'updates', 'actions'], resized.widths), '364px minmax(0, 1fr) 172px 96px minmax(0, 1fr)');
});

test('gauge shows a load average with two decimals and no unit', () => {
    const g = gauge(0.57, 2, 'load');
    assert.equal(g.text, '0.57');
    assert.equal(g.unit, '');
    assert.equal(g.tone, '');
    assert.equal(gauge(1.9, 2, 'load').tone, 'bad');
});

import { caretPosition, clampFileLines, fileSize, indentEdit, newlineEdit, uiFiles } from './data.js';

const applied = (text, edit) => text.slice(0, edit.from) + edit.text + text.slice(edit.to);

test('file lines: 5 to 200, whole numbers, the fallback for text that is no number', () => {
    assert.equal(clampFileLines('3'), 5);
    assert.equal(clampFileLines('999'), 200);
    assert.equal(clampFileLines('12.4'), 12);
    assert.equal(clampFileLines('', 20), 20);
    assert.equal(clampFileLines('abc', 20), 20);
});

test('file lines: a number in the range counts while typing, the rest when the field is left', () => {
    const files = uiFiles({ lines: 20 });
    const kept = [];
    globalThis.window = { localStorage: { setItem: (key, value) => kept.push(value) }, dispatchEvent() {} };
    globalThis.CustomEvent ??= class {};
    files.typeLines('1');
    assert.equal(files.lineCap, 20);
    files.typeLines('15');
    assert.equal(files.lineCap, 15);
    assert.equal(files.commitLines('1000'), 200);
    assert.equal(files.commitLines(''), 200);
    assert.deepEqual(kept, ['15', '200']);
    delete globalThis.window;
});

test('editor: caret position and the size in the header', () => {
    assert.deepEqual(caretPosition('ab\ncd', 4), { line: 1, column: 1 });
    assert.deepEqual(caretPosition('ab', 0), { line: 0, column: 0 });
    assert.equal(fileSize(0), '0 B');
    assert.equal(fileSize(1536), '1.5 KB');
});

test('editor: Tab adds two spaces, on a selection one level per line, and Shift+Tab takes it back', () => {
    const caret = indentEdit('ab', 1, 1);
    assert.equal(applied('ab', caret), 'a  b');
    assert.equal(caret.start, 3);

    const text = 'a:\n  b: 1\n\nc: 2';
    const more = indentEdit(text, 0, text.length);
    const indented = applied(text, more);
    assert.equal(indented, '  a:\n    b: 1\n\n  c: 2');
    assert.deepEqual([more.start, more.end], [2, indented.length]);

    const less = indentEdit(indented, 0, indented.length, true);
    assert.equal(applied(indented, less), text);

    // A selection that ends at the start of a line leaves that line alone.
    assert.equal(applied('a\nb', indentEdit('a\nb', 0, 2)), '  a\nb');
    // Shift+Tab without a selection works on the line of the caret, and never goes before it.
    const line = indentEdit('x\n b', 3, 3, true);
    assert.equal(applied('x\n b', line), 'x\nb');
    assert.equal(line.start, 2);
});

test('editor: Enter keeps the indent of the line', () => {
    const edit = newlineEdit('a:\n    b', 8, 8);
    assert.equal(applied('a:\n    b', edit), 'a:\n    b\n    ');
    assert.equal(edit.start, 13);
});

test('file lines: the code area gets the line limit and the room of a sideways scrollbar', () => {
    const files = uiFiles({ lines: 20 });
    files.scrollbar = 15;
    assert.deepEqual(files.linesStyle, { '--ui-files-lines': 20, '--ui-files-bar': '15px' });
});
