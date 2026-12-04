// Proxy › Metrics (resources/views/livewire/server/proxy/metrics.blade.php): one loop asks the server for the lines
// every 5 s while Live is on and the tab is visible (Livewire `series`, a sample of the Traefik process); every chart
// reads them from the store `proxyMetrics`, so one answer updates all charts.
import { uiAreaChart } from './ui/area-chart.js';
import { byteText, usageAmount } from './server-usage.js';

const EVERY = 5000;
const WINDOW = 15 * 60000;

// 512 B, 3.4 KB, 12 MB, 1.2 GB (no "0 KB" for a quiet proxy).
export function bytesText(bytes) {
    const value = Math.max(0, Number(bytes) || 0);
    if (value >= 1073741824) return `${(value / 1073741824).toFixed(1)} GB`;
    if (value >= 1048576) return `${(value / 1048576).toFixed(value >= 10485760 ? 0 : 1)} MB`;
    if (value >= 1024) return `${(value / 1024).toFixed(value >= 10240 ? 0 : 1)} KB`;
    return `${Math.round(value)} B`;
}

// The top of the axis: the next round step (1, 2, 4, 8 × 10^n: its quarters are round too) over the highest value with
// 10 % room, at least `floor`.
export function niceMax(top, floor = 1) {
    if (!(top > 0)) return floor;
    const target = top / 0.9;
    const power = 10 ** Math.floor(Math.log10(target));
    const step = [1, 2, 4, 8, 10].map((share) => share * power).find((value) => value >= target);
    return Math.max(floor, step);
}

// A byte scale: the round step in its unit (KB, MB, GB), so the ticks read 20 / 40 / 60 / 80 MB.
export function niceBytes(top, floor = 1024) {
    if (!(top > 0)) return floor;
    const unit = 1024 ** Math.max(1, Math.min(3, Math.floor(Math.log(top / 0.9) / Math.log(1024))));
    return Math.max(floor, niceMax(top / unit) * unit);
}

// The ticks of a byte axis in one unit, the unit of its top (0 / 512 KB / 1 MB would mix units): 0, 0.5, 1, 1.5, 2 MB.
export function byteTicks(top) {
    const units = [[1073741824, 'GB'], [1048576, 'MB'], [1024, 'KB']];
    const [size, name] = units.find(([unit]) => top >= unit) ?? [1, 'B'];
    return (value) => (value === 0 ? '0' : `${Number((value / size).toFixed(2))} ${name}`);
}

export const FORMATS = {
    percent: { label: (v) => `${v < 10 ? Number(v).toFixed(1) : Math.round(v)}%`, axis: (v) => `${v}%`, width: 34, floor: 4 },
    bytes: { label: bytesText, axis: bytesText, width: 50, floor: 1024, max: niceBytes },
    rate: { label: (v) => `${bytesText(v)}/s`, axis: bytesText, width: 50, floor: 1024, max: niceBytes },
    count: { label: (v) => (Number.isInteger(v) ? v.toLocaleString() : Number(v).toFixed(1)), axis: (v) => `${v}`, width: 34, floor: 4 },
};

export function proxyMetrics() {
    let timer = null;
    let request = 0;
    return {
        live: true,
        updated: null,
        now: Date.now(),
        init() {
            this.fetch();
            timer = setInterval(() => {
                this.now = Date.now();
                if (document.visibilityState !== 'visible') return;
                // Live: every 5 s while Live is on. The history gets a value a minute: every 30 s is enough.
                const history = window.Alpine.store('proxyMetrics').data?.live === false;
                if (history ? this.now - (this.updated ?? 0) >= 30000 : this.live) this.fetch();
            }, EVERY);
            this.$wire.$watch('range', () => {
                window.Alpine.store('proxyMetrics').data = null;
                this.fetch();
            });
        },
        destroy() {
            clearInterval(timer);
        },
        get updatedText() {
            if (!this.updated) return 'Waiting for the first value';
            const seconds = Math.max(0, Math.round((this.now - this.updated) / 1000));
            return seconds < 5 ? 'Updated now' : `Updated ${seconds} s ago`;
        },
        async fetch() {
            const number = ++request;
            const store = window.Alpine.store('proxyMetrics');
            try {
                const data = await this.$wire.series();
                if (number !== request) return;
                store.data = data;
                store.failed = false;
                this.updated = Date.now();
                this.now = this.updated;
            } catch {
                if (number !== request) return;
                store.failed = true;
            }
        },
    };
}

// The text after a value in the hover and the legend, as the Overview chart: CPU in millicores or cores of the server,
// memory against the server's memory ("of 3.8 GB"). totals: { cpu: cores, memory: bytes }.
export function metricAmount(key, value, totals = {}) {
    if (key === 'cpu') return usageAmount('cpu', value, totals);
    if (key === 'memory' && totals.memory) return `of ${byteText(totals.memory)}`;
    return '';
}

// lines: [{ key, name }]; kind: percent | bytes | rate | count (the labels and the axis scale); totals: as metricAmount.
export function proxyMetricChart(lines, kind = 'count', totals = {}) {
    const format = FORMATS[kind] ?? FORMATS.count;
    const store = () => window.Alpine.store('proxyMetrics');
    // The axis top of the last draw: a byte axis labels its ticks in the unit of the top.
    let top = 0;
    return uiAreaChart(
        {
            lines: () => lines,
            samples: (key) => store().data?.[key] ?? [],
            range: () => store().data?.window ?? WINDOW,
            ready: () => store().data !== null,
            failed: () => store().failed,
            amount: (key, value) => metricAmount(key, value, totals),
            caption(key) {
                const newest = store().data?.[key]?.at(-1)?.[1];
                return newest == null ? '' : metricAmount(key, newest, totals);
            },
        },
        {
            yMax() {
                const highest = Math.max(0, ...lines.flatMap((line) => (store().data?.[line.key] ?? []).map((point) => point[1])));
                top = (format.max ?? niceMax)(highest, format.floor);
                return top;
            },
            yLabel: (value) => (format.max ? byteTicks(top)(value) : format.axis(value)),
            valueLabel: format.label,
            labelWidth: format.width,
            // The chosen range on the axis, also while the history is shorter (a new server: the first hours).
            fullRange: true,
        },
    );
}

if (typeof window !== 'undefined') {
    document.addEventListener('alpine:init', () => {
        window.Alpine.store('proxyMetrics', { data: null, failed: false });
    });
}
