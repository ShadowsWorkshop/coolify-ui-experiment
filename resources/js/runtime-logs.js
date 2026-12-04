import {
    LOG_LEVELS,
    detectLogLevel,
    logEntryOf,
    logLevelLabel,
    logRowView,
    normalizeLogLevel,
    readLogFormat,
    renderLogRow,
} from './log-format.js';

// Alpine data of the log viewer (x-ui.logs, x-data="logViewer(...)").
// Log lines stay in plain arrays outside Alpine's reactive state. Only the rows of the
// current page exist in the DOM, so large logs do not freeze the browser tab.

export const MAX_CLIENT_LOG_LINES = 50000;
export const STREAM_INTERVAL_MS = 2000;
export const DEFAULT_LOG_RANGE = '15m';
export const DEFAULT_LOG_SORT = 'when-desc';
const DEFAULT_LOG_LINES = 100;
const MAX_LOG_LINES = 50000;
export const DEFAULT_PAGE_SIZE = 25;

const FORMAT_KEY = 'coolify-log-format';
const WRAP_KEY = 'coolify-log-wrap';
const COLOR_KEY = 'coolify-color-logs';
const FILTERS_KEY = 'coolify-log-filters';
const ONLY_MATCHES_KEY = 'coolify-log-only-matches';

const TIMESTAMP_PATTERN = /^(\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d+)?Z) (.*)$/s;
const SOURCE_PREFIX = /^([^\t]+)\t(.*)$/s;
const SOURCE_COLORS = ['#6f6c78', '#6d7ea8', '#6e8b74', '#a98462', '#8d7398', '#6f8f95'];

function sourceColor(label) {
    let hash = 0;
    for (let i = 0; i < label.length; i++) {
        hash = (hash * 31 + label.charCodeAt(i)) >>> 0;
    }
    return SOURCE_COLORS[hash % SOURCE_COLORS.length];
}

function readStorage(key) {
    try {
        return localStorage.getItem(key);
    } catch {
        return null;
    }
}

function writeStorage(key, value) {
    try {
        localStorage.setItem(key, value);
    } catch {
        // Private windows can refuse storage. The choice then lasts until the page closes.
    }
}

function createLine({ id, ts = '', time = '', text, source = '', level = null }) {
    const lower = `${source}\n${text}`.toLowerCase();
    return Object.freeze({
        id,
        ts,
        time,
        text,
        source,
        sourceColor: source ? sourceColor(source) : '',
        lower,
        level: level ?? detectLogLevel(text, text.toLowerCase()),
    });
}

/**
 * Split raw `docker logs -t` output into frozen line records.
 * Frozen records are not wrapped by Alpine's reactive proxies.
 */
export function parseLogLines(output, nextId) {
    const lines = [];
    for (const rawLine of String(output ?? '').split('\n')) {
        if (rawLine.trim() === '') continue;
        const sourced = rawLine.match(SOURCE_PREFIX);
        const source = sourced ? sourced[1] : '';
        const body = sourced ? sourced[2] : rawLine;
        const match = body.match(TIMESTAMP_PATTERN);
        lines.push(createLine({
            id: nextId(),
            ts: match ? match[1] : '',
            text: match ? match[2] : body,
            source,
        }));
    }
    return lines;
}

/** Lines given by the page: strings, or objects with `text`, `time` and `level`. */
export function staticLogLines(items) {
    return (Array.isArray(items) ? items : []).map((item, index) => {
        const value = item !== null && typeof item === 'object' ? item : { text: item };
        return createLine({
            id: index + 1,
            time: String(value.time ?? ''),
            text: String(value.text ?? ''),
            level: normalizeLogLevel(value.level),
        });
    });
}

function readStaticLines(element) {
    try {
        return staticLogLines(JSON.parse(element.dataset.logLines ?? '[]'));
    } catch {
        return [];
    }
}

/**
 * Remove lines that a `--since` request returns again. Docker includes lines
 * with the same timestamp as the `--since` value, so compare that boundary.
 */
function linesSinceBoundary(existing, incoming) {
    let lastTs = '';
    for (let i = existing.length - 1; i >= 0; i--) {
        if (existing[i].ts) {
            lastTs = existing[i].ts;
            break;
        }
    }
    if (!lastTs) return incoming;

    const seenAtBoundary = new Map();
    for (let i = existing.length - 1; i >= 0 && existing[i].ts === lastTs; i--) {
        const key = existing[i].text;
        seenAtBoundary.set(key, (seenAtBoundary.get(key) ?? 0) + 1);
    }

    return incoming.filter((line) => {
        if (!line.ts) return true;
        if (line.ts < lastTs) return false;
        if (line.ts > lastTs) return true;
        const seen = seenAtBoundary.get(line.text) ?? 0;
        if (seen === 0) return true;
        seenAtBoundary.set(line.text, seen - 1);
        return false;
    });
}

function groupLinesBySource(entries) {
    const groups = new Map();
    for (const line of entries) {
        const key = line.source || '';
        if (!groups.has(key)) groups.set(key, []);
        groups.get(key).push(line);
    }
    return groups;
}

export function newLinesSince(existing, incoming) {
    const sourced = existing.some((line) => line.source) || incoming.some((line) => line.source);
    if (!sourced) return linesSinceBoundary(existing, incoming);

    const existingBySource = groupLinesBySource(existing);
    const fresh = [];
    for (const [source, group] of groupLinesBySource(incoming)) {
        fresh.push(...linesSinceBoundary(existingBySource.get(source) ?? [], group));
    }
    fresh.sort((left, right) => {
        if (left.ts === right.ts) return (left.source || '').localeCompare(right.source || '');
        if (!left.ts) return 1;
        if (!right.ts) return -1;
        return left.ts < right.ts ? -1 : 1;
    });
    return fresh;
}

export function lastTimestamp(lines) {
    for (let i = lines.length - 1; i >= 0; i--) {
        if (lines[i].ts) return lines[i].ts;
    }
    return null;
}

/** Ctrl+F or Cmd+F. The viewer takes it, because browser find cannot see rows that are not rendered. */
export function isFindShortcut(event) {
    return Boolean(event.ctrlKey || event.metaKey) && !event.altKey && !event.shiftKey && event.key?.toLowerCase() === 'f';
}

const DEFAULT_LOG_FILTERS = { error: true, warning: true, debug: true, info: true };

/** Read saved level filters. Invalid saved values fall back to the defaults. */
export function readLogFilters(saved) {
    const filters = { ...DEFAULT_LOG_FILTERS };
    let parsed;
    try {
        parsed = JSON.parse(saved);
    } catch {
        return filters;
    }
    for (const level of Object.keys(filters)) {
        if (typeof parsed?.[level] === 'boolean') filters[level] = parsed[level];
    }
    return filters;
}

export function filterLogLines(lines, filters, query, { source = '', onlyMatches = true } = {}) {
    const needle = onlyMatches ? query.trim().toLowerCase() : '';
    return lines.filter((line) => filters[line.level] !== false
        && (!source || line.source === source)
        && (!needle || line.lower.includes(needle)));
}

/** Positions of the lines that contain the search text, from `start` on. */
export function matchingLineIndexes(lines, query, start = 0) {
    const needle = query.trim().toLowerCase();
    const indexes = [];
    if (!needle) return indexes;
    for (let i = start; i < lines.length; i++) {
        if (lines[i].lower.includes(needle)) indexes.push(i);
    }
    return indexes;
}

/** Format a Docker UTC timestamp like the server-side log viewer: 2025-Dec-04 11:48:39. */
export function createTimestampFormatter(timeZone) {
    let formatter;
    try {
        formatter = new Intl.DateTimeFormat('en-US', {
            timeZone: timeZone || 'UTC',
            year: 'numeric', month: 'short', day: '2-digit',
            hour: '2-digit', minute: '2-digit', second: '2-digit', hourCycle: 'h23',
        });
    } catch {
        formatter = createTimestampFormatter('UTC').formatter;
    }

    const format = (ts) => {
        const date = new Date(ts.slice(0, 19) + 'Z');
        if (Number.isNaN(date.getTime())) return '';
        const parts = Object.fromEntries(formatter.formatToParts(date).map((part) => [part.type, part.value]));
        return `${parts.year}-${parts.month}-${parts.day} ${parts.hour}:${parts.minute}:${parts.second}`;
    };
    format.formatter = formatter;
    return format;
}

function downloadText(content, filename) {
    const blob = new Blob([content], { type: 'text/plain' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = filename;
    a.click();
    URL.revokeObjectURL(url);
}

function fileTimestamp() {
    return new Date().toISOString().slice(0, 19).replace(/[T:]/g, '-');
}

function notify(type, message) {
    window.Livewire?.dispatch(type, [message]);
}

/** Sort for the screen. `lines` are in log order, oldest first, and stay untouched. */
export function sortLogLines(lines, sort = DEFAULT_LOG_SORT) {
    const [column, direction] = String(sort).split('-');
    const newestFirst = lines.slice().reverse();
    if (column === 'level') {
        const sign = direction === 'desc' ? -1 : 1;
        return newestFirst.sort((left, right) => sign * (LOG_LEVELS.indexOf(left.level) - LOG_LEVELS.indexOf(right.level)));
    }
    if (column === 'message') {
        const sign = direction === 'desc' ? -1 : 1;
        return newestFirst
            .map((line) => ({ line, key: logEntryOf(line).message.toLowerCase() }))
            .sort((left, right) => sign * (left.key < right.key ? -1 : left.key > right.key ? 1 : 0))
            .map(({ line }) => line);
    }
    return direction === 'asc' ? lines.slice() : newestFirst;
}

/**
 * The rows of one page. `held`: lines that arrived above a reader on a later page. They shift the
 * page down, so the rows on screen stay the same.
 */
export function logPageWindow({ total, page, perPage, held = 0 }) {
    const pageable = Math.max(0, total - held);
    const totalPages = Math.max(1, Math.ceil(pageable / perPage));
    const current = Math.min(Math.max(1, page), totalPages);
    const offset = current === 1 ? 0 : held;
    const start = Math.min(total, (current - 1) * perPage + offset);
    const end = Math.min(total, start + perPage);
    return { page: current, totalPages, start, end };
}

/** The page that shows the row at `index`. A row above the held part is on the first page. */
export function logPageOfIndex(index, perPage, held = 0) {
    if (index < perPage) return { page: 1, held: 0 };
    if (index < held + perPage) return { page: 1, held: 0 };
    return { page: Math.floor((index - held) / perPage) + 1, held };
}

/** The length of a time range key such as 15m, 6h or 7d, in milliseconds. */
export function logRangeMs(range) {
    const match = /^(\d+)([mhd])$/.exec(String(range));
    return match ? Number(match[1]) * { m: 60000, h: 3600000, d: 86400000 }[match[2]] : null;
}

/** Remove the lines that are older than the time range. Lines are in log order. */
export function dropLinesBefore(lines, cutoff) {
    let first = 0;
    while (first < lines.length) {
        const time = lines[first].ts ? Date.parse(`${lines[first].ts.slice(0, 19)}Z`) : NaN;
        if (Number.isNaN(time) || time >= cutoff) break;
        first++;
    }
    return first === 0 ? lines : lines.slice(first);
}

export function createLogViewer(config = {}) {
    const live = Boolean(config.live);
    let root = null;
    let lines = [];
    let filtered = [];
    let sorted = [];
    let matches = [];
    let held = 0;
    let lineId = 0;
    let linesObserver = null;
    let streamTimer = null;
    let loadGeneration = 0;
    const refs = {};
    // Most parts sit inside the table's own Alpine scope, where $refs of this component cannot see them.
    const ref = (name) => {
        if (!refs[name]?.isConnected) refs[name] = root?.querySelector?.(`[data-log-ref="${name}"]`) ?? null;
        return refs[name];
    };
    // The field can be teleported into a section header, and a hidden copy stays in the toolbar.
    const searchInput = () => [...document.querySelectorAll(`[data-log-search-input="${config.viewerId}"]`)]
        .find((input) => input.getClientRects().length > 0) ?? null;
    const nextId = () => ++lineId;
    const formatTimestamp = createTimestampFormatter(config.timezone);
    const savedWrap = live ? readStorage(WRAP_KEY) : null;

    return {
        live,
        levels: LOG_LEVELS,
        collapsible: config.collapsible ?? false,
        expanded: config.expanded ?? true,
        containerName: config.containerName ?? 'logs',
        findShortcut: /Mac|iPhone|iPad/.test(navigator.platform) ? 'Meta+F' : 'Control+F',
        format: readLogFormat(readStorage(FORMAT_KEY)),
        wrap: savedWrap === null ? Boolean(config.wrap) : savedWrap === 'true',
        colorLogs: readStorage(COLOR_KEY) === 'true',
        onlyMatches: readStorage(ONLY_MATCHES_KEY) !== 'false',
        logFilters: readLogFilters(readStorage(FILTERS_KEY)),
        showTime: true,
        range: DEFAULT_LOG_RANGE,
        streaming: live,
        fullscreen: false,
        logsLoaded: false,
        loading: false,
        refreshing: false,
        loadingAll: false,
        downloadingAll: false,
        allLines: false,
        linesMode: 'limit',
        linesInput: DEFAULT_LOG_LINES,
        searchQuery: '',
        appliedQuery: '',
        sourceFilter: '',
        sources: [],
        levelCounts: { error: 0, warning: 0, info: 0, debug: 0 },
        matchCount: 0,
        matchCursor: -1,
        activeMatchId: null,
        lineCount: 0,
        visibleCount: 0,
        expandedLogs: {},
        logSort: DEFAULT_LOG_SORT,
        page: 1,
        perPage: DEFAULT_PAGE_SIZE,
        totalPages: 1,
        pageStart: 0,
        pageEnd: 0,
        pageRows: [],
        destroyed: false,

        init() {
            root = this.$el;
            this.$watch('searchQuery', () => this.applyFilters(true));
            this.$watch('logSort', () => this.applyFilters(true));
            this.$watch('format', (format) => writeStorage(FORMAT_KEY, format));
            this.$watch('range', () => this.applyRange());
            this.$watch('page', () => this.syncRows());
            this.$watch('perPage', () => {
                held = 0;
                this.syncRows();
            });

            if (live) {
                this.showTime = this.$wire.showTimeStamps !== false;
                this.allLines = Number(this.$wire.numberOfLines) === -1;
                this.linesMode = this.allLines ? 'all' : 'limit';
                this.linesInput = this.allLines ? DEFAULT_LOG_LINES : (this.$wire.numberOfLines ?? DEFAULT_LOG_LINES);
                this.$watch('linesMode', (mode) => {
                    if (mode === 'all' && !this.allLines) this.showAllLogs();
                    if (mode === 'limit' && this.allLines) this.applyLines();
                });
                streamTimer = setInterval(() => this.streamTick(), STREAM_INTERVAL_MS);
                if (this.expanded) {
                    this.refresh();
                    this.logsLoaded = true;
                }
                return;
            }

            this.setStaticLines();
            // Livewire updates this attribute when the page's lines change.
            linesObserver = new MutationObserver(() => this.setStaticLines());
            linesObserver.observe(root, { attributes: true, attributeFilter: ['data-log-lines'] });
        },

        destroy() {
            this.destroyed = true;
            clearInterval(streamTimer);
            linesObserver?.disconnect();
        },

        setStaticLines() {
            lines = readStaticLines(root);
            lineId = lines.length;
            this.applyFilters();
        },

        /** Add a line to a viewer without a server source. */
        appendLine(line) {
            this.appendLines(staticLogLines([line]).map((record) => Object.freeze({ ...record, id: nextId() })));
        },

        get pageSummary() {
            return `${this.visibleCount === 0 ? 0 : this.pageStart + 1}–${this.pageEnd} of ${this.visibleCount}`;
        },

        get hasFilter() {
            return this.levels.some((level) => !this.logFilters[level]);
        },

        get levelSummary() {
            const on = this.levels.filter((level) => this.logFilters[level]);
            if (on.length === this.levels.length) return 'All levels';
            if (on.length === 0) return 'No levels';
            return on.length === 1 ? logLevelLabel(on[0]) : `${on.length} levels`;
        },

        get matchLabel() {
            if (!this.appliedQuery) return '';
            if (this.matchCount === 0) return 'No matches';
            return this.matchCursor >= 0 ? `${this.matchCursor + 1} of ${this.matchCount}` : `${this.matchCount} found`;
        },

        get multipleSources() {
            return this.sources.length > 1;
        },

        get sourceSummary() {
            return this.sourceFilter || 'All containers';
        },

        syncRows() {
            const view = logPageWindow({ total: sorted.length, page: this.page, perPage: this.perPage, held });
            if (view.page === 1) held = 0;
            if (view.page !== this.page) this.page = view.page;
            this.totalPages = view.totalPages;
            this.pageStart = view.start;
            this.pageEnd = view.end;
            this.pageRows = sorted.slice(view.start, view.end).map((line, offset) => ({ key: line.id, index: view.start + offset, line }));
        },

        // Runs for every rendered row. A row is rebuilt only when what it shows has changed,
        // so a stream update leaves the rows on screen alone.
        paintRow(element, row) {
            const line = row.line;
            const expanded = this.format === 'coolify' && this.expandedLogs[line.id] === true;
            const showTime = this.showTime && this.format !== 'plain';
            const showSource = this.multipleSources && !this.sourceFilter;
            const current = this.activeMatchId === line.id;
            const signature = [line.id, this.format, this.appliedQuery, showTime, showSource, expanded].join('\u0001');

            if (element.logRowSignature !== signature) {
                element.logRowSignature = signature;
                const hadFocus = element.contains(document.activeElement);
                const rowElement = renderLogRow(element, logRowView(line, {
                    format: this.format,
                    showTime,
                    showSource,
                    formatTime: formatTimestamp,
                    expanded,
                }), this.appliedQuery, document, { row: ref('rowTemplate'), details: ref('detailsTemplate') });
                if (hadFocus) rowElement.focus?.({ preventScroll: true });
            }
            element.toggleAttribute('data-current-match', current);
        },

        toggleExpanded() {
            this.expanded = !this.expanded;
            if (this.expanded && !this.logsLoaded) {
                this.logsLoaded = true;
                this.refresh();
            }
        },

        // `force`: a newer request replaces one that is still running; the older answer is dropped.
        async refresh(force = false) {
            if (!live || (this.loading && !force)) return;
            const generation = ++loadGeneration;
            this.loading = true;
            try {
                const output = await this.$wire.getLogs();
                if (generation === loadGeneration) this.replaceLines(output);
            } finally {
                if (generation === loadGeneration) this.loading = false;
            }
        },

        // The Refresh button and every choice that needs other lines: the icon turns while they load.
        async reload() {
            this.refreshing = true;
            try {
                await this.refresh(true);
            } finally {
                this.refreshing = false;
            }
        },

        applyRange() {
            this.$wire.logRange = this.range;
            this.page = 1;
            held = 0;
            return this.reload();
        },

        // Live keeps the chosen range up to date. Paused stops the updates and keeps the lines.
        toggleLive() {
            this.streaming = !this.streaming;
            if (this.streaming) return this.streamTick();
            loadGeneration++;
            this.loading = false;
            return undefined;
        },

        async applyLines() {
            const value = Math.floor(Number(this.linesInput));
            const lineTotal = value >= 1 ? Math.min(value, MAX_LOG_LINES) : DEFAULT_LOG_LINES;
            this.linesInput = lineTotal;
            this.allLines = false;
            if (lineTotal === this.$wire.numberOfLines) return;
            this.$wire.numberOfLines = lineTotal;
            await this.reload();
        },

        async showAllLogs() {
            const generation = ++loadGeneration;
            this.loading = true;
            this.loadingAll = true;
            try {
                const output = await this.$wire.showAllLogs();
                if (generation !== loadGeneration) return;
                this.replaceLines(output);
                this.allLines = true;
            } finally {
                this.loadingAll = false;
                if (generation === loadGeneration) {
                    this.loading = false;
                    // The load failed: back to the limit.
                    if (!this.allLines) this.linesMode = 'limit';
                }
            }
        },

        sinceArgument() {
            const bySource = {};
            let last = null;
            let sourced = false;
            for (const line of lines) {
                if (!line.ts) continue;
                last = line.ts;
                if (line.source) {
                    sourced = true;
                    bySource[line.source] = line.ts;
                }
            }
            if (!sourced) return last;
            return Object.keys(bySource).length > 0 ? bySource : null;
        },

        async streamTick() {
            if (this.destroyed || this.loading || !this.expanded || document.hidden || !this.streaming) return;
            const since = this.sinceArgument();
            if (!since) {
                await this.refresh();
                return;
            }
            const generation = loadGeneration;
            this.loading = true;
            try {
                const output = await this.$wire.getLogs(since);
                if (this.destroyed || !this.streaming || generation !== loadGeneration) return;
                this.appendLines(newLinesSince(lines, parseLogLines(output, nextId)));
                this.dropExpiredLines();
            } finally {
                if (generation === loadGeneration) this.loading = false;
            }
        },

        dropExpiredLines() {
            // Measured from the newest line: the browser clock can differ from the server clock.
            const length = logRangeMs(this.range);
            const newest = lastTimestamp(lines);
            if (!length || !newest) return;
            const kept = dropLinesBefore(lines, Date.parse(`${newest.slice(0, 19)}Z`) - length);
            if (kept === lines) return;
            lines = kept;
            this.applyFilters();
        },

        replaceLines(output) {
            if (this.destroyed) return;
            lines = parseLogLines(output, nextId);
            this.expandedLogs = {};
            held = 0;
            this.applyFilters();
        },

        filterOptions() {
            return { source: this.sourceFilter, onlyMatches: this.onlyMatches };
        },

        countLines(added, reset = false) {
            const counts = reset ? { error: 0, warning: 0, info: 0, debug: 0 } : { ...this.levelCounts };
            const sources = new Set(reset ? [] : this.sources);
            for (const line of added) {
                counts[line.level] = (counts[line.level] ?? 0) + 1;
                if (line.source) sources.add(line.source);
            }
            this.levelCounts = counts;
            if (sources.size !== this.sources.length) this.sources = [...sources].sort();
            if (this.sourceFilter && !sources.has(this.sourceFilter)) this.sourceFilter = '';
        },

        // New lines are filtered on their own. On a later page they do not move the rows on screen.
        appendLines(newLines) {
            if (newLines.length === 0) return;
            lines = lines.concat(newLines);
            if (lines.length > MAX_CLIENT_LOG_LINES) {
                lines = lines.slice(lines.length - MAX_CLIENT_LOG_LINES);
                this.applyFilters();
                return;
            }

            this.countLines(newLines);
            const added = filterLogLines(newLines, this.logFilters, this.searchQuery, this.filterOptions());
            for (const line of added) filtered.push(line);
            if (this.page > 1 && this.logSort === DEFAULT_LOG_SORT) held += added.length;
            this.orderLines();
        },

        applyFilters(firstPage = false) {
            this.countLines(lines, true);
            filtered = filterLogLines(lines, this.logFilters, this.searchQuery, this.filterOptions());
            this.appliedQuery = this.searchQuery.trim();
            if (firstPage) {
                this.page = 1;
                held = 0;
            }
            this.orderLines();
        },

        orderLines() {
            sorted = sortLogLines(filtered, this.logSort);
            matches = matchingLineIndexes(sorted, this.appliedQuery);
            this.matchCursor = this.activeMatchId === null
                ? -1
                : matches.findIndex((index) => sorted[index].id === this.activeMatchId);
            if (this.matchCursor === -1) this.activeMatchId = null;
            this.lineCount = lines.length;
            this.visibleCount = sorted.length;
            this.matchCount = matches.length;
            this.syncRows();
        },

        goToMatch(step) {
            if (matches.length === 0) return;
            const from = this.matchCursor === -1 && step < 0 ? 0 : this.matchCursor;
            this.matchCursor = (from + step + matches.length) % matches.length;
            const index = matches[this.matchCursor];
            this.activeMatchId = sorted[index].id;
            const target = logPageOfIndex(index, this.perPage, held);
            held = target.held;
            this.page = target.page;
            this.syncRows();
            this.$nextTick(() => ref('list')?.querySelector(`[data-index="${index}"]`)?.scrollIntoView({ block: 'nearest' }));
        },

        visibleText(source = filtered) {
            const showSource = new Set(source.map((line) => line.source).filter(Boolean)).size > 1;
            return source
                .map((line) => {
                    const time = line.ts ? formatTimestamp(line.ts) : line.time;
                    const body = this.showTime && time ? `${time} ${line.text}` : line.text;
                    return showSource && line.source ? `${line.source} | ${body}` : body;
                })
                .join('\n');
        },

        // A click anywhere on a row opens its details. Enter and Space click the row.
        toggleRow(line, event) {
            if (this.format !== 'coolify') return;
            if (!event.target.closest?.('[data-log-line]') || window.getSelection()?.toString()) return;
            this.expandedLogs[line.id] = !this.expandedLogs[line.id];
        },

        toggleLogFilter(level) {
            this.logFilters[level] = !this.logFilters[level];
            writeStorage(FILTERS_KEY, JSON.stringify(this.logFilters));
            this.applyFilters(true);
        },

        setSourceFilter(source) {
            this.sourceFilter = source;
            this.applyFilters(true);
        },

        toggleOnlyMatches() {
            this.onlyMatches = !this.onlyMatches;
            writeStorage(ONLY_MATCHES_KEY, this.onlyMatches);
            this.applyFilters(true);
        },

        toggleColorLogs() {
            this.colorLogs = !this.colorLogs;
            writeStorage(COLOR_KEY, this.colorLogs);
        },

        toggleWrap() {
            this.wrap = !this.wrap;
            if (live) writeStorage(WRAP_KEY, this.wrap);
        },

        async toggleTimestamps() {
            if (live) {
                await this.$wire.toggleTimestamps();
                this.showTime = this.$wire.showTimeStamps !== false;
            } else {
                this.showTime = !this.showTime;
            }
        },

        // The menu handles arrow keys and letters. In the number field they belong to the field.
        keepFieldKeys(event) {
            if (!['Escape', 'Tab'].includes(event.key)) event.stopPropagation();
        },

        // The browser holds unredacted lines, so copies and downloads of a live log come from the server.
        // They keep the log order, whatever the sort on the screen.
        copyLogs() {
            if (!navigator.clipboard) {
                notify('error', 'Clipboard is not available. Please use HTTPS or localhost.');
                return;
            }
            const text = live
                ? this.$wire.copyLogs().then((logs) => logs.replace(/^([^\t\n]+)\t/gm, '$1 | '))
                : Promise.resolve(this.visibleText());
            window.copyTextToClipboard(text)
                .then(() => notify('success', 'Logs copied to clipboard.'))
                .catch(() => notify('error', 'Failed to copy logs to clipboard.'));
        },

        // Applies the same level, container and search filters as the screen.
        async downloadLogs() {
            let exported = filtered;
            if (live) {
                let logs;
                try {
                    logs = await this.$wire.copyLogs();
                } catch {
                    notify('error', 'Failed to prepare logs for download.');
                    return;
                }
                if (!logs) return;
                let id = 0;
                exported = filterLogLines(parseLogLines(logs, () => ++id), this.logFilters, this.searchQuery, this.filterOptions());
            }
            downloadText(`${this.visibleText(exported)}\n`, `${this.containerName}-logs-${fileTimestamp()}.txt`);
        },

        async downloadAllLogs() {
            if (this.downloadingAll) return;
            this.downloadingAll = true;
            try {
                const logs = await this.$wire.downloadAllLogs();
                if (!logs) return;
                downloadText(logs, `${this.containerName}-all-logs-${fileTimestamp()}.txt`);
                notify('success', 'Full log downloaded.');
            } catch {
                notify('error', 'Failed to download logs.');
            } finally {
                this.downloadingAll = false;
            }
        },

        toggleFullscreen() {
            this.fullscreen = !this.fullscreen;
        },

        handleKeyDown(event) {
            if (event.key === 'Escape' && this.fullscreen) {
                this.toggleFullscreen();
            }
            if (isFindShortcut(event) && this.ownsFindShortcut()) {
                event.preventDefault();
                searchInput()?.focus();
                searchInput()?.select();
            }
        },

        // Focus inside this viewer wins. Otherwise, unless the user types in another
        // field or works in another viewer, the fullscreen viewer or else the first
        // open live viewer takes it. A second Ctrl+F in the search field falls through
        // to the browser find.
        ownsFindShortcut() {
            if (!this.expanded) return false;
            const active = document.activeElement;
            if (active === searchInput()) return false;
            if (root.contains(active) && active !== document.body) return true;
            if (!live) return false;
            if (active?.closest('[data-log-viewer]')) return false;
            if (active?.isContentEditable || active?.matches('input, textarea, select')) return false;
            const target = document.querySelector('[data-log-viewer="fullscreen"]')
                ?? document.querySelector('[data-log-viewer="expanded"][data-live-source]');
            return target === ref('logPanel');
        },
    };
}

export function initializeRuntimeLogsComponent() {
    window.Alpine.data('logViewer', createLogViewer);
}
