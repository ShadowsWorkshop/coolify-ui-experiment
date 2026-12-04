// Deployment page › Resource usage (UX experiment): draws what the deployment uses on its server (CPU and memory
// lanes on the time axis of Timing, --axis) and moves it every frame while the deployment runs.
//
// The samples come from the page render (data-usage, also after each refresh) and, while it runs, each new sample at
// once over Reverb (DeploymentUsageSampled on the private channel of the deployment). While it runs:
// - the line starts at zero at the start of the deployment (it used nothing before it started) and its tip is always
//   at "now" on the clock of the server, as the now line of Timing, so it moves at an even speed and never waits for
//   a sample;
// - the value at the tip glides to the newest sample, and a new sample enters the line at the value the tip had and
//   glides to its real value, so nothing jumps when a sample arrives;
// - the scale of each lane glides to the next round step over its peak.
import { nearestPoint, smoothPath, valueAt } from './ui/area-chart.js';

const MB = 1048576;
const LANES = ['cpu', 'memory'];
// The time (ms) in which a value covers most of the way to its target.
const GLIDE = 170;

/** A value on its way to a target, `elapsed` ms later: it covers a fixed share of the rest in a fixed time. */
export function glide(current, target, elapsed, time = GLIDE) {
    return current + (target - current) * (1 - Math.exp(-elapsed / time));
}

/** A time on the axis as text: "850ms", "2.5s", "1m 5.5s" (as Timing). */
export function formatSpan(ms) {
    if (ms < 1000) return Math.round(ms) + 'ms';
    const seconds = (value) => (Math.round(value * 10) / 10).toFixed(1).replace(/\.0$/, '') + 's';
    if (ms < 60000) return seconds(ms / 1000);

    return Math.floor(ms / 60000) + 'm ' + seconds((ms % 60000) / 1000);
}

/** Bytes as text: "512 MB", "1.4 GB". */
export function formatBytes(bytes) {
    if (bytes >= 1073741824) return (bytes / 1073741824).toFixed(1).replace(/\.0$/, '') + ' GB';

    return Math.round(bytes / MB) + ' MB';
}

/** A CPU share as text: "7.5%", "42%". */
export function formatCpu(share) {
    return (share < 10 ? Math.round(share * 10) / 10 : Math.round(share)) + '%';
}

const format = { cpu: formatCpu, memory: formatBytes };

/** The top of the scale of a lane for a peak: the next round step over it (CPU: at most 100 %). */
export function scaleMax(lane, peak) {
    if (lane === 'cpu') return [10, 25, 50, 100].find((step) => step >= Math.max(peak * 1.15, 1)) ?? 100;
    const need = Math.max(peak * 1.2, 16 * MB) / MB;
    const step = [16, 32, 64, 128, 256, 512, 1024, 2048, 4096, 8192, 16384, 32768, 65536].find((size) => size >= need);

    return (step ?? Math.ceil(need / 16384) * 16384) * MB;
}

/** The step that ran at a time: the last one that started at or before it. Steps: [key, label, start, length]. */
export function stepAt(steps, time) {
    let found = null;
    for (const step of steps) {
        if (step[2] <= time) found = step;
    }

    return found;
}

/** The samples of the page render, with the newer samples that came over the push after them. */
export function mergeSeries(rendered, pushed) {
    if (rendered.length === 0) return pushed;
    const last = rendered[rendered.length - 1][0];

    return rendered.concat(pushed.filter((point) => point[0] > last));
}

/** The peak (value and time) and the average of points. */
export function statsOf(points) {
    if (points.length === 0) return { peak: null, average: null };
    let peak = points[0];
    let sum = 0;
    for (const point of points) {
        if (point[1] > peak[1]) peak = point;
        sum += point[1];
    }

    return { peak: { at: peak[0], value: peak[1] }, average: sum / points.length };
}

/** The points up to a time. */
export function pointsUntil(points, upTo) {
    if (points.length === 0 || points[points.length - 1][0] <= upTo) return points;

    return points.filter((point) => point[0] <= upTo);
}

/**
 * The points up to the end of the deployment: a line that goes on after the end (the sampler reads a moment longer)
 * is cut there, at the value it has there.
 */
export function pointsUntilEnd(points, end) {
    const kept = pointsUntil(points, end);
    if (kept === points || kept.length === 0 || kept[kept.length - 1][0] === end) return kept;
    const value = valueAt(points, end);

    return value === null ? kept : [...kept, [end, value]];
}

if (typeof document !== 'undefined') {
    document.addEventListener('alpine:init', () => {
        window.Alpine.data('depUsage', () => {
            // Not reactive: it changes every frame.
            const state = {
                text: null,
                origin: 0,
                // Server clock minus browser clock (ms). Each render and each sample gives an estimate that is too
                // small by its delay, so the largest one is the best (`skewBest`); `skew` glides to it, so a better
                // estimate does not make the tip jump.
                skew: null,
                skewBest: -Infinity,
                live: false,
                // The length of the deployment (ms): after its end the chart stops there.
                end: Infinity,
                total: null,
                cpus: null,
                steps: [],
                series: { cpu: [], memory: [], hostCpu: [], hostMemory: [] },
                // Per lane: the value at the tip, the samples that still glide to their value (time => shown value),
                // the top of the scale.
                tip: { cpu: 0, memory: 0 },
                gliding: { cpu: new Map(), memory: new Map() },
                max: { cpu: 10, memory: 16 * MB },
                lanes: {},
                frame: null,
                at: 0,
                textAt: 0,
                busyUntil: 0,
                pointer: null,
            };
            // Now on the axis of the deployment (ms since its start), or its end when it ended.
            const clock = () => (state.live ? Math.max(0, Date.now() + (state.skew ?? 0) - state.origin) : state.end);
            const visible = (points) => (state.live ? pointsUntil(points, clock()) : pointsUntilEnd(points, state.end));
            const learnClock = (serverTime) => {
                state.skewBest = Math.max(state.skewBest, serverTime - Date.now());
                state.skew ??= state.skewBest;
            };
            const write = (element, text) => {
                if (element && element.textContent !== text) element.textContent = text;
            };

            return {
                hover: null,
                init() {
                    for (const lane of LANES) {
                        const row = this.$root.querySelector(`[data-lane='${lane}']`);
                        const part = (name) => row.querySelector(`[data-u='${name}']`);
                        state.lanes[lane] = {
                            plot: part('plot'), line: part('line'), area: part('area'), head: part('head'), peak: part('peak'),
                            main: part('main'), label: part('main-label'), sub: part('sub'), top: part('y-top'), mid: part('y-mid'),
                        };
                    }
                    this.read(false);
                    this.syncAxis();
                    // A refresh brings the samples again, the steps and the axis.
                    this.unhook = window.Livewire?.hook('morphed', () => {
                        this.read(true);
                        this.syncAxis();
                        this.wake(1200);
                    });
                    this.resize = new ResizeObserver(() => this.wake(200));
                    this.resize.observe(this.$root);
                    const uuid = this.$root.dataset.uuid;
                    if (window.Echo && uuid) {
                        this.onSample = (sample) => this.push(sample);
                        this.channel = window.Echo.private('deployment.' + uuid);
                        this.channel.listen('DeploymentUsageSampled', this.onSample);
                    }
                    this.wake(1200);
                },
                destroy() {
                    this.unhook?.();
                    this.resize?.disconnect();
                    this.channel?.stopListening('DeploymentUsageSampled', this.onSample);
                    if (state.frame) cancelAnimationFrame(state.frame);
                    state.frame = null;
                },
                // The samples of the page render. Samples that the push brought after them stay. `enter`: samples
                // that are new glide in from the tip (not on the first read: the chart is drawn as it is).
                read(enter) {
                    const text = this.$root.dataset.usage;
                    if (!text || text === state.text) return;
                    const data = JSON.parse(text);
                    state.text = text;
                    state.origin = data.origin;
                    learnClock(data.now);
                    state.live = data.live;
                    state.end = data.w > 1 ? data.w : Infinity;
                    state.total = data.total;
                    state.cpus = data.cpus;
                    state.steps = data.steps;
                    for (const name of Object.keys(state.series)) {
                        const known = state.series[name].at(-1)?.[0] ?? -1;
                        state.series[name] = mergeSeries(data[name] ?? [], state.series[name]);
                        if (enter && state.live && state.gliding[name]) {
                            for (const point of state.series[name]) {
                                if (point[0] > known) state.gliding[name].set(point[0], state.tip[name]);
                            }
                        }
                    }
                },
                // A sample from the push: its time is ms since the epoch, the chart counts from the start.
                push(sample) {
                    const at = sample.at - state.origin;
                    learnClock(sample.at);
                    for (const name of Object.keys(state.series)) {
                        const points = state.series[name];
                        if (sample[name] == null || at <= (points.at(-1)?.[0] ?? -1)) continue;
                        points.push([at, sample[name]]);
                        state.gliding[name]?.set(at, state.tip[name]);
                    }
                    this.wake(0);
                },
                // While a deployment runs, the Timing chart never makes its axis shorter (deployment-playhead.js):
                // take its length, so the two charts stay under each other.
                syncAxis() {
                    const axis = document.querySelector('[x-data="depPlayhead"]')?.style.getPropertyValue('--axis');
                    if (axis) this.$root.style.setProperty('--axis', axis);
                },
                // Draw every frame while something moves: the deployment runs, a value or a scale still glides, or
                // the axis or the size changes (for `ms` more).
                wake(ms) {
                    state.busyUntil = Math.max(state.busyUntil, performance.now() + ms);
                    if (state.frame) return;
                    state.at = performance.now();
                    const tick = (now) => {
                        const elapsed = Math.min(250, now - state.at);
                        state.at = now;
                        const gliding = this.draw(elapsed, now);
                        state.frame = state.live || gliding || now < state.busyUntil ? requestAnimationFrame(tick) : null;
                    };
                    state.frame = requestAnimationFrame(tick);
                },
                // One frame. Returns true while a value or a scale is still on its way.
                draw(elapsed, frameAt) {
                    const axis = Number(getComputedStyle(this.$root).getPropertyValue('--axis')) || 1;
                    if (state.skew !== null) state.skew = glide(state.skew, state.skewBest, elapsed, 450);
                    const now = clock();
                    const sizes = LANES.map((lane) => [state.lanes[lane].plot.clientWidth, state.lanes[lane].plot.clientHeight]);
                    const texts = frameAt - state.textAt > 140;
                    if (texts) state.textAt = frameAt;
                    let moving = false;
                    LANES.forEach((lane, index) => {
                        const parts = state.lanes[lane];
                        const [width, height] = sizes[index];
                        const real = visible(state.series[lane]);
                        const last = real[real.length - 1];
                        const stats = statsOf(real);
                        const target = scaleMax(lane, stats.peak?.value ?? 0);
                        state.max[lane] = glide(state.max[lane], target, elapsed, 240);
                        if (Math.abs(target - state.max[lane]) < target * 0.003) state.max[lane] = target;
                        else moving = true;
                        const max = state.max[lane];
                        const text = format[lane];

                        // The line: zero at the start, each sample (on its way to its value when it is new), then the tip
                        // at now.
                        state.tip[lane] = last ? glide(state.tip[lane], last[1], elapsed) : 0;
                        const gliding = state.gliding[lane];
                        const points = real.length === 0 || real[0][0] > 0 ? [[0, 0]] : [];
                        for (const [time, value] of real) {
                            let shown = value;
                            if (gliding.has(time)) {
                                shown = glide(gliding.get(time), value, elapsed);
                                if (Math.abs(value - shown) < max * 0.004) gliding.delete(time);
                                else gliding.set(time, shown);
                            }
                            points.push([time, shown]);
                        }
                        if (state.live && now > (last?.[0] ?? 0)) points.push([now, last ? state.tip[lane] : 0]);
                        if (!state.live) gliding.clear();
                        moving ||= gliding.size > 0;

                        const x = (time) => (time / axis) * width;
                        const y = (value) => height - (Math.min(value, max) / max) * height;
                        if (points.length > 1) {
                            const screen = points.map(([time, value]) => [x(time), y(value)]);
                            const path = smoothPath(screen);
                            parts.line.setAttribute('d', path);
                            parts.area.setAttribute('d', `${path}L${screen[screen.length - 1][0]},${height}L${screen[0][0]},${height}Z`);
                        } else {
                            parts.line.setAttribute('d', '');
                            parts.area.setAttribute('d', '');
                        }

                        const head = points[points.length - 1];
                        parts.head.hidden = !state.live;
                        if (state.live) parts.head.style.transform = `translate(${x(head[0])}px, ${y(head[1])}px) translate(-50%, -50%)`;
                        parts.peak.hidden = state.live || !stats.peak;
                        if (!state.live && stats.peak) {
                            parts.peak.style.transform = `translate(${x(stats.peak.at)}px, ${y(stats.peak.value)}px) translate(-50%, -50%)`;
                            parts.peak.classList.toggle('is-end', stats.peak.at / axis > 0.8);
                            parts.peak.classList.toggle('is-start', stats.peak.at / axis < 0.06);
                            write(parts.peak.firstElementChild, text(stats.peak.value));
                        }

                        // The numbers change a few times each second, not every frame, so they can be read.
                        if (!texts) return;
                        write(parts.top, text(target));
                        write(parts.mid, text(target / 2));
                        if (state.live) {
                            write(parts.main, text(Math.max(0, state.tip[lane])));
                            write(parts.label, 'now');
                            write(parts.sub, stats.peak ? 'Peak ' + text(stats.peak.value) : 'Starting');
                        } else if (stats.peak) {
                            write(parts.main, text(stats.peak.value));
                            write(parts.label, 'peak');
                            write(parts.sub, 'Average ' + text(stats.average) + (lane === 'cpu' && state.cpus ? ` of ${state.cpus} CPU${state.cpus > 1 ? 's' : ''}` : ''));
                        } else {
                            write(parts.main, '-');
                            write(parts.label, '');
                            write(parts.sub, 'No samples');
                        }
                    });
                    if (state.pointer !== null) this.point();

                    return moving;
                },
                move(event) {
                    state.pointer = event.clientX;
                    if (!state.frame) this.point();
                },
                leave() {
                    state.pointer = null;
                    this.hover = null;
                },
                // The hover: the sample under the pointer, the step that ran then, and the values of the deployment and
                // of the whole server at that time.
                point() {
                    const track = this.$root.querySelector('.dep-usage-track');
                    const dense = visible(state.series.cpu.length >= state.series.memory.length ? state.series.cpu : state.series.memory);
                    const box = track.getBoundingClientRect();
                    if (state.pointer === null || dense.length === 0 || state.pointer < box.left - 4) {
                        if (this.hover) this.hover = null;

                        return;
                    }
                    const axis = Number(getComputedStyle(this.$root).getPropertyValue('--axis')) || 1;
                    const at = nearestPoint(dense, Math.max(0, ((state.pointer - box.left) / box.width) * axis))[0];
                    const scale = Math.round(state.max.cpu * 10) + Math.round(state.max.memory / 1024);
                    if (this.hover?.at === at && this.hover.axis === axis && this.hover.scale === scale) return;
                    const step = stepAt(state.steps, at);
                    const place = (ms) => `calc(${Math.max(0, Math.round(ms))} * 100% / var(--axis))`;
                    const lane = (name, host, amount) => {
                        const value = valueAt(state.series[name], at);
                        if (value === null) return null;
                        const whole = valueAt(state.series[host], at);

                        return { top: `${100 - (Math.min(value, state.max[name]) / state.max[name]) * 100}%`, text: format[name](value), amount: whole === null ? '' : amount(whole) };
                    };
                    this.hover = {
                        at,
                        axis,
                        scale,
                        left: place(at),
                        flip: at / axis > 0.55,
                        time: formatSpan(at),
                        step: step ? { key: step[0], label: step[1], left: place(step[2]), width: place(step[3]) } : null,
                        cpu: lane('cpu', 'hostCpu', (whole) => `whole server ${formatCpu(whole)}`),
                        memory: lane('memory', 'hostMemory', (whole) => `whole server ${formatBytes(whole)}` + (state.total ? ` of ${formatBytes(state.total)}` : '')),
                    };
                },
            };
        });
    });
}
