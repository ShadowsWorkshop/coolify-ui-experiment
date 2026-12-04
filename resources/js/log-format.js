// Reads log lines and prepares the three views of the log viewer (x-ui.logs).
// Log text is untrusted: everything here ends up in text nodes, never in HTML.

export const LOG_FORMATS = ['coolify', 'plain', 'json'];
export const LOG_LEVELS = ['error', 'warning', 'info', 'debug'];

const LEVEL_LABELS = { error: 'Error', warning: 'Warning', info: 'Info', debug: 'Debug' };
const LEVEL_TONES = { error: 'error', warning: 'warning', info: 'blue', debug: 'accent' };

const LEVEL_NAMES = {
    error: ['error', 'err', 'erro', 'eror', 'ftl', 'fatal', 'pnc', 'panic', 'critical', 'crit', 'alert', 'emerg', 'emergency', 'severe'],
    warning: ['warn', 'warning', 'wrn'],
    debug: ['debug', 'dbg', 'trace', 'trc', 'verbose'],
    info: ['info', 'inf', 'information', 'notice'],
};
// Only a level when written as `[Note]` or `LOG:`. As a plain word they are normal text.
const LABEL_ONLY_NAMES = { note: 'info', log: 'info', system: 'info', statement: 'info' };

const LEVEL_BY_NAME = new Map(Object.entries(LEVEL_NAMES).flatMap(([level, names]) => names.map((name) => [name, level])));

const LEVEL_FIELD = /\b(?:level|lvl|severity|loglevel)"?\s*[=:]\s*"?([a-z]+)\b/;
// A level word at the start of the line, after timestamps: `2026-10-30t16:35:49z info msg`, `[debug] msg`.
const LEADING_LEVEL = /^(?:\S*\d\S*\s+){0,3}[[(<]?([a-z]+)[\])>:]?(?:\s|$)/;
const BRACKETED_LEVEL = /(?:^|\s)[[(<]([a-z]+)[\])>](?=[\s:]|$)/g;
const LABELLED_LEVEL = /(?:^|\s)([a-z]+):(?=\s)/g;
const LEVEL_SEARCH_LENGTH = 160;

// `1:M 18 Nov 2026 10:00:00.123 * Ready`: Redis, Valkey, KeyDB and Dragonfly.
const REDIS_LINE = /^\d+:[A-Z] (\d{1,2} [A-Za-z]{3} \d{4} \d{2}:\d{2}:\d{2}(?:\.\d+)?) ([.\-*#]) (.*)$/s;
const REDIS_LEVELS = { '.': 'debug', '-': 'debug', '*': 'info', '#': 'warning' };

const TIME_PREFIX = new RegExp(
    '^\\[?('
    + '\\d{4}[-/.]\\d{2}[-/.]\\d{2}[T ]\\d{2}:\\d{2}:\\d{2}(?:[.,]\\d+)?(?:\\s?(?:Z|UTC|GMT|[+-]\\d{2}(?::?\\d{2})?))?'
    + '|[A-Z][a-z]{2} +\\d{1,2} \\d{2}:\\d{2}:\\d{2}'
    + '|\\d{2}:\\d{2}:\\d{2}(?:[.,]\\d+)?'
    + ')\\]?:?\\s+',
);
const ABSOLUTE_TIME = /^(\d{4})-(\d{2})-(\d{2})[T ](\d{2}:\d{2}:\d{2})(?:[.,](\d+))?\s?(Z|UTC|GMT|[+-]\d{2}(?::?\d{2})?)$/i;
const LEVEL_PREFIX = /^(?:\[\s*\d+\s*\]\s+|\d+\s+(?=\[))?(?:\{[^}]*\}\s+)?([[(<]?)([A-Za-z]+)([\])>]?)(:?)\s+/;
const CALLER_PREFIX = /^(\S+\.[a-z]+:\d+) > /;
const FIELD_PAIR = /(?:^|\s)([A-Za-z_@][\w.\-/@]*)=("(?:[^"\\]|\\.)*"|[^\s"]\S*|)(?=\s|$)/g;

const LEVEL_KEYS = ['level', 'Level', 'LEVEL', 'lvl', 'severity', 'Severity', 'loglevel', 'log_level', 'levelname'];
const TIME_KEYS = ['time', 'Time', 'timestamp', 'Timestamp', '@timestamp', 'ts', 't', 'datetime', 'date', 'StartUTC', 'StartLocal'];
const MESSAGE_KEYS = ['message', 'Message', 'msg', 'MSG', 'log', 'text', 'event'];
const FIELD_LIMIT = 200;
const FIELD_DEPTH = 3;
const JSON_INDENT_LIMIT = 20;
// A longer line stays one block of text, so one huge line cannot freeze the page.
export const JSON_COLOR_LIMIT = 64 * 1024;

const entryCache = new WeakMap();

export function readLogFormat(saved) {
    return LOG_FORMATS.includes(saved) ? saved : 'coolify';
}

export function logLevelLabel(level) {
    return LEVEL_LABELS[level] ?? LEVEL_LABELS.info;
}

/** A level from a log field: a name, a pino number (10 to 60) or a syslog number (0 to 7). */
export function normalizeLogLevel(value) {
    if (typeof value === 'number' || (typeof value === 'string' && /^\d+$/.test(value))) {
        const number = Number(value);
        if (number >= 10) return number >= 50 ? 'error' : number >= 40 ? 'warning' : number >= 30 ? 'info' : 'debug';
        return number <= 3 ? 'error' : number === 4 ? 'warning' : number === 7 ? 'debug' : 'info';
    }
    if (typeof value !== 'string') return null;
    const name = value.trim().toLowerCase();
    return LEVEL_BY_NAME.get(name) ?? LABEL_ONLY_NAMES[name] ?? null;
}

function firstLevelIn(content, pattern) {
    for (const match of content.matchAll(pattern)) {
        const level = LEVEL_BY_NAME.get(match[1]) ?? LABEL_ONLY_NAMES[match[1]];
        if (level) return level;
    }
    return null;
}

/**
 * The level of a lowercase text line. The declared level (`level=debug`, a leading `INFO`,
 * `[note]`, `log:`) comes before keywords, so `INFO ... 0 error events` is not an error.
 */
export function getLogLevel(content) {
    for (const pattern of [LEVEL_FIELD, LEADING_LEVEL]) {
        const level = LEVEL_BY_NAME.get(content.match(pattern)?.[1]);
        if (level) return level;
    }
    const head = content.slice(0, LEVEL_SEARCH_LENGTH);
    const labelled = firstLevelIn(head, BRACKETED_LEVEL) ?? firstLevelIn(head, LABELLED_LEVEL);
    if (labelled) return labelled;
    if (/\b(error|err|failed|failure|exception|fatal|panic|critical)\b/.test(content)) return 'error';
    if (/\b(warn|warning|wrn|caution)\b/.test(content)) return 'warning';
    if (/\b(debug|dbg|trace|verbose)\b/.test(content)) return 'debug';
    return 'info';
}

function parseJsonLine(text) {
    const trimmed = text.trim();
    const first = trimmed[0];
    if ((first !== '{' || !trimmed.endsWith('}')) && (first !== '[' || !trimmed.endsWith(']'))) return null;
    try {
        return { value: JSON.parse(trimmed), source: trimmed };
    } catch {
        return null;
    }
}

function isPlainObject(value) {
    return value !== null && typeof value === 'object' && !Array.isArray(value);
}

function firstKey(object, keys) {
    return keys.find((key) => Object.hasOwn(object, key) && object[key] !== '' && object[key] !== null);
}

function httpStatus(value) {
    const status = Number(value);
    return Number.isInteger(status) && status >= 100 && status <= 599 ? status : null;
}

/** The HTTP status of an access log line (Traefik, or Caddy's http.log.access logger). */
function accessStatus(object) {
    if (Object.hasOwn(object, 'DownstreamStatus')) return httpStatus(object.DownstreamStatus);
    return typeof object.logger === 'string' && object.logger.includes('access') ? httpStatus(object.status) : null;
}

function jsonLevel(object) {
    let level = normalizeLogLevel(object[firstKey(object, LEVEL_KEYS)]);
    // MongoDB writes the severity as `s`: F, E, W, I, D1 to D5.
    if (!level && typeof object.s === 'string' && /^[FEWID]\d?$/.test(object.s)) {
        level = { F: 'error', E: 'error', W: 'warning', I: 'info', D: 'debug' }[object.s[0]];
    }
    const status = accessStatus(object);
    if (status !== null && (!level || level === 'info')) {
        return status >= 500 ? 'error' : status >= 400 ? 'warning' : 'info';
    }
    if (level) return level;
    return object.error || object.err ? 'error' : 'info';
}

/** The level of one line. Costs one JSON.parse for JSON lines and a few regexes for others. */
export function detectLogLevel(text, lower = text.toLowerCase()) {
    const json = parseJsonLine(text);
    if (isPlainObject(json?.value)) return jsonLevel(json.value);
    const redis = text.match(REDIS_LINE);
    return redis ? REDIS_LEVELS[redis[2]] : getLogLevel(lower);
}

/** An ISO time when the value names one exact moment, else ''. A time without a zone is not exact. */
export function absoluteLogTime(value) {
    let date = null;
    if (isPlainObject(value)) return absoluteLogTime(value.$date);
    if (typeof value === 'number' && value > 1e8) {
        const milliseconds = value > 1e17 ? value / 1e6 : value > 1e14 ? value / 1e3 : value > 1e11 ? value : value * 1e3;
        date = new Date(milliseconds);
    } else if (typeof value === 'string') {
        const match = value.trim().match(ABSOLUTE_TIME);
        if (!match) return '';
        const zone = /^(z|utc|gmt)$/i.test(match[6]) ? 'Z' : match[6].length === 3 ? `${match[6]}:00` : match[6];
        const fraction = match[5] ? `.${match[5].slice(0, 3)}` : '';
        date = new Date(`${match[1]}-${match[2]}-${match[3]}T${match[4]}${fraction}${zone}`);
    }
    return date && !Number.isNaN(date.getTime()) ? date.toISOString() : '';
}

function fieldText(value) {
    if (typeof value === 'string') return value;
    try {
        return JSON.stringify(value) ?? String(value);
    } catch {
        return String(value);
    }
}

function flattenFields(object, skip, prefix = '', depth = 1, fields = []) {
    for (const [key, value] of Object.entries(object)) {
        if (fields.length >= FIELD_LIMIT) break;
        if (!prefix && skip.has(key)) continue;
        const name = prefix ? `${prefix}.${key}` : key;
        if (isPlainObject(value) && depth < FIELD_DEPTH && Object.keys(value).length > 0) {
            flattenFields(value, skip, name, depth + 1, fields);
        } else {
            fields.push([name, fieldText(value)]);
        }
    }
    return fields;
}

function accessMessage(object, status) {
    const request = isPlainObject(object.request) ? object.request : {};
    const method = object.RequestMethod ?? request.method ?? '';
    const host = object.RequestHost ?? request.host ?? '';
    const path = object.RequestPath ?? request.uri ?? '';
    return [method, `${host}${path}`, status].filter((part) => part !== '').join(' ');
}

function jsonEntry(json) {
    const { value, source } = json;
    if (!isPlainObject(value)) {
        return { level: 'info', time: '', rawTime: '', message: source, fields: [], json: source };
    }

    const levelKey = firstKey(value, LEVEL_KEYS);
    const timeKey = firstKey(value, TIME_KEYS);
    const messageKey = firstKey(value, MESSAGE_KEYS);
    const skip = new Set([levelKey, timeKey, messageKey].filter(Boolean));
    if (!levelKey && /^[FEWID]\d?$/.test(String(value.s ?? ''))) skip.add('s');

    const status = accessStatus(value);
    const access = status !== null ? accessMessage(value, status) : '';
    const message = access || (messageKey ? fieldText(value[messageKey]) : '') || fieldText(value.error ?? value.err ?? '') || source;
    const rawTime = timeKey && typeof value[timeKey] === 'string' ? value[timeKey] : '';

    return {
        level: jsonLevel(value),
        time: timeKey ? absoluteLogTime(value[timeKey]) : '',
        rawTime,
        message,
        fields: flattenFields(value, skip),
        json: source,
    };
}

function unquote(value) {
    if (!value.startsWith('"')) return value;
    try {
        return JSON.parse(value);
    } catch {
        return value.slice(1, -1);
    }
}

/** `key=value` pairs at the end of the text. Pairs inside a sentence stay in the sentence. */
function trailingFields(text) {
    const pairs = [...text.matchAll(FIELD_PAIR)];
    let start = text.length;
    const fields = [];
    for (let i = pairs.length - 1; i >= 0; i--) {
        const end = pairs[i].index + pairs[i][0].length;
        if (end !== start) break;
        start = pairs[i].index;
        fields.unshift([pairs[i][1], unquote(pairs[i][2])]);
    }
    return { prefix: text.slice(0, start).trim(), fields };
}

function textEntry(text) {
    const level = detectLogLevel(text);
    const redis = text.match(REDIS_LINE);
    if (redis) return { level, time: '', rawTime: redis[1], message: redis[3], fields: [], json: null };

    let rest = text.trimEnd();
    let rawTime = '';
    const time = rest.match(TIME_PREFIX);
    if (time) {
        rawTime = time[1];
        rest = rest.slice(time[0].length);
    }

    const label = rest.match(LEVEL_PREFIX);
    if (label) {
        const name = label[2].toLowerCase();
        const marked = Boolean(label[1] || label[4]);
        const known = LEVEL_BY_NAME.has(name) ? marked || label[2] === label[2].toUpperCase() : marked && Object.hasOwn(LABEL_ONLY_NAMES, name);
        if (known) rest = rest.slice(label[0].length);
    }

    const fields = [];
    const caller = rest.match(CALLER_PREFIX);
    if (caller) {
        fields.push(['caller', caller[1]]);
        rest = rest.slice(caller[0].length);
    }

    const trailing = trailingFields(rest);
    let message = trailing.prefix;
    let fieldTime = '';
    for (const [key, value] of trailing.fields) {
        if (LEVEL_KEYS.includes(key)) continue;
        if (!fieldTime && TIME_KEYS.includes(key)) fieldTime = value;
        else if (MESSAGE_KEYS.includes(key) && !message) message = value;
        else fields.push([key, value]);
    }

    return {
        level,
        time: absoluteLogTime(fieldTime || rawTime),
        rawTime: fieldTime || rawTime,
        message: message || rest || text,
        fields,
        json: null,
    };
}

/** Read one line. Any text is valid: an unknown line is an info message with no fields. */
export function parseLogEntry(text) {
    const raw = String(text ?? '');
    try {
        const json = parseJsonLine(raw);
        return json ? jsonEntry(json) : textEntry(raw);
    } catch {
        return { level: 'info', time: '', rawTime: '', message: raw, fields: [], json: null };
    }
}

/** The parsed line, kept while the line exists. Only rendered lines are parsed in full. */
export function logEntryOf(line) {
    let entry = entryCache.get(line);
    if (!entry) {
        entry = parseLogEntry(line.text);
        entryCache.set(line, entry);
    }
    return entry;
}

function fieldDisplay(key, value) {
    // Traefik writes durations as whole nanoseconds.
    if (/duration$/i.test(key) && /^\d{6,}$/.test(value)) return `${(Number(value) / 1e6).toFixed(1)} ms`;
    return value;
}

export function logLineTime(line, entry, formatTime) {
    const exact = entry.time || line.ts;
    if (exact) return formatTime(exact) || exact;
    return line.time || entry.rawTime || '';
}

/** The JSON text of a line: its own JSON, or an object with its time, level and message. */
export function logJsonSource(line, entry, { showTime = true } = {}) {
    if (entry.json) return entry.json;
    const object = Object.create(null);
    if (showTime) object.time = entry.time || line.ts || line.time || entry.rawTime || null;
    object.level = line.level;
    object.message = entry.message;
    if (line.source) object.container = line.source;
    if (entry.fields.length > 0) {
        object.fields = Object.create(null);
        for (const [key, value] of entry.fields) object.fields[key] = value;
    }
    return JSON.stringify(object);
}

/**
 * Pretty print valid JSON into tokens. It reads the text, so big numbers, key order and
 * repeated keys stay as written.
 */
export function tokenizeJson(source) {
    if (source.length > JSON_COLOR_LIMIT) return [{ kind: 'plain', text: source }];

    const tokens = [];
    const literal = /[^\s,:\]}]+/y;
    let depth = 0;
    let index = 0;
    const push = (kind, text) => {
        const last = tokens[tokens.length - 1];
        if (kind === 'punct' && last?.kind === 'punct') last.text += text;
        else tokens.push({ kind, text });
    };
    const newline = () => push('punct', `\n${'  '.repeat(Math.min(depth, JSON_INDENT_LIMIT))}`);
    const skipSpace = (from) => {
        let at = from;
        while (at < source.length && /\s/.test(source[at])) at++;
        return at;
    };

    while (index < source.length) {
        const char = source[index];
        if (/\s/.test(char)) {
            index++;
        } else if (char === '"') {
            let end = index + 1;
            while (end < source.length && source[end] !== '"') end += source[end] === '\\' ? 2 : 1;
            const text = source.slice(index, end + 1);
            index = end + 1;
            push(source[skipSpace(index)] === ':' ? 'key' : 'string', text);
        } else if (char === '{' || char === '[') {
            const next = skipSpace(index + 1);
            if (source[next] === (char === '{' ? '}' : ']')) {
                push('punct', char + source[next]);
                index = next + 1;
            } else {
                push('punct', char);
                depth++;
                newline();
                index++;
            }
        } else if (char === '}' || char === ']') {
            depth = Math.max(0, depth - 1);
            newline();
            push('punct', char);
            index++;
        } else if (char === ',') {
            push('punct', ',');
            newline();
            index++;
        } else if (char === ':') {
            push('punct', ': ');
            index++;
        } else {
            literal.lastIndex = index;
            const text = literal.exec(source)?.[0] ?? char;
            const kind = text === 'true' || text === 'false' ? 'boolean' : text === 'null' ? 'null' : 'number';
            push(kind, text);
            index += text.length;
        }
    }
    return tokens;
}

/** Split text into plain and matching parts. */
export function highlightSegments(text, query) {
    const needle = query.trim().toLowerCase();
    if (!needle) return [{ text, match: false }];

    const segments = [];
    const lowerText = text.toLowerCase();
    let lastIndex = 0;
    let index = lowerText.indexOf(needle);
    while (index !== -1) {
        if (index > lastIndex) segments.push({ text: text.substring(lastIndex, index), match: false });
        segments.push({ text: text.substring(index, index + needle.length), match: true });
        lastIndex = index + needle.length;
        index = lowerText.indexOf(needle, lastIndex);
    }
    if (lastIndex < text.length) segments.push({ text: text.substring(lastIndex), match: false });
    return segments;
}

const LOG_TOKEN_PATTERNS = [
    ['time', String.raw`\d{4}[-/.]\d{2}[-/.]\d{2}(?:[T ]\d{2}:\d{2}:\d{2}(?:[.,]\d+)?(?: ?(?:Z|UTC|GMT|[+-]\d{2}(?::?\d{2})?))?)?(?!\d)|\d{1,2}/[A-Z][a-z]{2}/\d{4}:\d{2}:\d{2}:\d{2}(?: [+-]\d{4})?|\b[A-Z][a-z]{2} +\d{1,2} \d{2}:\d{2}:\d{2}\b|(?<![\d:.])\d{2}:\d{2}:\d{2}(?:[.,]\d+)?(?![\d:])`],
    ['url', String.raw`\b[a-zA-Z][a-zA-Z0-9+.-]*:\/\/[^\s"'<>)\]]+`],
    ['ip', String.raw`(?<![\w.])(?:\d{1,3}\.){3}\d{1,3}(?::\d{1,5})?(?![\w.])|\[[0-9a-fA-F:]*:[0-9a-fA-F:]*\](?::\d{1,5})?`],
    ['levelValue', String.raw`(?<=\b(?:level|lvl|severity)=)[A-Za-z]+`],
    ['key', String.raw`(?<![\w.\-/])[A-Za-z_][\w.\-]*(?==)`],
    ['punct', String.raw`(?<=[\w.\-])=(?=\S)`],
    ['quotedKey', String.raw`"[^"\\\n]+"(?=\s*:)`],
    ['string', String.raw`"(?:[^"\\]|\\.)*"|(?<![\w])'[^'\n]*'`],
    ['path', String.raw`(?<![\w/.:\-])(?:\/[\w@.+~%\-]+(?:\/[\w@.+~%\-]+)*\/?(?::\d+(?::\d+)?)?|\.{1,2}\/[\w@.+~%/\-]+|[\w.\-]+(?:\/[\w.\-]+){2,}(?::\d+(?::\d+)?)?|[\w.\-]+\/[\w.\-]+:\d+(?::\d+)?|[\w\-]+\.(?:go|js|mjs|ts|php|py|rb|rs|java|c|cc|cpp|h|cs|lua|sh):\d+(?::\d+)?)`],
    ['level', String.raw`(?<![\w\-])(?:ERROR|ERR|FATAL|FTL|PANIC|PNC|CRITICAL|CRIT|WARNING|WARN|WRN|INFO|INF|NOTICE|DEBUG|DBG|TRACE|TRC)(?![\w\-])|(?<![\w\-])LOG(?=:)|(?<=[\[<(])(?:[Ee]rror|err|[Ff]atal|[Pp]anic|[Cc]rit(?:ical)?|[Ww]arn(?:ing)?|[Ii]nfo(?:rmation)?|[Nn]otice|[Nn]ote|[Ss]ystem|[Dd]ebug|[Tt]race)(?=[\]>)])|(?<![\w\-])(?:error|fatal|panic|warning|warn|info|debug)(?=:\s)`],
    ['method', String.raw`\b(?:GET|HEAD|POST|PUT|PATCH|DELETE|OPTIONS|CONNECT)\b`],
    ['duration', String.raw`(?<![\w.])(?:\d+(?:\.\d+)?(?:ns|µs|μs|us|ms|s|m|h))+(?!\w)|(?<![\w.])\d+(?:\.\d+)? (?:ns|µs|μs|us|ms|seconds?|milliseconds?)(?!\w)`],
    ['port', String.raw`(?<!\d):\d{2,5}\b`],
    ['number', String.raw`(?<![\w.])\d+(?:\.\d+)?(?!\w)`],
    ['value', String.raw`(?<==)[^\s"',;)\]]+`],
];
const LOG_TOKEN = new RegExp(LOG_TOKEN_PATTERNS.map(([name, source]) => `(?<${name}>${source})`).join('|'), 'g');
const LOG_TOKEN_CLASSES = {
    time: 'ui-code-comment',
    url: 'ui-code-placeholder',
    ip: 'ui-code-number',
    port: 'ui-code-number',
    key: 'ui-code-key',
    punct: 'ui-code-punct',
    string: 'ui-code-string',
    value: 'ui-code-string',
    path: 'ui-code-site',
    method: 'ui-code-key',
    duration: 'ui-code-number',
    number: 'ui-code-number',
};
// A longer line stays plain text, so one huge line cannot slow the page.
export const LOG_TOKEN_LINE_LIMIT = 4000;
const LOG_TOKEN_CACHE_SIZE = 2000;
const tokenCache = new Map();

function statusLevel(status) {
    return status >= 500 ? 'error' : status >= 400 ? 'warning' : 'ok';
}

function scanLogTokens(text) {
    const tokens = [];
    let last = 0;
    let sawRequest = false;
    let statusDone = false;
    let previousKey = '';
    const plain = (end) => {
        if (end > last) tokens.push({ kind: null, text: text.slice(last, end) });
    };
    for (const match of text.matchAll(LOG_TOKEN)) {
        const value = match[0];
        if (value === '') continue;
        plain(match.index);
        last = match.index + value.length;
        let kind = LOG_TOKEN_PATTERNS.find(([name]) => match.groups[name] !== undefined)[0];
        const token = { kind, text: value };
        if (kind === 'quotedKey') token.kind = 'key';
        if (kind === 'levelValue' || kind === 'level') {
            token.kind = 'level';
            token.level = normalizeLogLevel(value) ?? 'info';
        }
        if (kind === 'method' || (kind === 'string' && value.includes('HTTP/'))) sawRequest = true;
        const isStatus = kind === 'number' && /^[1-5]\d{2}$/.test(value);
        if (isStatus && ((sawRequest && !statusDone) || /status$/i.test(previousKey))) {
            token.kind = 'status';
            token.level = statusLevel(Number(value));
            statusDone = true;
        }
        previousKey = kind === 'key' ? value : kind === 'punct' ? previousKey : '';
        tokens.push(token);
    }
    plain(text.length);
    return tokens;
}

/** Colour tokens of a log text. Joined together they are exactly the text. */
export function tokenizeLogText(text) {
    if (text.length > LOG_TOKEN_LINE_LIMIT) return [{ kind: null, text }];
    let tokens = tokenCache.get(text);
    if (!tokens) {
        tokens = scanLogTokens(text);
        if (tokenCache.size >= LOG_TOKEN_CACHE_SIZE) tokenCache.clear();
        tokenCache.set(text, tokens);
    }
    return tokens;
}

/** Tokens cut at the search matches: each part has its colour and whether it is a match. */
export function logSyntaxSegments(text, query) {
    const tokens = tokenizeLogText(text);
    const matches = highlightSegments(text, query);
    const segments = [];
    let tokenIndex = 0;
    let tokenOffset = 0;
    for (const match of matches) {
        let remaining = match.text.length;
        while (remaining > 0 && tokenIndex < tokens.length) {
            const token = tokens[tokenIndex];
            const size = Math.min(remaining, token.text.length - tokenOffset);
            segments.push({ ...token, text: token.text.slice(tokenOffset, tokenOffset + size), match: match.match });
            remaining -= size;
            tokenOffset += size;
            if (tokenOffset === token.text.length) {
                tokenIndex++;
                tokenOffset = 0;
            }
        }
    }
    return segments;
}

/** What one row shows in the chosen format. */
export function logRowView(line, options) {
    const { format, showTime, showSource, formatTime, expanded } = options;
    const entry = logEntryOf(line);
    const base = { format, level: line.level, source: showSource ? line.source : '', sourceColor: line.sourceColor };
    if (format === 'plain') return { ...base, text: line.text };
    if (format === 'json') return { ...base, tokens: tokenizeJson(logJsonSource(line, entry, { showTime })) };
    return {
        ...base,
        time: showTime ? logLineTime(line, entry, formatTime) : '',
        levelLabel: logLevelLabel(line.level),
        tone: LEVEL_TONES[line.level] ?? 'neutral',
        message: entry.message,
        expanded: Boolean(expanded),
        details: expanded ? [['Message', entry.message], ...entry.fields.map(([key, value]) => [key, fieldDisplay(key, value)])] : [],
        raw: expanded ? line.text : '',
    };
}

function addText(doc, parent, text, query) {
    for (const segment of highlightSegments(text, query)) {
        if (segment.match) {
            const mark = doc.createElement('mark');
            mark.className = 'log-highlight';
            mark.textContent = segment.text;
            parent.appendChild(mark);
        } else {
            parent.appendChild(doc.createTextNode(segment.text));
        }
    }
}

function addSyntaxText(doc, parent, text, query) {
    for (const segment of logSyntaxSegments(text, query)) {
        let container = parent;
        if (segment.kind) {
            container = doc.createElement('span');
            container.className = segment.level ? 'ui-logs-token' : LOG_TOKEN_CLASSES[segment.kind];
            if (segment.level) container.setAttribute('data-token-level', segment.level);
            parent.appendChild(container);
        }
        if (segment.match) {
            const mark = doc.createElement('mark');
            mark.className = 'log-highlight';
            mark.textContent = segment.text;
            container.appendChild(mark);
        } else {
            container.appendChild(doc.createTextNode(segment.text));
        }
    }
}

function addElement(doc, parent, tag, className, text = null, query = '') {
    const element = doc.createElement(tag);
    element.className = className;
    if (text !== null) addText(doc, element, text, query);
    parent.appendChild(element);
    return element;
}

function addSource(doc, parent, view, query) {
    if (!view.source) return;
    const source = addElement(doc, parent, 'span', 'ui-logs-source', view.source, query);
    source.style.color = view.sourceColor;
}

const DETAIL_LABEL_CLASS = 'text-neutral-500 dark:text-fg-dim';
const DETAIL_VALUE_CLASS = 'wrap-anywhere whitespace-pre-line text-neutral-800 dark:text-fg';

function part(element, name) {
    return element.querySelector(`[data-log-${name}]`);
}

function copyTemplate(template) {
    return template.content.firstElementChild.cloneNode(true);
}

function addTableRow(doc, target, view, query, templates) {
    const row = copyTemplate(templates.row);
    row.setAttribute('data-log-level', view.level);
    row.setAttribute('aria-expanded', view.expanded ? 'true' : 'false');
    if (view.expanded) {
        const chevron = part(row, 'chevron');
        chevron.classList.remove('-rotate-90', 'opacity-30');
        chevron.classList.add('opacity-70');
    }
    part(row, 'time').textContent = view.time;
    part(row, 'badge').setAttribute('data-tone', view.tone);
    part(row, 'badge-text').textContent = view.levelLabel;
    if (view.source) {
        const source = part(row, 'source');
        source.hidden = false;
        source.style.color = view.sourceColor;
        addText(doc, source, view.source, query);
    }
    addSyntaxText(doc, part(row, 'message'), view.message, query);
    target.appendChild(row);
    return row;
}

function addTableDetails(doc, target, view, query, templates) {
    const details = copyTemplate(templates.details);
    const fields = part(details, 'fields');
    for (const [key, value] of view.details) {
        addElement(doc, fields, 'dt', DETAIL_LABEL_CLASS, key, query);
        addSyntaxText(doc, addElement(doc, fields, 'dd', DETAIL_VALUE_CLASS), value, query);
    }
    addSyntaxText(doc, part(details, 'raw'), view.raw, query);
    target.appendChild(details);
}

/** Build one row with copies of the page's row markup, DOM nodes and text nodes only. */
export function renderLogRow(target, view, query, doc = document, templates = {}) {
    target.replaceChildren();
    if (view.format === 'coolify') {
        const tableRow = addTableRow(doc, target, view, query, templates);
        if (view.expanded) addTableDetails(doc, target, view, query, templates);
        return tableRow;
    }

    const row = addElement(doc, target, 'div', 'ui-logs-row');
    row.setAttribute('data-log-line', '');
    row.setAttribute('data-log-level', view.level);

    addSource(doc, row, view, query);
    if (view.format === 'plain') {
        const text = addElement(doc, row, 'span', 'ui-logs-message');
        text.setAttribute('data-line-text', '');
        addSyntaxText(doc, text, view.text, query);
        return row;
    }

    const code = addElement(doc, row, 'span', 'ui-logs-json');
    code.setAttribute('data-line-text', '');
    for (const token of view.tokens) {
        if (token.kind === 'punct' || token.kind === 'plain') addText(doc, code, token.text, query);
        else addElement(doc, code, 'span', `ui-logs-json-${token.kind}`, token.text, query);
    }
    return row;
}
