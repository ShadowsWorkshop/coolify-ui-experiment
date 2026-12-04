// CPU, memory and disk rings on server cards, the arc gauges of the server page, and the rows of the
// server tables (/servers list, dashboard Servers). Each one loads its own usage from the page's Livewire
// component (serverUsage(uuid), serverResources(uuid) with the network, or serverStats(uuid) with the
// network; cached 30 s on the server) when it scrolls into view, then at most every 30 s
// while it stays visible and the tab is shown. A card and a table row of the same server share their
// last values through `target` (the page's server item), so a switch of the view does not load again.
import { uiAreaChart, withChartData } from './ui/area-chart.js';

// The ring and gauge math lives with the components (x-ui.ring, x-ui.gauge, x-ui.meter).
import { gauge, meter, ring } from './ui/data.js';

export { gauge, linkRate, meter, ring } from './ui/data.js';

const REFRESH_MS = 30000;

const GIB = 1073741824;

/**
 * Calls component.load() when the element scrolls into view, then every 30 s while it is visible. When it
 * shows, it first takes newer values that a card or row of the same server shared (component.adopt()).
 */
function loadWhileVisible(component) {
    component.observer = new IntersectionObserver((entries) => {
        component.visible = entries.some((entry) => entry.isIntersecting);
        if (component.visible) component.adopt();
        if (component.visible && Date.now() - component.loadedAt >= REFRESH_MS) component.load();
    });
    component.observer.observe(component.$el);
    component.timer = setInterval(() => {
        if (component.visible && !document.hidden) component.load();
    }, REFRESH_MS);
}

/**
 * Why no value can show, by usage state (ReadsServerUsage::usageOf()), as one visible line for the whole
 * card row or table row instead of a "—" per value. `ok` and `loading` (shown as faint bars) have none.
 */
const MESSAGES = {
    off: 'Metrics off',
    empty: 'No data yet',
    unreachable: 'No usage: server unreachable',
    unusable: 'No usage: server not validated',
    disabled: 'No usage: Coolify does not connect',
    error: 'Usage could not load',
};

const USAGE_KEYS = ['cpu', 'memory', 'disk', 'load', 'rx', 'tx'];

/** The usage values of a result, for a shared `target.stats`. */
const usageValues = (result) => Object.fromEntries(USAGE_KEYS.map((key) => [key, result?.[key] ?? null]));

/** The last values that a card or row left on `target` (the page's server item): { stats, state, at }, or null. */
const shared = (target) => (target?.stats ? { stats: target.stats, state: target.usageState ?? 'ok', at: target.usageAt ?? Date.now() } : null);

/** Leaves the values on `target` for the other view of the same server (and for the page's sort). */
function share(target, stats, state) {
    if (!target) return;
    target.stats = stats;
    target.usageState = state;
    target.usageAt = Date.now();
}

/**
 * Rings of a server card (method serverUsage) or the gauges of the server page (serverResources).
 * `target`: the page's server item. It gets the values (`stats`, `usageState`, `usageAt`), so a
 * client-sorted page (the /servers grid) sorts its cards by the values they show, and a card or row of
 * the same server that shows (view switch, pager) takes them when they are newer instead of loading.
 */
export function serverUsageRings(uuid, method = 'serverUsage', { target = null } = {}) {
    const start = shared(target);
    return {
        state: start?.state ?? 'loading',
        usage: { network: null, ...usageValues(start?.stats) },
        visible: false,
        loading: false,
        loadedAt: start?.at ?? 0,
        observer: null,
        timer: null,
        init() {
            loadWhileVisible(this);
        },
        adopt() {
            const last = shared(target);
            if (!last || last.at <= this.loadedAt) return;
            this.state = last.state;
            this.usage = { network: null, ...usageValues(last.stats) };
            this.loadedAt = last.at;
        },
        destroy() {
            this.observer?.disconnect();
            clearInterval(this.timer);
        },
        async load() {
            if (this.loading) return;
            this.loading = true;
            try {
                const result = await this.$wire[method](uuid);
                // One empty read after good values (Sentinel busy or between reports): keep the values, try again later.
                if (result.state === 'empty' && this.state === 'ok') return;
                this.state = result.state;
                this.usage = { network: result.network ?? null, deployments: result.deployments ?? null, ...usageValues(result) };
                share(target, { ...target?.stats, ...usageValues(result) }, result.state);
            } catch {
                this.state = 'error';
            } finally {
                this.loading = false;
                this.loadedAt = Date.now();
            }
        },
        ring,
        gauge,
        byteRate,
        /** Height (0–12, the glyph's track) of one network bar: log scale from 1 B/s to 1 Gbit/s (125 MB/s). */
        netBar(bytes) {
            if (!known(bytes)) return 0;
            const scale = Math.log10(Number(bytes) + 1) / Math.log10(125e6);
            return Math.max(1.5, Math.min(12, scale * 12));
        },
        /** Inbound + outbound as one short rate ("6.3K/s"), so the card row keeps its width; "—" without data. */
        get netTotal() {
            const { rx, tx } = this.usage;
            return known(rx) || known(tx) ? `${shortRate((Number(rx) || 0) + (Number(tx) || 0))}/s` : '—';
        },
        get netTitle() {
            return this.message || `Network: ↓ ${byteRate(this.usage.rx)} in · ↑ ${byteRate(this.usage.tx)} out`;
        },
        /** "3.1 GB of 7.8 GB" from the memory percent and the server's total memory (bytes). */
        memoryCaption(totalBytes) {
            if (!totalBytes) return '';
            const total = `${(totalBytes / GIB).toFixed(1)} GB`;
            const memory = this.usage.memory;
            return memory === null || memory === undefined ? total : `${((memory / 100) * totalBytes / GIB).toFixed(1)} GB of ${total}`;
        },
        get message() {
            return MESSAGES[this.state] ?? '';
        },
    };
}

const known = (value) => value !== null && value !== undefined && Number.isFinite(Number(value));

/** Bytes per second as a short value for tight rows: "512B", "3.8KB", "120KB", "1.2MB", "1.0GB" (per second; 1 KB = 1024 B). No value: "—". */
export function shortRate(bytes) {
    if (!known(bytes)) return '—';
    let value = Math.max(0, Number(bytes));
    const units = ['B', 'KB', 'MB', 'GB'];
    let unit = 0;
    while (value >= 1024 && unit < units.length - 1) {
        value /= 1024;
        unit++;
    }
    const digits = unit === 0 || value >= 100 ? 0 : 1;
    return `${value.toFixed(digits)}${units[unit]}`;
}

/** Bytes per second as "7.1 KB/s" (B, KB, MB, GB; 1 KB = 1024 B). No value: "—". */
export function byteRate(bytes) {
    if (!known(bytes)) return '—';
    let value = Math.max(0, Number(bytes));
    const units = ['B/s', 'KB/s', 'MB/s', 'GB/s'];
    let unit = 0;
    while (value >= 1024 && unit < units.length - 1) {
        value /= 1024;
        unit++;
    }
    return `${unit === 0 ? Math.round(value) : value.toFixed(1)} ${units[unit]}`;
}

/** Problem states of the server badges (ReadsServerUsage::serverBadge()) in summary order, with their words. */
const STATUS_WORDS = [
    ['unreachable', 'unreachable', 'unreachable'],
    ['disabled', 'disabled', 'disabled'],
    ['attention', 'with an issue', 'with issues'],
    ['unknown', 'unknown', 'unknown'],
    ['transferred', 'transferred', 'transferred'],
];

/**
 * "2 unreachable, 1 disabled, 5 with issues" for the badges that are not Online, so that each number
 * matches the badges on the page; '' when all are Online. Same text as ReadsServerUsage::serverStatusSummary().
 */
export function serverStatusSummary(badges) {
    const counts = {};
    for (const badge of badges) if (badge?.state) counts[badge.state] = (counts[badge.state] ?? 0) + 1;
    return STATUS_WORDS.filter(([state]) => counts[state] > 0)
        .map(([state, one, many]) => `${counts[state]} ${counts[state] === 1 ? one : many}`)
        .join(', ');
}

const EMPTY_STATS = { cpu: null, memory: null, disk: null, rx: null, tx: null };

/**
 * One row of the server tables (components/server-table/cells): CPU, memory, disk and the inbound /
 * outbound rates from $wire.serverStats(uuid), loaded like the rings.
 * - `facts`: what the page rendered (name, badge, description, iconUrl, os, arch, patchStatus, patchesHref).
 * - `target`: an object that also gets the values (`stats`, `usageState`, `usageAt`; a client-sorted page
 *   sorts by `stats`); a row or card of the same server that shows (pager, filter, view switch) takes
 *   them when they are newer instead of loading.
 * - `stats`: fixed values (the /ui demo); then nothing loads.
 */
export function serverTableRow(uuid, { facts = {}, target = null, stats = null } = {}) {
    const start = stats ? { stats, state: 'ok', at: 0 } : shared(target);
    return {
        facts,
        state: start?.state ?? 'loading',
        stats: { ...EMPTY_STATS, ...(start?.stats ?? {}) },
        visible: false,
        loading: false,
        loadedAt: start?.at ?? 0,
        observer: null,
        timer: null,
        init() {
            if (!stats) loadWhileVisible(this);
        },
        adopt() {
            const last = shared(target);
            if (!last || last.at <= this.loadedAt) return;
            this.state = last.state;
            this.stats = { ...EMPTY_STATS, ...last.stats };
            this.loadedAt = last.at;
        },
        destroy() {
            this.observer?.disconnect();
            clearInterval(this.timer);
        },
        async load() {
            if (this.loading) return;
            this.loading = true;
            try {
                const { state, ...values } = await this.$wire.serverStats(uuid);
                this.state = state;
                this.stats = { ...EMPTY_STATS, ...values };
                share(target, { ...this.stats }, state);
            } catch {
                this.state = 'error';
            } finally {
                this.loading = false;
                this.loadedAt = Date.now();
            }
        },
        meter,
        byteRate,
        /** "Debian GNU/Linux 12 (bookworm) · aarch64", or the parts that are known. */
        get system() {
            return [this.facts.os, this.facts.arch].filter(Boolean).join(' · ');
        },
        /** Second line under the name: the description, else "OS · architecture". */
        get subtitle() {
            return this.facts.description || this.system;
        },
        /** Why the badge is not Online ("Coolify does not connect: …"), before the subtitle; '' for none. */
        get note() {
            return this.facts.badge?.note ?? '';
        },
        get updatesText() {
            const patch = this.facts.patchStatus;
            return !patch || patch.failed ? '—' : String(patch.updates);
        },
        get updatesNote() {
            const patch = this.facts.patchStatus;
            if (!patch) return '';
            if (patch.failed) return 'check failed';
            return patch.security > 0 ? `${patch.security} security` : '';
        },
        /** Why no value can show ("Metrics off", …): one line over the usage columns; '' for ok and loading. */
        get message() {
            return MESSAGES[this.state] ?? '';
        },
    };
}

const USAGE_DISPLAY_KEY = 'coolify.server-usage.hidden';
const USAGE_RANGE_KEY = 'coolify.server-usage.range';
// The time ranges of the chart (minutes), in the order of the Display options menu; 60 is the default.
export const USAGE_RANGES = [5, 10, 30, 60];

// A scope keeps its own choice (the server Overview: 'server'; Proxy › Overview: 'proxy').
const usageKeys = (scope) => (scope === 'server'
    ? { hidden: USAGE_DISPLAY_KEY, range: USAGE_RANGE_KEY, display: 'server-usage-display', rangeEvent: 'server-usage-range' }
    : { hidden: `coolify.${scope}-usage.hidden`, range: `coolify.${scope}-usage.range`, display: `${scope}-usage-display`, rangeEvent: `${scope}-usage-range` });

function readUsageRange(key = USAGE_RANGE_KEY) {
    try {
        const saved = Number(localStorage.getItem(key));
        return USAGE_RANGES.includes(saved) ? saved : 60;
    } catch {
        return 60;
    }
}

function readUsageHidden(key = USAGE_DISPLAY_KEY) {
    try {
        const saved = JSON.parse(localStorage.getItem(key) ?? '[]');
        return Array.isArray(saved) ? saved.filter((key) => typeof key === 'string') : [];
    } catch {
        return [];
    }
}

/**
 * Which chart lines and rows of the Resource usage section show, and the time range of the chart (Display options
 * menu). All show by default, over the last hour; the choice is kept in this browser for every server, and window
 * events keep the menu and the section in step.
 */
export function serverUsageDisplay(gaugeKeys = [], rowKeys = [], scope = 'server') {
    let onChange;
    let onRange;
    const keys = usageKeys(scope);
    return {
        gaugeKeys,
        rowKeys,
        hidden: readUsageHidden(keys.hidden),
        range: readUsageRange(keys.range),
        init() {
            onChange = (event) => {
                this.hidden = [...event.detail];
            };
            onRange = (event) => {
                this.range = event.detail;
            };
            window.addEventListener(keys.display, onChange);
            window.addEventListener(keys.rangeEvent, onRange);
        },
        destroy() {
            window.removeEventListener(keys.display, onChange);
            window.removeEventListener(keys.rangeEvent, onRange);
        },
        setRange(minutes) {
            this.range = USAGE_RANGES.includes(minutes) ? minutes : 60;
            try {
                localStorage.setItem(keys.range, String(this.range));
            } catch {
                // Private mode: the choice lasts until the page reloads.
            }
            window.dispatchEvent(new CustomEvent(keys.rangeEvent, { detail: this.range }));
        },
        shown(key) {
            return !this.hidden.includes(key);
        },
        shownCount(keys) {
            return keys.filter((key) => this.shown(key)).length;
        },
        toggleShown(key) {
            this.setHidden(this.hidden.includes(key) ? this.hidden.filter((hiddenKey) => hiddenKey !== key) : [...this.hidden, key]);
        },
        showAll() {
            this.setHidden([]);
            this.setRange(60);
        },
        setHidden(hidden) {
            this.hidden = hidden;
            try {
                localStorage.setItem(keys.hidden, JSON.stringify(hidden));
            } catch {
                // Private mode: the choice lasts until the page reloads.
            }
            window.dispatchEvent(new CustomEvent(keys.display, { detail: [...hidden] }));
        },
    };
}

// Resource usage chart (x-server-resource-gauges, the Overview page): an x-ui.area-chart (uiAreaChart() in
// resources/js/ui/area-chart.js) of CPU, memory, disk and the GPU, in percent, over the time range of Display options
// (`range`, minutes). This part only gives the data: the history from $wire.usageHistory(range), the live values of
// the usage loader (`usage`, `loadedAt`) and the GPU reading, and the amounts on hover.
const USAGE_LINES = [
    { key: 'cpu', name: 'CPU' },
    { key: 'memory', name: 'Memory' },
    { key: 'disk', name: 'Disk' },
    { key: 'gpu', name: 'GPU' },
];
// The history is read again every 10 s (Sentinel reports every few seconds; the server keeps an answer 10 s), so the
// end of each line stays close to now.
const HISTORY_MS = 10000;

/**
 * The amount behind a percent: "2.3 GB of 3.8 GB" of memory or disk, "0.4 of 2 cores" of CPU; '' when the total is
 * unknown (and for the GPU, whose memory is not part of its history).
 */
export function usageAmount(key, value, totals) {
    const share = Number(value) / 100;
    if (key === 'cpu') {
        if (!totals.cpu) return '';
        const cores = share * totals.cpu;
        const of = `of ${totals.cpu} ${totals.cpu === 1 ? 'core' : 'cores'}`;
        // Under one core in millicores (1000 = one core), so a quiet process never reads "0.00".
        if (cores < 1) {
            const milli = cores * 1000;
            return milli > 0 && milli < 1 ? `under 1 millicore ${of}` : `${Math.round(milli)} millicores ${of}`;
        }
        return `${cores.toFixed(1)} ${of}`;
    }
    const total = { memory: totals.memory, disk: totals.disk }[key];
    return total ? `${byteText(share * total)} of ${byteText(total)}` : '';
}

/** Bytes in the unit that fits: "3.8 GB", "31 MB", "740 KB". */
export function byteText(bytes) {
    if (bytes >= 1073741824) return `${(bytes / 1073741824).toFixed(1)} GB`;
    if (bytes >= 1048576) return `${Math.round(bytes / 1048576)} MB`;
    return `${Math.max(1, Math.round(bytes / 1024))} KB`;
}

// totals: what 100 % is per line, for the amounts on hover and in the legend: { cpu: cores, memory: bytes, disk:
// bytes, gpu: true when the server has a GPU, gpuName } (null when Coolify does not know it).
export function serverUsageChart(totals = {}) {
    let timer = null;
    let gpuTimer = null;
    let onVisible = null;
    // The number of the last history request: an older answer that arrives later is dropped.
    let request = 0;
    const chart = uiAreaChart({
        lines() {
            return USAGE_LINES.filter((line) => (line.key !== 'gpu' || totals.gpu) && this.shown(line.key));
        },
        samples(key) {
            return this.history?.[key] ?? [];
        },
        // The live value of a line: the usage loader (read at loadedAt), or the GPU reading (it counts as now).
        live(key) {
            const value = key === 'gpu' ? this.gpu?.util : this.usage?.[key];
            if (value == null) return null;
            return { at: key === 'gpu' ? this.now : this.loadedAt || 0, value: Number(value) };
        },
        range() {
            return this.range * 60000;
        },
        ready() {
            return this.history !== null;
        },
        failed() {
            return this.historyFailed;
        },
        amount(key, value) {
            return usageAmount(key, value, totals);
        },
        // The legend hover: the amount of the live value ("1.4 GB of 3.8 GB", "0.2 of 2 cores"), or the GPU name.
        caption(key) {
            if (key === 'gpu') return totals.gpuName ?? '';
            const value = this.usage?.[key];
            return value == null ? '' : usageAmount(key, value, totals);
        },
        init() {
            this.fetch();
            timer = setInterval(() => {
                if (document.visibilityState === 'visible') this.fetch();
            }, HISTORY_MS);
            if (totals.gpu) {
                this.readGpu();
                gpuTimer = setInterval(() => this.readGpu(), 30000);
            }
            this.$watch('range', () => this.fetch());
            // Back from another tab: the timers skipped while it was hidden, so read the history and the live
            // values at once instead of showing old ones until the next tick.
            onVisible = () => {
                if (document.visibilityState !== 'visible') return;
                this.fetch();
                this.load?.();
            };
            document.addEventListener('visibilitychange', onVisible);
        },
        destroy() {
            clearInterval(timer);
            clearInterval(gpuTimer);
            document.removeEventListener('visibilitychange', onVisible);
        },
    });
    return withChartData(chart, {
        history: null,
        historyFailed: false,
        // The live GPU reading (nvidia-smi, every 30 s): its legend value; each reading is also a point of the line.
        gpu: null,
        async fetch() {
            const number = ++request;
            try {
                const history = await this.$wire.usageHistory(this.range);
                if (number !== request) return;
                this.history = history;
                this.historyFailed = false;
            } catch {
                if (number !== request) return;
                this.historyFailed = true;
            }
            this.now = Date.now();
        },
        async readGpu() {
            try {
                this.gpu = await this.$wire.gpuUsage();
            } catch {
                this.gpu = null;
            }
        },
    });
}

// Resource usage of the proxy (Proxy › Overview), as serverUsageChart(): the CPU and memory of the coolify-proxy
// container in an x-ui.area-chart, read again every 10 s, over the range of Display options (serverUsageDisplay() with
// the 'proxy' scope). CPU is a share of all the cores of the server, as on the server Overview, so the hover tells
// "0.1 of 2 cores" (usageAmount()). totals: { cpu: cores } (the memory total comes with the history).
export function proxyUsageChart(totals = {}) {
    let timer = null;
    let request = 0;
    const lines = [
        { key: 'cpu', name: 'CPU' },
        { key: 'memory', name: 'Memory' },
    ];
    const totalsNow = (chart) => ({ ...totals, memory: chart.history?.memoryTotal ?? null });
    const chart = uiAreaChart({
        lines() {
            return lines.filter((line) => this.shown(line.key));
        },
        samples(key) {
            return this.history?.[key] ?? [];
        },
        range() {
            return this.range * 60000;
        },
        ready() {
            return this.history !== null;
        },
        failed() {
            return this.historyFailed;
        },
        amount(key, value) {
            return usageAmount(key, value, totalsNow(this));
        },
        caption(key) {
            const newest = this.history?.[key]?.at(-1)?.[1];
            return newest == null ? '' : usageAmount(key, newest, totalsNow(this));
        },
        init() {
            this.fetch();
            timer = setInterval(() => {
                if (document.visibilityState === 'visible') this.fetch();
            }, 10000);
            this.$watch('range', () => this.fetch());
        },
        destroy() {
            clearInterval(timer);
        },
    }, {
        // A proxy uses little: the scale is the next round step over its highest value (at least 5 %), so the lines
        // do not lie flat at the bottom of 100 %.
        yMax() {
            const top = Math.max(0, ...['cpu', 'memory'].flatMap((key) => (this.history?.[key] ?? []).map((point) => point[1])));
            return [5, 10, 20, 25, 50, 100].find((step) => top <= step * 0.9) ?? 100;
        },
        // Small values keep a decimal ("0.4%"), so a quiet proxy does not read 0%.
        valueLabel: (value) => (value < 10 ? `${Number(value).toFixed(1)}%` : `${Math.round(value)}%`),
    });
    return withChartData(chart, {
        history: null,
        historyFailed: false,
        async fetch() {
            const number = ++request;
            try {
                const history = await this.$wire.usageHistory(this.range);
                if (number !== request) return;
                this.history = history;
                this.historyFailed = false;
            } catch {
                if (number !== request) return;
                this.historyFailed = true;
            }
            this.now = Date.now();
        },
    });
}
