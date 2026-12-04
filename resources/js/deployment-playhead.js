// Deployment page › Timing: the playhead. While a deployment runs, the now line, the bar of the running step (its part
// within the estimate and the part over it), its time, its difference with the estimate and the elapsed time move
// every frame from the clock. A push of the deployment (DeploymentProgressed over Reverb) moves it at once; the server
// render that follows (and the poll every 2 s) brings the steps and the axis length (--axis, animated in CSS). The values come from
// data attributes, because a poll morphs the element and keeps this component.
function format(ms) {
    if (ms < 1000) return Math.round(ms) + 'ms';
    const seconds = (value) => (Math.round(value * 10) / 10).toFixed(1).replace(/\.0$/, '') + 's';
    if (ms < 60000) return seconds(ms / 1000);

    return Math.floor(ms / 60000) + 'm ' + seconds((ms % 60000) / 1000);
}

// Parts that appear while the page is open (a notice, a step row) come in softly; the ones of the first paint do not.
const shownAt = () => window.__depShownAt ?? 0;
document.addEventListener('livewire:navigated', () => { window.__depShownAt = performance.now(); });
window.addEventListener('load', () => { window.__depShownAt ??= performance.now(); });
const late = () => performance.now() - shownAt() > 1200 && !window.matchMedia('(prefers-reduced-motion: reduce)').matches;

// A notice that appears: the card grows from its height without the notice (and with the closed title row it had) to
// its new height, in the same frame, so nothing below jumps; the notice fades in.
window.depReveal = (el) => {
    if (!late()) return;
    const section = el.closest('section');
    const header = section?.querySelector(':scope > header');
    if (!section || !header) return;
    const after = section.offsetHeight;
    el.style.display = 'none';
    header.classList.add('is-collapsed');
    const before = section.offsetHeight;
    el.style.display = '';
    header.classList.remove('is-collapsed');
    const easing = 'cubic-bezier(0.2, 0.8, 0.2, 1)';
    section.style.overflow = 'hidden';
    section.animate([{ height: before + 'px' }, { height: after + 'px' }], { duration: 450, easing }).onfinish = () => {
        section.style.overflow = '';
    };
    el.animate([{ opacity: 0, transform: 'translateY(-4px)' }, { opacity: 1, transform: 'none' }], { duration: 450, delay: 80, easing, fill: 'backwards' });
};

window.depEnter = (el) => {
    if (!late()) return;
    el.animate([
        { opacity: 0, transform: 'translateY(-6px)' },
        { opacity: 1, transform: 'none' },
    ], { duration: 360, easing: 'cubic-bezier(0.2, 0.8, 0.2, 1)' });
};

document.addEventListener('alpine:init', () => {
    window.Alpine.data('depPlayhead', () => ({
        frame: null,
        offset: null,
        serverNow: null,
        init() {
            const tick = () => {
                this.draw();
                this.frame = requestAnimationFrame(tick);
            };
            this.frame = requestAnimationFrame(tick);
            this.unhook = window.Livewire?.hook('morphed', () => this.draw());
            // The push of the deployment (DeploymentProgressed over Reverb): a step started, or the run ended. The chart
            // moves at once; the server render that follows replaces the guess with the real state.
            const uuid = this.$el.dataset.uuid;
            if (window.Echo && uuid) {
                this.onPush = (event) => this.push(event);
                this.channel = window.Echo.private('deployment.' + uuid);
                this.channel.listen('DeploymentProgressed', this.onPush);
                // Pushes sent before the subscription is ready (the first steps, while the page opens) are lost: catch up
                // at once when it is ready.
                this.channel.subscribed?.(() => {
                    this.synced = true;
                    clearInterval(this.catchUp);
                    if (this.$el.dataset.live === '1') this.$wire?.$call?.('polling');
                });
                // Until then, ask the server often: the first steps are short.
                this.catchUp = setInterval(() => {
                    if (this.synced || this.$el.dataset.live !== '1') return clearInterval(this.catchUp);
                    this.$wire?.$call?.('polling');
                }, 400);
            }
        },
        destroy() {
            cancelAnimationFrame(this.frame);
            clearInterval(this.catchUp);
            if (typeof this.unhook === 'function') this.unhook();
            this.channel?.stopListening('DeploymentProgressed', this.onPush);
        },
        // When each step started (ms on the axis), from the pushes and the renders: only ever learned, never undone, so
        // a render that left the server before the latest push cannot move the chart back.
        known: {},
        pendingEnd: null,
        push(event) {
            const origin = Number(this.$el.dataset.origin);
            if (event.at) this.offset = Math.max(this.offset ?? -Infinity, event.at - Date.now());
            // Only the first line of a step starts it (a step has several sentences).
            if (event.step && event.at) this.known[event.step] ??= event.at - origin;
            if (['finished', 'failed', 'cancelled-by-user'].includes(event.status)) {
                this.pendingEnd = (event.at ?? Date.now() + this.offset) - origin;
            }
        },
        // A position follows its target exactly while the target moves smoothly (a bar that grows with the clock). When
        // the target jumps (a poll brings the real state: a step ended earlier, the expected end moved), the jump turns
        // into an offset that a critically damped spring brings back to 0 in about 0.4 s: a slide, never a lag.
        last: 0,
        ease(el, key, target) {
            const state = (el.__ph ??= {});
            const s = (state[key] ??= { target, offset: 0, v: 0 });
            if (this.k >= 1) {
                s.target = target;
                s.offset = 0;
                s.v = 0;

                return target;
            }
            const step = target - s.target;
            // Smooth: at most the time of this frame (and a little), as a part that moves with the clock.
            if (Math.abs(step) > this.dt * 1.5 + 20) s.offset -= step;
            s.target = target;
            if (s.offset !== 0 || s.v !== 0) {
                const omega = 18;
                const dt = this.dt / 1000;
                s.v += (-omega * omega * s.offset - 2 * omega * s.v) * dt;
                s.offset += s.v * dt;
                if (Math.abs(s.offset) < 0.5 && Math.abs(s.v) < 5) {
                    s.offset = 0;
                    s.v = 0;
                }
            }

            return target + s.offset;
        },
        draw() {
            const root = this.$el;
            // The scale never shrinks while the page is open: the end of a run does not zoom the chart.
            const axis = Number(root.style.getPropertyValue('--axis'));
            if (axis && this.axisMax && axis < this.axisMax) root.style.setProperty('--axis', String(this.axisMax));
            else if (axis) this.axisMax = axis;
            const now = performance.now();
            const dt = this.last ? Math.min(50, now - this.last) : 16;
            this.last = now;
            this.dt = dt;
            this.k = window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 1 : 1 - Math.pow(0.1, dt / 450);
            const pct = (ms) => 'calc(' + Math.max(0, Math.round(ms)) + ' * 100% / var(--axis))';
            const live = root.dataset.live === '1';
            if (live) this.drawLive(root, pct);
            this.settle(root, pct, live);
        },
        // Every other part (and every part once the run ends) glides to the place the server wrote in data-l (left),
        // data-w (width) or data-r (right end), all in ms: a poll that moves a part, or the end of the run, slides it.
        settle(root, pct, live) {
            root.querySelectorAll('[data-l]').forEach((el) => {
                if (live && el.dataset.ph) return;
                const left = this.ease(el, 'l', Number(el.dataset.l));
                if (el.dataset.r !== undefined) {
                    const right = this.ease(el, 'r', Number(el.dataset.r));
                    el.style.left = pct(left);
                    el.style.width = 'calc(' + pct(right) + ' - ' + pct(left) + ')';

                    return;
                }
                el.style.left = el.dataset.x ? 'calc(' + pct(left) + el.dataset.x + ')' : pct(left);
                if (el.dataset.w !== undefined) el.style.width = pct(this.ease(el, 'w', Number(el.dataset.w)));
            });
        },
        drawLive(root, pct) {
            // The clock of the server: read again after each poll (the attribute changes).
            // Each reading of the server time arrives late (the request takes time), so it is a lower bound of the offset
            // between the clocks: keep the largest one. A push corrects it too (its time is when the line was written).
            if (root.dataset.serverNow !== this.serverNow) {
                this.serverNow = root.dataset.serverNow;
                this.offset = Math.max(this.offset ?? -Infinity, Number(this.serverNow) - Date.now());
            }
            // The clock follows real time exactly; a correction of the offset (a later reading) is a jump that slides away.
            const real = Math.max(0, Date.now() + this.offset - Number(root.dataset.origin));
            this.shown = this.ease(root, 'clock', real);
            let elapsed = this.shown;
            // The run ended (pushed): the clock stops there until the final render.
            if (this.pendingEnd !== null) elapsed = Math.min(elapsed, Math.max(0, this.pendingEnd));
            // The rows the server rendered as started teach their start; the latest known start that the render still shows
            // as waiting (or has no row yet) is pending: the step before it ends there.
            const rows = [...root.querySelectorAll('.dep-pa-body > .dep-pa-row')];
            rows.forEach((row) => {
                // Only what the server drew as started (the page changes the classes of a pushed step itself).
                const bar = row.querySelector('.dep-pa-bar');
                if (bar && bar.dataset.l !== undefined && !row.querySelector('[data-ph="next"]')) this.known[row.dataset.stepKey] = Number(bar.dataset.l);
            });
            let pending = null;
            for (const [key, at] of Object.entries(this.known)) {
                if (!pending || at > pending.at) pending = { key, at };
            }
            const runningRow = root.querySelector('[data-ph="val"]')?.closest('.dep-pa-row');
            if (pending && runningRow && (runningRow.dataset.stepKey === pending.key || Number(runningRow.querySelector('[data-ph="val"]').dataset.at) >= pending.at)) pending = null;
            const place = (el, key, prop, ms, extra = '') => {
                const value = pct(this.ease(el, key, ms));
                el.style[prop] = extra ? 'calc(' + value + extra + ')' : value;
            };

            // The now line is the clock itself: it does not ease.
            const line = root.querySelector('[data-ph="now"]');
            if (line) line.style.left = pct(elapsed);
            const text = root.closest('.ui-section')?.querySelector('[data-ph="elapsed"]');
            if (text) text.textContent = format(elapsed);

            // The running step, then the steps still to come one after the other, then the expected end.
            let cursor = elapsed;
            const val = root.querySelector('[data-ph="val"]');
            if (val) cursor = Math.max(cursor, this.drawRunning(val, elapsed, place, pending ? pending.at : null));
            if (pending) cursor = Math.min(cursor, pending.at);
            // A pushed step without a row yet (the next render adds it): it runs from its start; the steps after it go on.
            let reached = pending !== null && !rows.some((row) => row.dataset.stepKey === pending.key);
            if (reached) cursor = Math.max(elapsed, pending.at);
            root.querySelectorAll('[data-ph="next"]').forEach((bar) => {
                const row = bar.closest('.dep-pa-row');
                const ms = Number(bar.dataset.ms);
                const nextVal = bar.closest('.dep-pa-track').querySelector('[data-ph="next-val"]');
                if (pending && !reached) {
                    if (row.dataset.stepKey === pending.key) {
                        // The pushed step runs: it grows from when it started, in the colours of a running step.
                        reached = true;
                        const duration = Math.max(0, elapsed - pending.at);
                        row.classList.replace('dep-pa--waiting', 'dep-pa--running');
                        // It appears where it really started (no slide from an old place).
                        if (bar.classList.contains('is-next')) {
                            delete bar.__ph;
                            if (nextVal) delete nextVal.__ph;
                        }
                        bar.classList.remove('is-next');
                        place(bar, 'l', 'left', pending.at);
                        place(bar, 'w', 'width', duration);
                        if (nextVal) {
                            // As the server places it: after the bar or after its estimate box, whichever ends later.
                            place(nextVal, 'l', 'left', Math.max(pending.at + duration, Number(bar.dataset.planAt) + ms), ' + 0.5rem');
                            const label = nextVal.querySelector('[data-ph-text]');
                            if (label) label.textContent = format(duration);
                        }
                        cursor = Math.max(elapsed, pending.at + ms);

                        return;
                    }
                    // A step between the one that ran and the pushed one did not run.
                    return;
                }
                // A step still to come: no bar; it only moves the expected end. Its time stays at its estimate.
                if (nextVal && nextVal.dataset.l !== undefined) place(nextVal, 'l', 'left', Number(nextVal.dataset.l), ' + 0.5rem');
                cursor += ms;
            });
        },
        // The bar, time and difference of the running step; returns when it is expected to end.
        drawRunning(val, elapsed, place, endedAt = null) {
            const at = Number(val.dataset.at);
            const plan = val.dataset.plan === '' ? null : Number(val.dataset.plan);
            const planAt = Number(val.dataset.planAt);
            // Ended by a pushed later step: its length stops there.
            let duration = Math.max(0, (endedAt !== null && endedAt >= at ? Math.min(elapsed, endedAt) : elapsed) - at);
            // Before the live channel is ready a step may already have ended unseen: do not show it over its estimate.
            if (!this.synced && plan !== null) duration = Math.min(duration, plan);
            const within = plan === null ? duration : Math.min(duration, plan);
            const over = plan === null ? 0 : Math.max(0, duration - plan);
            const row = val.closest('.dep-pa-track');
            const barWithin = row.querySelector('[data-ph="within"]');
            const barOver = row.querySelector('[data-ph="over"]');
            if (barWithin) {
                // It may have been the bar of this step while it waited: it slides from there to where the step started.
                place(barWithin, 'l', 'left', at);
                place(barWithin, 'w', 'width', within);
            }
            if (barOver) {
                place(barOver, 'l', 'left', at + within);
                place(barOver, 'w', 'width', over);
                barOver.style.display = over > 0 ? '' : 'none';
            }
            place(val, 'l', 'left', Math.max(at + duration, plan === null ? 0 : planAt + plan), ' + 0.5rem');
            val.querySelector('[data-ph-text]').textContent = format(duration);
            const delta = val.querySelector('[data-ph-delta]');
            if (delta && plan !== null) {
                const d = duration - plan;
                // A step that still runs is not faster yet: only going over its estimate shows.
                delta.hidden = d < 100;
                delta.textContent = (d < 0 ? '−' : '+') + format(Math.abs(d));
                delta.classList.toggle('is-late', d > 0);
                delta.classList.toggle('is-early', d < 0);
            }

            return endedAt !== null && endedAt >= at ? at + duration : at + Math.max(duration, plan ?? 0);
        },
    }));
});
