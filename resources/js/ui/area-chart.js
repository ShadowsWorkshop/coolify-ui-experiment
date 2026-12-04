// Area chart (x-ui.area-chart, docs/ui/data.md#area-chart): lines over time on one value axis, drawn as SVG by the
// page (no chart library). Each line has an opaque tinted fill (its color on the card background, the highest line
// at the back, so each band keeps its own color), smooth curves that never overshoot a sample, gaps where data is
// missing, a time axis that steps evenly to "now", and a hover that follows the pointer: a crosshair on a sample of
// the densest line and every line's value at that time.
//
// The page gives the data through `source`. Each hook is called with the chart as `this`, so it can read the page's
// own state (see withChartData()):
//   lines()        the lines to draw, in their fixed order: [{ key, name }]
//   samples(key)   the samples of a line, sorted by time: [[timestampMs, value], …]
//   live(key)      the newest value outside the samples, or null: { at: timestampMs, value }
//   range()        the time range in ms (the chart can start later, where the samples start)
//   ready()        false while the first samples load (default: true)
//   failed()       true when the samples could not load (default: false)
//   amount(key, v) the amount behind a value for the hover, such as "1.4 GB of 3.8 GB" (default: '')
//   caption(key)   hover text of a legend item, such as "2 cores" (default: '')
//   init(), destroy()  the page's own setup and cleanup
// Options: yMax (100, or a function of the chart: a scale that follows the data), yTicks ([0, 25, 50, 75, 100]; with
// a yMax function: quarters of it), yLabel(v) ("50%"), valueLabel(v) ("37%"), labelWidth (34 px), fullRange (false:
// the axis starts where the samples start; true: it always shows the whole range, as a time range picker asks).
// Line colors come from CSS: --area-line-<key> on the card (or above it).

// The steps of the time axis (minutes): the chart takes the smallest one that gives at most 6 steps, so the labels
// are round ("4m ago", "now").
const STEPS_MIN = [1, 2, 5, 10, 15, 30, 60, 120, 180, 360, 720, 1440, 2880, 7200, 10080];
// Room for the time labels under the plot, and above the plot for half the top value label.
const AXIS_HEIGHT = 22;
const PLOT_TOP = 16;

/** The axis step (ms) for a range (ms): the smallest round step that gives at most 6 steps. */
export function axisStep(range) {
    const minutes = range / 60000;
    const step = STEPS_MIN.find((candidate) => minutes / candidate <= 6) ?? STEPS_MIN[STEPS_MIN.length - 1];
    return step * 60000;
}

/** A color as [r, g, b] (0-255) from "#rrggbb", "rgb(…)" / "rgba(…)" or "color(srgb r g b / a)" (0-1 channels). */
export function rgbOf(color) {
    const hex = /^#([0-9a-f]{6})$/i.exec(color.trim());
    if (hex) return [0, 2, 4].map((at) => parseInt(hex[1].slice(at, at + 2), 16));
    const parts = (color.replace(/^color\(srgb/, '').match(/[\d.]+/g) ?? ['0', '0', '0']).slice(0, 3).map(Number);
    return color.startsWith('color(') ? parts.map((value) => value * 255) : parts;
}

/** The alpha of a computed color: "rgba(…, a)", "color(… / a)", else 1. */
export function alphaOf(color) {
    const slash = /\/\s*([\d.]+)\s*\)$/.exec(color);
    if (slash) return Number(slash[1]);
    return color.startsWith('rgba') ? Number(color.match(/[\d.]+/g)?.[3] ?? 1) : 1;
}

/** `share` of `color` over `surface`, as an opaque hex color (the tint of an area fill). */
export function tint(color, surface, share) {
    const [a, b] = [rgbOf(color), rgbOf(surface)];
    return '#' + a.map((value, index) => Math.round(value * share + b[index] * (1 - share)).toString(16).padStart(2, '0')).join('');
}

// The background a chart sits on: the first ancestor with an opaque background.
function surfaceOf(element) {
    for (let node = element; node; node = node.parentElement) {
        const background = getComputedStyle(node).backgroundColor;
        if (background && background !== 'transparent' && alphaOf(background) > 0.9) return background;
    }
    return document.documentElement.classList.contains('dark') ? '#181818' : '#ffffff';
}

/**
 * The points of a line from `min` on; a line that started before min starts at min with the value it had then, so it
 * does not spill out of the chart on the left.
 */
export function clip(points, min) {
    const before = points.filter((point) => point[0] < min);
    const inside = points.filter((point) => point[0] >= min);
    return before.length > 0 ? [[min, before[before.length - 1][1]], ...inside] : inside;
}

/** The point of a sorted line nearest to a time (binary search). */
export function nearestPoint(points, time) {
    let low = 0;
    let high = points.length - 1;
    while (high - low > 1) {
        const middle = (low + high) >> 1;
        if (points[middle][0] < time) low = middle;
        else high = middle;
    }
    return Math.abs(points[low][0] - time) <= Math.abs(points[high][0] - time) ? points[low] : points[high];
}

/**
 * The longest step between two samples that is not missing data: three times the usual interval of the line (at
 * least 30 s), measured on the samples only, never on the points the chart adds (the left edge, the live value, now).
 * So a line kept every few minutes stays one line, and a stop of the collector is a gap. With fewer than two
 * intervals there is no usual interval: nothing counts as a gap.
 */
export function gapOf(samples) {
    if (samples.length < 3) return Infinity;
    const intervals = samples.slice(1).map((point, index) => point[0] - samples[index][0]).sort((a, b) => a - b);
    return Math.max(30000, intervals[intervals.length >> 1] * 3);
}

/** The parts of a line without missing data: a new part starts where two points are further apart than `gap`. */
export function segmentsOf(points, gap) {
    if (points.length < 2) return points.length ? [points] : [];
    const segments = [[points[0]]];
    for (let index = 1; index < points.length; index++) {
        if (points[index][0] - points[index - 1][0] > gap) segments.push([]);
        segments[segments.length - 1].push(points[index]);
    }
    return segments;
}

/** The value of a sorted line at a time, between its two neighbouring samples; null outside the line. */
export function valueAt(points, time) {
    if (points.length === 0 || time < points[0][0] || time > points[points.length - 1][0]) return null;
    const after = points.findIndex((point) => point[0] >= time);
    if (after <= 0) return points[Math.max(after, 0)][1];
    const [t0, v0] = points[after - 1];
    const [t1, v1] = points[after];
    return t1 === t0 ? v1 : v0 + ((v1 - v0) * (time - t0)) / (t1 - t0);
}

/**
 * A smooth SVG path through screen points that never overshoots them (monotone cubic, Fritsch-Carlson), so a peak
 * in the line is a real value.
 */
export function smoothPath(points) {
    if (points.length < 2) return '';
    const n = points.length;
    const slopes = [];
    for (let i = 0; i < n - 1; i++) {
        const dx = points[i + 1][0] - points[i][0];
        slopes.push(dx === 0 ? 0 : (points[i + 1][1] - points[i][1]) / dx);
    }
    const tangents = [slopes[0]];
    for (let i = 1; i < n - 1; i++) {
        tangents.push(slopes[i - 1] * slopes[i] <= 0 ? 0 : (slopes[i - 1] + slopes[i]) / 2);
    }
    tangents.push(slopes[n - 2]);
    for (let i = 0; i < n - 1; i++) {
        if (slopes[i] === 0) {
            tangents[i] = 0;
            tangents[i + 1] = 0;
            continue;
        }
        const a = tangents[i] / slopes[i];
        const b = tangents[i + 1] / slopes[i];
        const h = Math.hypot(a, b);
        if (h > 3) {
            tangents[i] = (3 / h) * a * slopes[i];
            tangents[i + 1] = (3 / h) * b * slopes[i];
        }
    }
    const round = (value) => Math.round(value * 10) / 10;
    let d = `M${round(points[0][0])},${round(points[0][1])}`;
    for (let i = 0; i < n - 1; i++) {
        const dx = (points[i + 1][0] - points[i][0]) / 3;
        d += `C${round(points[i][0] + dx)},${round(points[i][1] + tangents[i] * dx)} ${round(points[i + 1][0] - dx)},${round(points[i + 1][1] - tangents[i + 1] * dx)} ${round(points[i + 1][0])},${round(points[i + 1][1])}`;
    }
    return d;
}

/** A distance from the right edge of the chart as a label: "now", "4m ago", "1h ago", "2d ago". */
export function agoLabel(ms) {
    const minutes = Math.round(ms / 60000);
    if (minutes <= 0) return 'now';
    if (minutes >= 1440 && minutes % 1440 === 0) return `${minutes / 1440}d ago`;
    return minutes >= 60 && minutes % 60 === 0 ? `${minutes / 60}h ago` : `${minutes}m ago`;
}

const escapeText = (text) => String(text).replace(/[&<>"]/g, (character) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' })[character]);

/** The Alpine data of x-ui.area-chart: see the comment at the top of this file. */
export function uiAreaChart(source = {}, options = {}) {
    const yMaxOption = options.yMax ?? 100;
    const yTicksOption = options.yTicks ?? null;
    const yLabel = options.yLabel ?? ((value) => `${value}%`);
    const valueLabel = options.valueLabel ?? ((value) => `${Math.round(value)}%`);
    const labelWidth = options.labelWidth ?? 34;
    const fullRange = options.fullRange ?? false;
    let clock = null;
    let themeObserver = null;
    let resizeObserver = null;
    // A hook of the source, called with the chart as `this`, or its default.
    const hook = (name, fallback) => (chart, ...args) => (source[name] ? source[name].apply(chart, args) : fallback);
    const lines = hook('lines', []);
    const samples = (chart, key) => hook('samples', [])(chart, key) ?? [];
    const live = hook('live', null);
    const range = hook('range', 3600000);
    const ready = hook('ready', true);
    const failed = hook('failed', false);
    const amount = hook('amount', '');
    const caption = hook('caption', '');
    return {
        width: 0,
        height: 0,
        now: Date.now(),
        // The theme, so the tints follow a theme change.
        theme: 0,
        // The pointer over the plot (its x in the chart), or null; the next one and its animation frame.
        pointer: null,
        nextPointer: null,
        frame: null,
        // The ids of the gradients of this chart.
        uid: `area-chart-${Math.random().toString(36).slice(2, 10)}`,
        init() {
            // "now" moves on, so the lines reach the right edge as time passes.
            clock = setInterval(() => {
                this.now = Date.now();
            }, 5000);
            themeObserver = new MutationObserver(() => this.theme++);
            themeObserver.observe(document.documentElement, { attributes: true, attributeFilter: ['class'] });
            resizeObserver = new ResizeObserver(([entry]) => {
                this.width = entry.contentRect.width;
                this.height = entry.contentRect.height;
            });
            resizeObserver.observe(this.$refs.canvas);
            source.init?.call(this);
        },
        destroy() {
            clearInterval(clock);
            themeObserver?.disconnect();
            resizeObserver?.disconnect();
            source.destroy?.call(this);
        },
        get loading() {
            return !ready(this);
        },
        get loadFailed() {
            return Boolean(failed(this));
        },
        // Nothing to draw: no samples for any line (after loading).
        get empty() {
            return Boolean(ready(this)) && !lines(this).some((line) => samples(this, line.key).length > 0);
        },
        // The legend: every line with its color, its newest value and its caption.
        get legend() {
            return lines(this).map((line) => {
                const newest = live(this, line.key)?.value ?? samples(this, line.key).at(-1)?.[1];
                return { ...line, color: `var(--area-line-${line.key})`, value: newest == null ? '—' : valueLabel(newest), caption: caption(this, line.key) };
            });
        },
        // The line color from CSS. A read while the chart is out of the page (a Livewire update around it) gives an
        // empty value: then the last color stays, so the lines never turn grey.
        lineColor(key) {
            const color = getComputedStyle(this.$refs.canvas).getPropertyValue(`--area-line-${key}`).trim();
            this.colors ??= {};
            if (color) this.colors[`${key}:${this.theme}`] = color;
            return color || this.colors[`${key}:${this.theme}`] || '';
        },
        // Everything the SVG needs: the plot box, the axes and the lines (data, parts, paths, colors).
        get chart() {
            void this.theme;
            const { width, height, now } = this;
            if (!width || !height || !ready(this)) return null;
            const shown = lines(this);
            const full = range(this);
            const step = axisStep(full);
            // The axis starts at the first sample (samples can be shorter than the range), back to a whole step, so
            // the chart has no empty part and the labels stay round.
            const first = Math.min(...shown.map((line) => samples(this, line.key)[0]?.[0] ?? now));
            const span = fullRange ? full : Math.min(full, Math.max(step, Math.ceil((now - first) / step) * step));
            const min = now - span;
            const box = { left: labelWidth, right: width, top: PLOT_TOP, bottom: height - AXIS_HEIGHT };
            const x = (time) => box.left + ((time - min) / span) * (box.right - box.left);
            const yMax = typeof yMaxOption === 'function' ? yMaxOption.call(this) || 100 : yMaxOption;
            const yTicks = yTicksOption ?? [0, 0.25, 0.5, 0.75, 1].map((share) => Math.round(yMax * share * 100) / 100);
            const y = (value) => box.bottom - (Math.max(0, Math.min(yMax, value)) / yMax) * (box.bottom - box.top);
            const surface = surfaceOf(this.$refs.canvas);
            const drawn = shown.map((line) => {
                // Samples after now (a clock ahead of this browser) end at now.
                const own = samples(this, line.key).filter((point) => point[0] < now);
                const gap = gapOf(own);
                const data = clip(own, min);
                // The live value at the time it was read, when it is newer than the samples. Then the line runs on
                // to now at its newest value, so it always reaches the right edge; after a gap it starts a new part.
                const current = live(this, line.key);
                const last = data[data.length - 1];
                if (current && current.value != null && last && Math.min(now, current.at) > last[0] + 1000) data.push([Math.min(now, current.at), Number(current.value)]);
                const newest = data[data.length - 1];
                if (newest && newest[0] < now) data.push([now, newest[1]]);
                const segments = segmentsOf(data, gap).filter((segment) => segment.length > 1);
                const shapes = segments.map((segment) => {
                    const points = segment.map(([time, value]) => [x(time), y(value)]);
                    const path = smoothPath(points);
                    return { path, area: `${path}L${points[points.length - 1][0]},${box.bottom}L${points[0][0]},${box.bottom}Z` };
                });
                const color = this.lineColor(line.key);
                const average = data.length ? data.reduce((sum, point) => sum + point[1], 0) / data.length : 0;
                return {
                    ...line, data, segments, color, average,
                    path: shapes.map((shape) => shape.path).join(''),
                    area: shapes.map((shape) => shape.area).join(''),
                    top: tint(color, surface, 0.4), bottom: tint(color, surface, 0.06),
                };
            });
            // The fills are opaque tints, so the highest line is drawn first (at the back) and each lower one over it.
            const layers = [...drawn].sort((a, b) => b.average - a.average);
            const count = Math.round(span / step);
            const ticks = Array.from({ length: count + 1 }, (_, index) => {
                const time = now - index * step;
                // The first label starts at the plot, "now" ends at its right edge, the others are centered.
                const anchor = index === 0 ? 'end' : index === count ? 'start' : 'middle';
                return { x: x(time), label: agoLabel(now - time), anchor };
            });
            return { box, layers, drawn, ticks, yTicks: yTicks.map((value) => ({ y: y(value), label: yLabel(value) })), x, y, min, span };
        },
        // The SVG of the chart (grid, values, areas, lines, time labels), as markup for x-html.
        get svg() {
            const chart = this.chart;
            if (!chart) return '';
            const { box, layers, ticks } = chart;
            const grid = chart.yTicks.map((tick) => `<line class="ui-area-chart-grid" x1="${box.left}" x2="${box.right}" y1="${tick.y}" y2="${tick.y}"></line><text class="ui-area-chart-tick" x="0" y="${tick.y}" dominant-baseline="middle">${escapeText(tick.label)}</text>`).join('');
            const gradients = layers.map((layer) => `<linearGradient id="${this.uid}-${layer.key}" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="${layer.top}"></stop><stop offset="1" stop-color="${layer.bottom}"></stop></linearGradient>`).join('');
            const areas = layers.map((layer) => (layer.area ? `<path d="${layer.area}" fill="url(#${this.uid}-${layer.key})"></path>` : '')).join('');
            const strokes = layers.map((layer) => (layer.path ? `<path class="ui-area-chart-line" d="${layer.path}" stroke="${layer.color}"></path>` : '')).join('');
            const labels = ticks.map((tick) => `<text class="ui-area-chart-tick" x="${tick.x}" y="${box.bottom + 16}" text-anchor="${tick.anchor}">${escapeText(tick.label)}</text>`).join('');
            return `<defs>${gradients}</defs>${grid}${areas}${strokes}${labels}`;
        },
        // The hover: the time under the pointer, snapped to a sample of the densest line, and every line's value at
        // that time (between its own samples, so a sparse line has its marker on the crosshair too; none in a gap).
        get hover() {
            const chart = this.chart;
            if (this.pointer === null || !chart) return null;
            const { box, drawn, x, y, min, span } = chart;
            const withData = drawn.filter((line) => line.segments.length > 0);
            if (withData.length === 0) return null;
            const px = Math.max(box.left, Math.min(box.right, this.pointer));
            const dense = withData.reduce((a, b) => (b.data.length > a.data.length ? b : a));
            const pointerTime = min + ((px - box.left) / (box.right - box.left)) * span;
            const sample = nearestPoint(dense.data, pointerTime)[0];
            // Inside a gap of the densest line, the crosshair stays at the pointer (no sample to snap to).
            const time = Math.abs(sample - pointerTime) > 60000 ? pointerTime : sample;
            const rows = withData.map((line) => {
                const segment = line.segments.find((part) => time >= part[0][0] && time <= part[part.length - 1][0]);
                const value = segment ? valueAt(segment, time) : null;
                return value === null ? null : { ...line, value, label: valueLabel(value), cy: y(value), amount: amount(this, line.key, value) };
            }).filter(Boolean);
            const cx = x(time);
            return { cx, time, rows, flip: cx > box.left + (box.right - box.left) * 0.6, top: box.top, height: box.bottom - box.top };
        },
        // The pointer, once per frame: the hover follows it smoothly without work on every pointer event.
        move(event) {
            this.nextPointer = event.clientX - this.$refs.canvas.getBoundingClientRect().left;
            if (this.frame) return;
            this.frame = requestAnimationFrame(() => {
                this.frame = null;
                this.pointer = this.nextPointer;
            });
        },
        timeText(timestamp) {
            // A range of days needs the date. The "Chart times" option of the Appearance page adds the UTC time.
            const options = (this.chart?.span ?? 0) > 86400000
                ? { month: 'short', day: 'numeric', hour: '2-digit', minute: '2-digit' }
                : { hour: '2-digit', minute: '2-digit', second: '2-digit' };
            const text = new Date(timestamp).toLocaleString([], options);
            return localStorage.getItem('chartTimes') === 'utc'
                ? `${text} · ${new Date(timestamp).toLocaleString([], { ...options, timeZone: 'UTC' })} UTC`
                : text;
        },
    };
}

/**
 * The chart with page state added: copies the properties of `extra` (getters stay getters) onto the chart, so a page
 * keeps its own data and the chart in one Alpine component, and the source hooks can read both through `this`.
 */
export function withChartData(chart, extra) {
    return Object.defineProperties(chart, Object.getOwnPropertyDescriptors(extra));
}

if (typeof window !== 'undefined') {
    document.addEventListener('alpine:init', () => {
        window.Alpine.data('uiAreaChart', uiAreaChart);
    });
}
