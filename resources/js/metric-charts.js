// Charts fed by a Livewire event (server, resource and fleet metrics, traffic analytics): metricChart() is the Alpine
// data of an x-ui.area-chart, uiSparkline() of a live x-ui.chart.sparkline. The component sends its data with
// `refreshChartData-…`; each chart takes what it needs from that payload.
import { uiAreaChart, withChartData } from './ui/area-chart.js';
import { FORMATS, bytesText, byteTicks, niceMax } from './proxy-metrics.js';

// A time from the server as ms: seconds, ms, or a date text.
export function toMs(time) {
    if (typeof time === 'string' && !/^\d+$/.test(time)) return Date.parse(time);
    const value = Number(time);
    return value < 1e12 ? value * 1000 : value;
}

// A range as ms: minutes (a number), or "30m", "24h", "7d".
export function rangeMs(range) {
    if (typeof range === 'number') return range * 60000;
    const [, amount, unit] = /^(\d+)([mhd])$/.exec(String(range)) ?? [];
    return amount ? amount * { m: 60000, h: 3600000, d: 86400000 }[unit] : 3600000;
}

const dig = (object, path) => path.split('.').reduce((value, key) => value?.[key], object);
const payloadOf = (event) => (Array.isArray(event) ? event[0] : event);

// The samples of a line, sorted: `field` holds [[time, value], …], or the values of the times in `times`.
export function pointsOf(payload, { field, times, scale = 1 }) {
    const values = dig(payload, field) ?? [];
    const stamps = times ? dig(payload, times) ?? [] : null;
    return values
        .map((item, index) => (stamps ? [toMs(stamps[index]), Number(item) * scale] : [toMs(item[0]), Number(item[1]) * scale]))
        .filter(([time, value]) => Number.isFinite(time) && Number.isFinite(value))
        .sort((a, b) => a[0] - b[0]);
}

// event: the Livewire event. lines: [{ key, name, field, times?, scale? }]. kind: percent | bytes | rate | count.
// range: the Livewire property of the time range. initial: the payload of the first paint. emptyWhenZero: only zeros
// are "no data".
export function metricChart({ event, lines, kind = 'count', range = 'interval', initial = null, emptyWhenZero = false }) {
    const format = FORMATS[kind] ?? FORMATS.count;
    const shown = lines.map(({ key, name }) => ({ key, name }));
    let top = 0;
    let stop = null;
    const seriesOf = (payload) => Object.fromEntries(lines.map((line) => {
        const points = pointsOf(payload, line);
        return [line.key, emptyWhenZero && !points.some((point) => point[1] > 0) ? [] : points];
    }));
    return withChartData(uiAreaChart({
        lines: () => shown,
        samples(key) { return this.series?.[key] ?? []; },
        range() { return rangeMs(this.$wire[range]); },
        ready() { return this.series !== null; },
        init() {
            stop = window.Livewire.on(event, (payload) => { this.series = seriesOf(payloadOf(payload)); });
        },
        destroy() { stop?.(); },
    }, {
        yMax() {
            const highest = Math.max(0, ...Object.values(this.series ?? {}).flat().map((point) => point[1]));
            top = (format.max ?? niceMax)(highest, format.floor);
            return top;
        },
        yLabel: (value) => (format.max ? byteTicks(top)(value) : format.axis(value)),
        valueLabel: format.label,
        labelWidth: format.width,
        fullRange: true,
    }), { series: initial ? seriesOf(initial) : null });
}

const SPARK_FORMATS = {
    percent: (value) => `${Number(value).toFixed(1)}%`,
    bytes: bytesText,
    ms: (value) => `${Math.round(value).toLocaleString()} ms`,
    number: (value) => Math.round(value).toLocaleString(),
};

// The points of a sparkline in a box of 100 × height, from zero up to its highest value.
export function sparkPoints(values, height) {
    const top = Math.max(0, ...values) || 1;
    return values.map((value, index) => [
        values.length > 1 ? (index / (values.length - 1)) * 100 : 50,
        height - 2 - (Math.max(0, value) / top) * (height - 4),
    ]);
}

export function uiSparkline({ initial = [], categories = [], event = '', key = '', format = 'number', label = 'Value', height = 36 }) {
    let stop = null;
    const text = SPARK_FORMATS[format] ?? SPARK_FORMATS.number;
    return {
        values: initial.map(Number),
        times: categories,
        index: null,
        tipX: 0,
        tipY: 0,
        init() {
            if (!event) return;
            stop = window.Livewire.on(event, (payload) => {
                const data = payloadOf(payload);
                if (!Array.isArray(data?.[key])) return;
                this.values = data[key].map(Number);
                this.times = data.sparkCategories ?? data.timeSeries?.categories ?? this.times;
                this.index = null;
            });
        },
        destroy() { stop?.(); },
        get points() { return sparkPoints(this.values, height); },
        get line() { return this.points.map((point) => point.map((number) => number.toFixed(2)).join(',')).join(' '); },
        get area() { return this.points.length > 1 ? `0,${height} ${this.line} 100,${height}` : ''; },
        get summary() { return `${label}: ${text(this.values.at(-1) ?? 0)}`; },
        get dot() {
            const point = this.points[this.index];
            return point ? `left: ${point[0]}%; top: ${point[1]}px` : 'display: none';
        },
        get tipValue() { return this.index === null ? '' : `${label}: ${text(this.values[this.index])}`; },
        get tipTime() {
            const time = this.times[this.index];
            return time == null ? '' : new Date(toMs(time)).toLocaleString(undefined, { month: 'short', day: 'numeric', hour: '2-digit', minute: '2-digit' });
        },
        hover(pointer) {
            const box = this.$el.getBoundingClientRect();
            if (this.values.length === 0 || box.width === 0) return;
            this.index = Math.max(0, Math.min(this.values.length - 1, Math.round(((pointer.clientX - box.left) / box.width) * (this.values.length - 1))));
            this.tipX = pointer.clientX;
            this.tipY = box.bottom + 6;
        },
    };
}
