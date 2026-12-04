import test from 'node:test';
import assert from 'node:assert/strict';
import {
    JSON_COLOR_LIMIT,
    absoluteLogTime,
    detectLogLevel,
    LOG_TOKEN_LINE_LIMIT,
    logJsonSource,
    logSyntaxSegments,
    logLineTime,
    logRowView,
    normalizeLogLevel,
    parseLogEntry,
    readLogFormat,
    renderLogRow,
    tokenizeJson,
    tokenizeLogText,
} from './log-format.js';

const fieldMap = (entry) => Object.fromEntries(entry.fields);
const line = (text, extra = {}) => Object.freeze({ id: 1, ts: '', time: '', source: '', sourceColor: '', level: detectLogLevel(text), text, ...extra });
const tokensText = (tokens) => tokens.map((token) => token.text).join('');

test('only known formats are remembered', () => {
    assert.equal(readLogFormat('json'), 'json');
    assert.equal(readLogFormat('plain'), 'plain');
    assert.equal(readLogFormat('xml'), 'coolify');
    assert.equal(readLogFormat(null), 'coolify');
});

test('reads Traefik text logs', () => {
    const entry = parseLogEntry('2026-11-18T10:00:00Z ERR github.com/traefik/traefik/v3/pkg/server/router.go:12 > Error while peeking error="read tcp: reset" entryPointName=https');

    assert.equal(entry.level, 'error');
    assert.equal(entry.time, '2026-11-18T10:00:00.000Z');
    assert.equal(entry.message, 'Error while peeking');
    assert.deepEqual(fieldMap(entry), {
        caller: 'github.com/traefik/traefik/v3/pkg/server/router.go:12',
        error: 'read tcp: reset',
        entryPointName: 'https',
    });
    assert.equal(parseLogEntry('2026-11-18T10:00:00+01:00 WRN Slow provider').level, 'warning');
    assert.equal(parseLogEntry('2026-11-18T10:00:00+01:00 WRN Slow provider').time, '2026-11-18T09:00:00.000Z');
    assert.equal(parseLogEntry('2026-11-18T10:00:00Z INF Configuration loaded').message, 'Configuration loaded');
});

test('reads Traefik JSON logs and access logs', () => {
    const entry = parseLogEntry('{"level":"error","error":"no route","time":"2026-11-18T10:00:00Z","message":"Cannot route"}');
    assert.deepEqual([entry.level, entry.message, entry.time], ['error', 'Cannot route', '2026-11-18T10:00:00.000Z']);
    assert.deepEqual(entry.fields, [['error', 'no route']]);

    const access = parseLogEntry(JSON.stringify({
        ClientHost: '10.0.0.1', DownstreamStatus: 502, Duration: 12500000, RequestHost: 'app.test',
        RequestMethod: 'GET', RequestPath: '/api', RouterName: 'web@docker', level: 'info', msg: '', time: '2026-11-18T10:00:00Z',
    }));
    assert.equal(access.level, 'error');
    assert.equal(access.message, 'GET app.test/api 502');
    assert.equal(fieldMap(access).RouterName, 'web@docker');
    assert.equal(parseLogEntry('{"DownstreamStatus":404,"RequestMethod":"GET","RequestPath":"/x"}').level, 'warning');
    assert.equal(parseLogEntry('{"DownstreamStatus":200,"RequestMethod":"GET","RequestPath":"/x"}').level, 'info');
});

test('reads common JSON logs', () => {
    const caddy = parseLogEntry('{"level":"info","ts":1763460000.5,"logger":"http.log.access","msg":"handled request","request":{"method":"GET","host":"a.test","uri":"/"},"status":500}');
    assert.equal(caddy.level, 'error');
    assert.equal(caddy.message, 'GET a.test/ 500');
    assert.equal(caddy.time, '2025-11-18T10:00:00.500Z');

    assert.equal(parseLogEntry('{"level":50,"time":1763460000000,"msg":"failed"}').level, 'error');
    assert.equal(parseLogEntry('{"level":30,"msg":"ok"}').level, 'info');
    const mongo = parseLogEntry('{"t":{"$date":"2026-11-18T10:00:00.000+00:00"},"s":"W","c":"NETWORK","msg":"Slow","attr":{"ms":120}}');
    assert.deepEqual([mongo.level, mongo.message, mongo.time], ['warning', 'Slow', '2026-11-18T10:00:00.000Z']);
    assert.deepEqual(fieldMap(mongo), { c: 'NETWORK', 'attr.ms': '120' });
    assert.equal(parseLogEntry('{"error":"boom"}').level, 'error');
});

test('reads common text logs', () => {
    const logfmt = parseLogEntry('time="2026-11-18T10:00:00Z" level=warning msg="disk almost full" path=/data used=91');
    assert.deepEqual([logfmt.level, logfmt.message, logfmt.time], ['warning', 'disk almost full', '2026-11-18T10:00:00.000Z']);
    assert.deepEqual(fieldMap(logfmt), { path: '/data', used: '91' });

    const postgres = parseLogEntry('2026-11-18 10:00:00.123 UTC [1] LOG:  database system is ready');
    assert.deepEqual([postgres.level, postgres.message, postgres.time], ['info', 'database system is ready', '2026-11-18T10:00:00.123Z']);
    assert.equal(parseLogEntry('2026-11-18 10:00:00.123 UTC [7] FATAL:  role missing').level, 'error');

    const mysql = parseLogEntry('2026-11-18T10:00:00.000000Z 0 [Warning] [MY-1] Weak setting');
    assert.deepEqual([mysql.level, mysql.message], ['warning', '[MY-1] Weak setting']);
    assert.equal(parseLogEntry('2026.11.18 10:00:00.1 [ 1 ] {} <Error> Server: failed').level, 'error');
    assert.equal(parseLogEntry('2026/10/30 16:35:49 [notice] 1#1: start worker').level, 'info');

    const redis = parseLogEntry('1:M 18 Nov 2026 10:00:00.123 # Low memory');
    assert.deepEqual([redis.level, redis.message, redis.rawTime], ['warning', 'Low memory', '18 Nov 2026 10:00:00.123']);
});

test('a plain word is not taken for a level or a field', () => {
    assert.equal(parseLogEntry('system failed to boot').level, 'error');
    assert.equal(parseLogEntry('error connecting to db').message, 'error connecting to db');
    assert.equal(parseLogEntry('note this down').level, 'info');
    const sentence = parseLogEntry('set a=1 before you start');
    assert.equal(sentence.message, 'set a=1 before you start');
    assert.deepEqual(sentence.fields, []);
});

test('never fails on malformed lines', () => {
    for (const text of ['{', '{"level":', '[1,2', '{}', '[]', 'null', '', '   ', '=', 'a="unterminated', '\u0000\ud800', `{"a":${'['.repeat(5000)}`, '{"__proto__":{"x":1},"level":{}}']) {
        const entry = parseLogEntry(text);
        assert.equal(typeof entry.message, 'string');
        assert.ok(['error', 'warning', 'info', 'debug'].includes(entry.level));
        for (const format of ['coolify', 'plain', 'json']) {
            assert.ok(logRowView(line(text), { format, showTime: true, showSource: false, formatTime: (value) => value, expanded: true }));
        }
    }
    assert.equal({}.x, undefined);
});

test('normalizes level values and times', () => {
    assert.equal(normalizeLogLevel('WARN'), 'warning');
    assert.equal(normalizeLogLevel(60), 'error');
    assert.equal(normalizeLogLevel(20), 'debug');
    assert.equal(normalizeLogLevel(3), 'error');
    assert.equal(normalizeLogLevel('nonsense'), null);
    assert.equal(absoluteLogTime('2026-11-18 10:00:00'), '');
    assert.equal(absoluteLogTime('not a time'), '');
    assert.equal(absoluteLogTime(1763460000123), '2025-11-18T10:00:00.123Z');
    assert.equal(absoluteLogTime(1e300), '');
});

test('prefers the exact time of the line over the Docker time', () => {
    const format = (value) => `at ${value}`;
    const exact = line('2026-11-18T10:00:00Z INF ready', { ts: '2026-11-18T10:00:05Z' });
    assert.equal(logLineTime(exact, parseLogEntry(exact.text), format), 'at 2026-11-18T10:00:00.000Z');
    const local = line('2026-11-18 10:00:00 ready', { ts: '2026-11-18T09:00:05Z' });
    assert.equal(logLineTime(local, parseLogEntry(local.text), format), 'at 2026-11-18T09:00:05Z');
    const fixed = line('ready', { time: '12:00:01' });
    assert.equal(logLineTime(fixed, parseLogEntry(fixed.text), format), '12:00:01');
});

test('JSON view keeps JSON lines and wraps other lines', () => {
    const json = line('{"level":"info","id":12345678901234567890}');
    assert.equal(logJsonSource(json, parseLogEntry(json.text)), json.text);

    const text = line('ERR failed key=value', { ts: '2026-11-18T10:00:00Z', source: 'web' });
    assert.deepEqual(JSON.parse(logJsonSource(text, parseLogEntry(text.text))), {
        time: '2026-11-18T10:00:00Z', level: 'error', message: 'failed', container: 'web', fields: { key: 'value' },
    });
    assert.equal('time' in JSON.parse(logJsonSource(text, parseLogEntry(text.text), { showTime: false })), false);
});

test('pretty prints JSON as typed tokens and keeps the numbers as written', () => {
    const tokens = tokenizeJson('{"a":12345678901234567890,"b":[true,null,"x\\"y"],"c":{},"d":[]}');
    assert.equal(tokensText(tokens), '{\n  "a": 12345678901234567890,\n  "b": [\n    true,\n    null,\n    "x\\"y"\n  ],\n  "c": {},\n  "d": []\n}');
    assert.deepEqual(tokens.filter((token) => token.kind === 'key').map((token) => token.text), ['"a"', '"b"', '"c"', '"d"']);
    assert.deepEqual(tokens.filter((token) => token.kind === 'number').map((token) => token.text), ['12345678901234567890']);
    assert.deepEqual(tokens.filter((token) => token.kind === 'boolean').map((token) => token.text), ['true']);
    assert.deepEqual(tokens.filter((token) => token.kind === 'null').map((token) => token.text), ['null']);
    assert.deepEqual(tokens.filter((token) => token.kind === 'string').map((token) => token.text), ['"x\\"y"']);

    const huge = `{"a":"${'x'.repeat(JSON_COLOR_LIMIT)}"}`;
    assert.deepEqual(tokenizeJson(huge), [{ kind: 'plain', text: huge }]);
    assert.ok(tokensText(tokenizeJson(`${'['.repeat(5000)}${']'.repeat(5000)}`)).length < 500000);
});

class FakeNode {
    constructor(tag, attributes = {}, children = []) {
        this.tag = tag; this.attributes = attributes; this.children = children; this.style = {}; this.className = ''; this.hidden = false;
        this.classes = new Set();
        this.classList = { add: (...names) => names.forEach((name) => this.classes.add(name)), remove: (...names) => names.forEach((name) => this.classes.delete(name)) };
    }
    appendChild(child) { this.children.push(child); return child; }
    replaceChildren() { this.children = []; }
    setAttribute(name, value) { this.attributes[name] = value; }
    set textContent(value) { this.children = [{ text: value }]; }
    cloneNode() {
        const copy = new FakeNode(this.tag, { ...this.attributes }, this.children.map((child) => child.cloneNode()));
        copy.classes = new Set(this.classes);
        return copy;
    }
    querySelector(selector) {
        const name = selector.slice(1, -1);
        return collect(this).find((node) => name in node.attributes) ?? null;
    }
}
const fakePart = (name, classes = []) => {
    const node = new FakeNode('span', { [`data-log-${name}`]: '' });
    node.classList.add(...classes);
    return node;
};
const fakeTemplates = () => ({
    row: { content: { firstElementChild: new FakeNode('div', {}, [
        fakePart('chevron', ['-rotate-90', 'opacity-30']), fakePart('time'), fakePart('badge'), fakePart('badge-text'), fakePart('source'), fakePart('message'),
    ]) } },
    details: { content: { firstElementChild: new FakeNode('div', {}, [fakePart('fields'), fakePart('raw')]) } },
});
const fakeDocument = { createElement: (tag) => new FakeNode(tag), createTextNode: (text) => ({ text }) };
const collect = (node, found = []) => {
    if (node.tag) found.push(node);
    (node.children ?? []).forEach((child) => collect(child, found));
    return found;
};
const textOf = (node) => (node.text ?? '') + (node.children ?? []).map(textOf).join('');

test('renders untrusted text as text nodes and marks matches', () => {
    const payload = '<img src=x onerror=alert(1)> level=error';
    const target = new FakeNode('div');
    const view = logRowView(line(payload), { format: 'plain', showTime: true, showSource: false, formatTime: String });
    renderLogRow(target, view, 'IMG', fakeDocument);

    assert.equal(textOf(target), payload);
    assert.equal(collect(target).filter((node) => node.tag === 'mark').length, 1);
    assert.ok(!collect(target).some((node) => node.tag === 'img'));
    assert.equal(collect(target).find((node) => node.tag === 'mark').className, 'log-highlight');
});

test('plain text shows the line exactly and no time', () => {
    const text = '  2026-11-18T10:00:00Z  ERR raw   line ';
    const target = new FakeNode('div');
    renderLogRow(target, logRowView(line(text, { ts: '2026-11-18T10:00:05Z' }), { format: 'plain', showTime: true, showSource: false, formatTime: String }), '', fakeDocument);
    assert.equal(textOf(target), text);
});

test('Coolify rows show one message and open to all fields and the raw line', () => {
    const record = line('{"level":"warn","msg":"Slow <b>","status":200,"extra":"only in details"}');
    const options = { format: 'coolify', showTime: false, showSource: false, formatTime: String };
    const closed = logRowView(record, { ...options, expanded: false });
    assert.deepEqual([closed.levelLabel, closed.tone, closed.message], ['Warning', 'warning', 'Slow <b>']);
    assert.deepEqual([closed.details, closed.raw], [[], '']);

    const open = logRowView(record, { ...options, expanded: true });
    assert.deepEqual(open.details, [['Message', 'Slow <b>'], ['status', '200'], ['extra', 'only in details']]);
    assert.equal(open.raw, record.text);

    const target = new FakeNode('div');
    const row = renderLogRow(target, open, 'slow', fakeDocument, fakeTemplates());
    assert.equal(target.children.length, 2);
    assert.equal(row.attributes['aria-expanded'], 'true');
    assert.equal(row.attributes['data-log-level'], 'warning');
    assert.deepEqual([...row.querySelector('[data-log-chevron]').classes], ['opacity-70']);
    assert.equal(row.querySelector('[data-log-badge]').attributes['data-tone'], 'warning');
    assert.equal(textOf(row.querySelector('[data-log-message]')), 'Slow <b>');
    assert.equal(textOf(target.children[1].querySelector('[data-log-raw]')), record.text);

    const shut = new FakeNode('div');
    const closedRow = renderLogRow(shut, closed, '', fakeDocument, fakeTemplates());
    assert.equal(shut.children.length, 1);
    assert.deepEqual([...closedRow.querySelector('[data-log-chevron]').classes], ['-rotate-90', 'opacity-30']);
    assert.equal(closedRow.querySelector('[data-log-source]').hidden, false);
});

const kinds = (text) => tokenizeLogText(text).filter((token) => token.kind).map((token) => [token.kind, token.text]);

test('log tokens always join back to the exact text', () => {
    for (const text of [
        '  2026-11-18T10:00:00Z  ERR raw   line ',
        '10.0.0.1:443 - "GET /a?b=c HTTP/1.1" 502 12ms\t"unterminated',
        'café İstanbul <b>x</b> a=b=c ===',
        '',
    ]) {
        assert.equal(tokenizeLogText(text).map((token) => token.text).join(''), text);
        assert.equal(logSyntaxSegments(text, 'a').map((segment) => segment.text).join(''), text);
    }
});

test('finds the parts of a Traefik line', () => {
    assert.deepEqual(kinds('2026-11-18T10:00:00Z ERR pkg/server/router.go:12 > failed error="read tcp" entryPointName=https took=12ms'), [
        ['time', '2026-11-18T10:00:00Z'],
        ['level', 'ERR'],
        ['path', 'pkg/server/router.go:12'],
        ['key', 'error'], ['punct', '='], ['string', '"read tcp"'],
        ['key', 'entryPointName'], ['punct', '='], ['value', 'https'],
        ['key', 'took'], ['punct', '='], ['duration', '12ms'],
    ]);
});

test('finds addresses, URLs, requests and status codes', () => {
    assert.deepEqual(kinds('GET app.test/api/v1 502 from 10.0.0.1:8080 via https://a.test/x?y=1 on localhost:3000'), [
        ['method', 'GET'], ['path', 'app.test/api/v1'], ['status', '502'], ['ip', '10.0.0.1:8080'],
        ['url', 'https://a.test/x?y=1'], ['port', ':3000'],
    ]);
    assert.equal(tokenizeLogText('GET /x 200').find((token) => token.kind === 'status').level, 'ok');
    assert.equal(tokenizeLogText('GET /x 404').find((token) => token.kind === 'status').level, 'warning');
    assert.equal(tokenizeLogText('status=503').find((token) => token.kind === 'status').level, 'error');
    assert.deepEqual(kinds('took 300 tries'), [['number', '300']]);
    assert.deepEqual(kinds('"GET / HTTP/1.1" 200').map(([kind]) => kind), ['string', 'status']);
});

test('finds level words only where they are levels', () => {
    assert.equal(tokenizeLogText('level=warn').find((token) => token.kind === 'level').level, 'warning');
    assert.equal(tokenizeLogText('[debug] x').find((token) => token.kind === 'level').level, 'debug');
    assert.equal(tokenizeLogText('error: x').find((token) => token.kind === 'level').level, 'error');
    assert.equal(tokenizeLogText('<Information> x').find((token) => token.kind === 'level').level, 'info');
    assert.deepEqual(kinds('an error happened, for your information'), []);
    assert.deepEqual(kinds("don't and won't"), []);
});

test('search marks can cross colour tokens', () => {
    const segments = logSyntaxSegments('took=12ms', 'k=1');
    assert.deepEqual(segments.map(({ kind, text, match }) => [kind, text, match]), [
        ['key', 'too', false], ['key', 'k', true], ['punct', '=', true], ['duration', '1', true], ['duration', '2ms', false],
    ]);
});

test('long and hostile lines stay fast and plain', () => {
    const long = 'x'.repeat(LOG_TOKEN_LINE_LIMIT + 1);
    assert.deepEqual(tokenizeLogText(long), [{ kind: null, text: long }]);
    const started = performance.now();
    for (const piece of ['a/', 'a.', '"', "'", '1.', 'a=', ':1', '[:', '1h']) {
        tokenizeLogText(piece.repeat(Math.floor(LOG_TOKEN_LINE_LIMIT / piece.length)));
    }
    assert.ok(performance.now() - started < 1000);
});

test('colours are spans and text nodes, and a search mark sits inside them', () => {
    const target = new FakeNode('div');
    renderLogRow(target, logRowView(line('<img src=x> ERR'), { format: 'plain', showTime: false, showSource: false, formatTime: String }), 'err', fakeDocument);
    assert.equal(textOf(target), '<img src=x> ERR');
    assert.ok(!collect(target).some((node) => node.tag === 'img'));
    const level = collect(target).find((node) => node.attributes['data-token-level'] === 'error');
    assert.equal(level.children[0].tag, 'mark');
});

test('info is blue and debug is the accent colour', () => {
    const options = { format: 'coolify', showTime: false, showSource: false, formatTime: String };
    assert.equal(logRowView(line('INFO ready'), options).tone, 'blue');
    assert.equal(logRowView(line('DEBUG detail'), options).tone, 'accent');
});
