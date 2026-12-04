import test from 'node:test';
import assert from 'node:assert/strict';
import {
    createLogViewer,
    createTimestampFormatter,
    dropLinesBefore,
    filterLogLines,
    isFindShortcut,
    lastTimestamp,
    logPageOfIndex,
    logPageWindow,
    logRangeMs,
    matchingLineIndexes,
    newLinesSince,
    parseLogLines,
    readLogFilters,
    sortLogLines,
    staticLogLines,
} from './runtime-logs.js';
import { getLogLevel, highlightSegments } from './log-format.js';

const idGenerator = () => {
    let id = 0;
    return () => ++id;
};

test('parses docker timestamped lines and skips blank lines', () => {
    const lines = parseLogLines(
        '2026-09-28T10:00:00.123456789Z Server started\n\n2026-09-28T10:00:01Z ERROR failed to connect\nplain line',
        idGenerator(),
    );

    assert.deepEqual(lines.map(({ id, ts, text, level }) => ({ id, ts, text, level })), [
        { id: 1, ts: '2026-09-28T10:00:00.123456789Z', text: 'Server started', level: 'info' },
        { id: 2, ts: '2026-09-28T10:00:01Z', text: 'ERROR failed to connect', level: 'error' },
        { id: 3, ts: '', text: 'plain line', level: 'info' },
    ]);
    assert.ok(Object.isFrozen(lines[0]));
});

test('detects log levels by keyword', () => {
    assert.equal(getLogLevel('fatal: boom'), 'error');
    assert.equal(getLogLevel('warning: disk'), 'warning');
    assert.equal(getLogLevel('trace id=1'), 'debug');
    assert.equal(getLogLevel('ready'), 'info');
    assert.equal(getLogLevel('time=2026-10-30t16:35:49z level=debug msg="read failed" err=eof'), 'debug');
    assert.equal(getLogLevel('{"level":"info","msg":"conn closed","err":"eof"}'), 'info');
    assert.equal(getLogLevel('level=error msg="db down"'), 'error');
    assert.equal(getLogLevel('{"level":50,"msg":"failed"}'), 'error');
    assert.equal(getLogLevel('2026-10-29t03:17:00.849341z  info logs: pruned 840 requests, 0 error events'), 'info');
    assert.equal(getLogLevel('2026/10/30 16:35:49 [debug] read failed'), 'debug');
    assert.equal(getLogLevel('warn: retry failed'), 'warning');
    assert.equal(getLogLevel('connection failed'), 'error');
});

test('filters by level and case-insensitive query', () => {
    const lines = parseLogLines('ERROR Database down\nINFO Database up\nwarn cache miss', idGenerator());

    assert.deepEqual(filterLogLines(lines, { error: true, warning: true, debug: true, info: true }, 'DATABASE').map((l) => l.text), [
        'ERROR Database down',
        'INFO Database up',
    ]);
    assert.deepEqual(filterLogLines(lines, { error: false, warning: true, debug: true, info: true }, '').map((l) => l.text), [
        'INFO Database up',
        'warn cache miss',
    ]);
});

test('drops lines that a --since request returns again', () => {
    const nextId = idGenerator();
    const existing = parseLogLines(
        '2026-09-28T10:00:00Z first\n2026-09-28T10:00:01Z same-second a\n2026-09-28T10:00:01Z same-second b',
        nextId,
    );
    const incoming = parseLogLines(
        '2026-09-28T10:00:01Z same-second a\n2026-09-28T10:00:01Z same-second b\n2026-09-28T10:00:01Z same-second c\n2026-09-28T10:00:02Z next',
        nextId,
    );

    assert.equal(lastTimestamp(existing), '2026-09-28T10:00:01Z');
    assert.deepEqual(newLinesSince(existing, incoming).map((l) => l.text), ['same-second c', 'next']);
});

test('keeps repeated identical lines that are new at the boundary', () => {
    const nextId = idGenerator();
    const existing = parseLogLines('2026-09-28T10:00:01Z ping', nextId);
    const incoming = parseLogLines('2026-09-28T10:00:01Z ping\n2026-09-28T10:00:01Z ping', nextId);

    assert.deepEqual(newLinesSince(existing, incoming).map((l) => l.text), ['ping']);
});

test('splits text into highlight segments without markup', () => {
    assert.deepEqual(highlightSegments('<b>Error</b> error', 'error'), [
        { text: '<b>', match: false },
        { text: 'Error', match: true },
        { text: '</b> ', match: false },
        { text: 'error', match: true },
    ]);
    assert.deepEqual(highlightSegments('plain', '  '), [{ text: 'plain', match: false }]);
});

test('formats timestamps in the server timezone and falls back to UTC', () => {
    assert.equal(createTimestampFormatter('Europe/Budapest')('2025-12-04T11:48:39.136764033Z'), '2025-Dec-04 12:48:39');
    assert.equal(createTimestampFormatter('Not/AZone')('2025-12-04T11:48:39Z'), '2025-Dec-04 11:48:39');
});

test('reads a source tag and searches it without changing the level', () => {
    const lines = parseLogLines(
        'Frankfurt\t2026-09-28T10:00:01Z hello from frankfurt\nHelsinki\t2026-09-28T10:00:02Z ERROR failed there\nplain line',
        idGenerator(),
    );

    assert.deepEqual(lines.map(({ source, ts, text, level }) => ({ source, ts, text, level })), [
        { source: 'Frankfurt', ts: '2026-09-28T10:00:01Z', text: 'hello from frankfurt', level: 'info' },
        { source: 'Helsinki', ts: '2026-09-28T10:00:02Z', text: 'ERROR failed there', level: 'error' },
        { source: '', ts: '', text: 'plain line', level: 'info' },
    ]);
    assert.deepEqual(
        filterLogLines(lines, { error: true, warning: true, debug: true, info: true }, 'helsinki').map((line) => line.source),
        ['Helsinki'],
    );
});

test('drops repeated lines per source and keeps timestamp order', () => {
    const nextId = idGenerator();
    const existing = parseLogLines(
        'Frankfurt\t2026-09-28T10:00:01Z same\nHelsinki\t2026-09-28T10:00:01Z same',
        nextId,
    );
    const incoming = parseLogLines(
        'Frankfurt\t2026-09-28T10:00:01Z same\nHelsinki\t2026-09-28T10:00:02Z next\nFrankfurt\t2026-09-28T10:00:03Z later',
        nextId,
    );

    assert.deepEqual(newLinesSince(existing, incoming).map((line) => [line.source, line.text]), [
        ['Helsinki', 'next'],
        ['Frankfurt', 'later'],
    ]);
});

test('detects Ctrl+F and Cmd+F only', () => {
    assert.equal(isFindShortcut({ ctrlKey: true, key: 'f' }), true);
    assert.equal(isFindShortcut({ metaKey: true, key: 'F' }), true);
    assert.equal(isFindShortcut({ key: 'f' }), false);
    assert.equal(isFindShortcut({ ctrlKey: true, shiftKey: true, key: 'F' }), false);
    assert.equal(isFindShortcut({ ctrlKey: true, altKey: true, key: 'f' }), false);
    assert.equal(isFindShortcut({ ctrlKey: true, key: 'g' }), false);
});

test('search can keep every line and still find the matches', () => {
    const lines = parseLogLines('ERROR Database down\nINFO cache ready\nINFO Database up', idGenerator());
    const filters = readLogFilters('{"info":true}');

    const all = filterLogLines(lines, filters, 'database', { onlyMatches: false });
    assert.equal(all.length, 3);
    assert.deepEqual(matchingLineIndexes(all, 'database'), [0, 2]);
    assert.deepEqual(matchingLineIndexes(all, 'database', 1), [2]);
    assert.deepEqual(matchingLineIndexes(all, '  '), []);
});

test('filters by container', () => {
    const lines = parseLogLines('web\t2026-09-28T10:00:01Z one\ndb\t2026-09-28T10:00:01Z two', idGenerator());
    assert.deepEqual(
        filterLogLines(lines, readLogFilters(null), '', { source: 'db' }).map((line) => line.text),
        ['two'],
    );
});

test('reads fixed lines from the page', () => {
    const [first, second, third] = staticLogLines([
        { time: '12:00:01', level: 'warn', text: 'Disk almost full' },
        'level=error msg="plain string"',
        { text: 'done', level: 'unknown' },
    ]);

    assert.deepEqual([first.id, first.time, first.level], [1, '12:00:01', 'warning']);
    assert.equal(second.level, 'error');
    assert.equal(third.level, 'info');
    assert.deepEqual(staticLogLines('not a list'), []);
});

function viewerHarness(config, wire) {
    const stored = new Map();
    globalThis.localStorage = {
        getItem: (key) => stored.get(key) ?? null,
        setItem: (key, value) => stored.set(key, String(value)),
    };
    const watchers = {};
    const viewer = createLogViewer(config);
    Object.assign(viewer, {
        $el: { dataset: {}, contains: () => false },
        $refs: {},
        $wire: wire,
        $nextTick: () => {},
        $watch: (name, callback) => { watchers[name] = callback; },
    });
    return { viewer, stored, watchers };
}

const liveWire = (getLogs) => ({ showTimeStamps: true, numberOfLines: 100, logRange: '15m', getLogs });
const texts = (viewer) => viewer.pageRows.map((row) => row.line.text);
const numberedLines = (count) => Array.from({ length: count }, (_, index) => `line ${index + 1}`);
const staticViewer = (items) => {
    globalThis.MutationObserver = class { observe() {} disconnect() {} };
    const harness = viewerHarness({ live: false }, {});
    harness.viewer.$el.dataset.logLines = JSON.stringify(items);
    harness.viewer.init();
    return harness;
};

test('sorts for the screen and leaves the log order alone', () => {
    const lines = parseLogLines('INFO b first\nERROR c second\nDEBUG a third\nERROR a fourth', idGenerator());
    const order = lines.map((line) => line.id);

    assert.deepEqual(sortLogLines(lines).map((line) => line.id), [4, 3, 2, 1]);
    assert.deepEqual(sortLogLines(lines, 'when-asc').map((line) => line.id), [1, 2, 3, 4]);
    assert.deepEqual(sortLogLines(lines, 'level-asc').map((line) => line.id), [4, 2, 1, 3]);
    assert.deepEqual(sortLogLines(lines, 'level-desc').map((line) => line.id), [3, 1, 4, 2]);
    assert.deepEqual(sortLogLines(lines, 'message-asc').map((line) => line.id), [4, 3, 1, 2]);
    assert.deepEqual(lines.map((line) => line.id), order);
});

test('pages stay in range and held lines keep a later page in place', () => {
    assert.deepEqual(logPageWindow({ total: 60, page: 2, perPage: 25 }), { page: 2, totalPages: 3, start: 25, end: 50 });
    assert.deepEqual(logPageWindow({ total: 10, page: 4, perPage: 25 }), { page: 1, totalPages: 1, start: 0, end: 10 });
    assert.deepEqual(logPageWindow({ total: 0, page: 1, perPage: 25 }), { page: 1, totalPages: 1, start: 0, end: 0 });
    assert.deepEqual(logPageWindow({ total: 63, page: 2, perPage: 25, held: 3 }), { page: 2, totalPages: 3, start: 28, end: 53 });
    assert.deepEqual(logPageOfIndex(60, 25), { page: 3, held: 0 });
    assert.deepEqual(logPageOfIndex(28, 25, 3), { page: 2, held: 3 });
    assert.deepEqual(logPageOfIndex(2, 25, 3), { page: 1, held: 0 });
});

test('reads time ranges and drops lines older than the range', () => {
    assert.deepEqual(['15m', '1h', '7d', 'other'].map(logRangeMs), [900000, 3600000, 604800000, null]);
    const lines = parseLogLines('2026-09-28T10:00:00.123456789Z old\n2026-09-28T10:10:00Z new', idGenerator());
    assert.deepEqual(dropLinesBefore(lines, Date.parse('2026-09-28T10:05:00Z')).map((line) => line.text), ['new']);
    assert.equal(dropLinesBefore(lines, 0), lines);
});

test('Paused keeps the lines without a server call, and Live resumes', async (t) => {
    t.mock.timers.enable({ apis: ['setInterval'] });
    globalThis.document ??= { hidden: false };
    let calls = 0;
    const wire = liveWire(async (since) => {
        calls++;
        return since ? '2026-09-28T10:00:02Z second' : '2026-09-28T10:00:01Z first';
    });
    const { viewer } = viewerHarness({ live: true, expanded: true }, wire);
    viewer.init();
    await viewer.refresh(true);
    assert.deepEqual([viewer.streaming, viewer.range, viewer.lineCount], [true, '15m', 1]);
    calls = 0;

    viewer.toggleLive();
    await viewer.streamTick();
    assert.deepEqual([viewer.streaming, viewer.lineCount, calls], [false, 1, 0]);

    await viewer.toggleLive();
    assert.deepEqual([viewer.streaming, viewer.lineCount, calls], [true, 2, 1]);
    assert.deepEqual(texts(viewer), ['second', 'first']);
    viewer.destroy();
});

test('a new time range keeps Live or Paused and drops an older answer', async (t) => {
    t.mock.timers.enable({ apis: ['setInterval'] });
    const answers = [];
    const wire = liveWire(() => new Promise((resolve) => answers.push(resolve)));
    const { viewer } = viewerHarness({ live: true, expanded: true }, wire);
    viewer.init();

    viewer.range = '1h';
    const loaded = viewer.applyRange();
    assert.deepEqual([wire.logRange, viewer.streaming, viewer.refreshing], ['1h', true, true]);
    answers[1]('2026-09-28T10:00:01Z from the last hour');
    await loaded;
    answers[0]('2026-09-28T10:00:01Z old\n2026-09-28T10:00:02Z answer');
    await new Promise((resolve) => setImmediate(resolve));
    assert.deepEqual([viewer.lineCount, viewer.loading, viewer.refreshing], [1, false, false]);
    viewer.destroy();
});

test('new lines come first on page one and leave a later page in place', () => {
    const { viewer } = staticViewer(numberedLines(60));
    assert.equal(texts(viewer)[0], 'line 60');
    assert.equal(viewer.pageRows.length, 25);
    assert.equal(viewer.pageSummary, '1–25 of 60');

    viewer.page = 2;
    viewer.syncRows();
    const before = texts(viewer);
    viewer.appendLine('line 61');
    viewer.appendLine('line 62');
    assert.deepEqual(texts(viewer), before);
    assert.equal(viewer.pageSummary, '28–52 of 62');

    viewer.page = 1;
    viewer.syncRows();
    assert.equal(texts(viewer)[0], 'line 62');
    viewer.destroy();
});

test('sort, filter and page size work over all lines', () => {
    const { viewer } = staticViewer([...numberedLines(30), 'ERROR broken']);
    viewer.logSort = 'level-asc';
    viewer.applyFilters(true);
    assert.equal(texts(viewer)[0], 'ERROR broken');

    viewer.perPage = 50;
    viewer.syncRows();
    assert.equal(viewer.pageRows.length, 31);
    viewer.toggleLogFilter('info');
    assert.deepEqual(texts(viewer), ['ERROR broken']);
    viewer.destroy();
});

test('next and previous match go to the page that holds the match', () => {
    const { viewer } = staticViewer([...numberedLines(60), 'needle old'].concat(numberedLines(0)));
    viewer.onlyMatches = false;
    viewer.searchQuery = 'needle';
    viewer.applyFilters(true);
    assert.equal(viewer.matchLabel, '1 found');
    viewer.logSort = 'when-asc';
    viewer.applyFilters(true);
    viewer.goToMatch(1);
    assert.deepEqual([viewer.matchLabel, viewer.page], ['1 of 1', 3]);
    assert.ok(texts(viewer).includes('needle old'));
    viewer.destroy();
});

test('copied text keeps the log order', () => {
    const { viewer } = staticViewer(['first', 'second']);
    assert.deepEqual(texts(viewer), ['second', 'first']);
    assert.equal(viewer.visibleText(), 'first\nsecond');
    viewer.destroy();
});

test('a click on a Coolify row opens it and a click in its details does not close it', () => {
    globalThis.window ??= {};
    const saved = globalThis.window.getSelection;
    globalThis.window.getSelection = () => '';
    const { viewer } = viewerHarness({ live: false }, {});
    const onRow = { target: { closest: () => ({}) } };
    const inDetails = { target: { closest: () => null } };

    viewer.toggleRow({ id: 7 }, onRow);
    assert.equal(viewer.expandedLogs[7], true);
    viewer.toggleRow({ id: 7 }, inDetails);
    assert.equal(viewer.expandedLogs[7], true);
    viewer.toggleRow({ id: 7 }, onRow);
    assert.equal(viewer.expandedLogs[7], false);
    globalThis.window.getSelection = saved;
});

test('remembers the format', () => {
    const { viewer, stored, watchers } = staticViewer(['one']);
    assert.equal(viewer.format, 'coolify');
    watchers.format('json');
    assert.equal(stored.get('coolify-log-format'), 'json');
    viewer.destroy();
});
