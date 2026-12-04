// Alpine data for the foundations components (docs/ui/foundations.md):
// uiTooltipLayer (x-ui.tooltip.layer), uiTooltipRich (x-ui.tooltip with content) and uiTime (x-ui.time).

// Hover: shows after 500ms; when a tooltip closed a moment ago (400ms), at once (moving along a
// toolbar). Keyboard focus: at once. A key press (not Tab), a click or a scroll hides it.
const HOVER_DELAY = 500;
const WARM_WINDOW = 400;

export function uiTooltipLayer() {
    return {
        visible: false,
        positioned: false,
        text: '',
        x: 0,
        y: 0,
        below: false,
        wrap: false,
        activeTarget: null,
        timer: null,
        lastHide: 0,
        label(target) {
            return target.dataset.tooltip || target.getAttribute('aria-label') || target.title;
        },
        // Close and dismiss (X) buttons are obvious, so they get no tooltip.
        isDismiss(target) {
            return /^(close|dismiss)\b/i.test(this.label(target) || '');
        },
        isIconAction(target) {
            if (target.matches('[data-icon-tooltip-ignore]')) return false;
            if (this.isDismiss(target)) return false;
            if (target.matches('[data-tooltip], .icon-button')) return true;
            return target.hasAttribute('aria-label')
                && target.childElementCount === 1
                && target.firstElementChild?.matches('svg');
        },
        prepare(root) {
            root.querySelectorAll?.('button[title], a[title], [data-tooltip]').forEach((target) => {
                const dismiss = this.isDismiss(target);
                if (!dismiss && !this.isIconAction(target)) return;
                const label = this.label(target);
                if (!dismiss) target.dataset.iconTooltip = label;
                // Only an element without text gets the label as its name; others are described by it.
                if (!target.getAttribute('aria-label') && !target.textContent.trim()) {
                    target.setAttribute('aria-label', label);
                }
                target.removeAttribute('title');
            });
        },
        findTarget(event) {
            const target = event.target.closest?.('button, a, [data-tooltip]');
            if (target?.matches('.menu-item, .menu-subitem') && target.closest('nav')) return null;
            return target && this.isIconAction(target) ? target : null;
        },
        hover(event) {
            if (event.pointerType === 'touch') return;
            const target = this.findTarget(event);
            if (!target || (target === this.activeTarget && this.visible)) return;
            clearTimeout(this.timer);
            if (Date.now() - this.lastHide < WARM_WINDOW) {
                this.show(target);
            } else {
                this.timer = setTimeout(() => this.show(target), HOVER_DELAY);
            }
        },
        focus(event) {
            const target = this.findTarget(event);
            if (!target || !target.matches(':focus-visible')) return;
            clearTimeout(this.timer);
            this.show(target);
        },
        show(target) {
            const text = target.dataset.tooltip || target.dataset.iconTooltip || target.getAttribute('aria-label');
            if (!text || !target.isConnected) return;
            this.activeTarget = target;
            this.text = text;
            // Long sentences opt in to wrapping with data-tooltip-wrap; short labels stay on one line.
            this.wrap = target.hasAttribute('data-tooltip-wrap');
            this.positioned = false;
            this.visible = true;
            target.setAttribute('aria-describedby', this.$refs.tooltip.id);
            const rect = target.getBoundingClientRect();
            this.below = rect.top < 48;
            this.x = rect.left + rect.width / 2;
            this.y = this.below ? rect.bottom + 6 : rect.top - 6;
            this.$nextTick(() => {
                const width = this.$refs.tooltip?.offsetWidth || 0;
                this.x = Math.max(8, Math.min(window.innerWidth - width - 8, this.x - width / 2));
                this.$nextTick(() => (this.positioned = true));
            });
        },
        hide(event) {
            clearTimeout(this.timer);
            if (event?.relatedTarget && this.activeTarget?.contains(event.relatedTarget)) return;
            if (!this.visible) return;
            this.activeTarget?.removeAttribute('aria-describedby');
            this.visible = false;
            this.positioned = false;
            this.activeTarget = null;
            this.lastHide = Date.now();
        },
        init() {
            this.prepare(document);
            new MutationObserver((mutations) => mutations.forEach((mutation) => mutation.addedNodes.forEach((node) => {
                if (node.nodeType !== Node.ELEMENT_NODE) return;
                this.prepare(node);
                if (node.matches?.('button[title], a[title], [data-tooltip]')) this.prepare(node.parentElement);
            }))).observe(document.body, { childList: true, subtree: true });
            document.addEventListener('pointerover', (event) => this.hover(event));
            document.addEventListener('pointerout', (event) => this.hide(event));
            document.addEventListener('focusin', (event) => this.focus(event));
            document.addEventListener('focusout', (event) => this.hide(event));
            document.addEventListener('pointerdown', () => this.hide());
            document.addEventListener('keydown', (event) => event.key !== 'Tab' && this.hide(), true);
            window.addEventListener('scroll', () => this.hide(), true);
            window.addEventListener('resize', () => this.hide());
        },
    };
}

// A tooltip with rich content (links, code) that the pointer can move into. Opens on hover,
// focus and click (touch); Esc, a click outside or focus leaving closes it.
export function uiTooltipRich() {
    return {
        open: false,
        hideTimer: null,
        style: '',
        reposition: null,
        init() {
            this.reposition = () => this.open && this.position();
            window.visualViewport?.addEventListener('resize', this.reposition);
            window.visualViewport?.addEventListener('scroll', this.reposition);
        },
        destroy() {
            window.visualViewport?.removeEventListener('resize', this.reposition);
            window.visualViewport?.removeEventListener('scroll', this.reposition);
        },
        show() {
            this.cancelHide();
            this.open = true;
            this.$nextTick(() => this.position());
        },
        hide() {
            this.cancelHide();
            this.hideTimer = setTimeout(() => (this.open = false), 150);
        },
        cancelHide() {
            clearTimeout(this.hideTimer);
            this.hideTimer = null;
        },
        close() {
            this.cancelHide();
            this.open = false;
        },
        closeWhenFocusLeaves() {
            this.$nextTick(() => {
                const active = document.activeElement;
                if (!this.$refs.trigger?.contains(active) && !this.$refs.popup?.contains(active)) this.close();
            });
        },
        closeWhenPointerIsOutside(event) {
            if (!this.open || this.$refs.trigger?.contains(event.target) || this.$refs.popup?.contains(event.target)) return;
            this.close();
        },
        position() {
            const trigger = this.$refs.trigger;
            const popup = this.$refs.popup;
            if (!trigger || !popup) return;
            const padding = 8;
            const viewport = window.visualViewport;
            const viewportLeft = viewport?.offsetLeft ?? 0;
            const viewportTop = viewport?.offsetTop ?? 0;
            const viewportWidth = viewport?.width ?? window.innerWidth;
            const viewportHeight = viewport?.height ?? window.innerHeight;
            const availableWidth = Math.max(0, viewportWidth - padding * 2);
            const availableHeight = Math.max(0, viewportHeight - padding * 2);
            this.style = `max-width: ${Math.min(320, availableWidth)}px; max-height: ${availableHeight}px; overflow-y: auto;`;
            const triggerRect = trigger.getBoundingClientRect();
            const popupRect = popup.getBoundingClientRect();
            let top = triggerRect.bottom + padding;
            // align start: the popup starts at the trigger and grows right, when it fits; else it ends at the trigger.
            const startFits = triggerRect.left + popupRect.width <= viewportLeft + viewportWidth - padding;
            let left = this.$root.dataset.align === 'start' && startFits ? triggerRect.left : triggerRect.right - popupRect.width;
            if (top + popupRect.height > viewportTop + viewportHeight - padding) {
                top = triggerRect.top - popupRect.height - padding;
            }
            left = Math.min(Math.max(viewportLeft + padding, left), viewportLeft + viewportWidth - popupRect.width - padding);
            top = Math.min(Math.max(viewportTop + padding, top), viewportTop + viewportHeight - popupRect.height - padding);
            this.style += ` top: ${top}px; left: ${left}px;`;
        },
    };
}

// Seconds per unit, largest first. Below 45s: "now".
const UNITS = [
    ['year', 31_536_000],
    ['month', 2_592_000],
    ['week', 604_800],
    ['day', 86_400],
    ['hour', 3_600],
    ['minute', 60],
];

const formatters = {};
function formatter(key, make) {
    return (formatters[key] ??= make());
}

/** "3 minutes ago", "in 2 hours", "yesterday", "now". */
export function relativeTime(ms, now, locale, style = 'long') {
    const rtf = formatter(`r:${locale}:${style}`, () => new Intl.RelativeTimeFormat(locale, { numeric: 'auto', style }));
    const seconds = (ms - now) / 1000;
    if (Math.abs(seconds) < 45) return rtf.format(0, 'second');
    for (const [unit, size] of UNITS) {
        const n = seconds / size;
        if (Math.abs(n) >= 1 || unit === 'minute') return rtf.format(Math.round(n), unit);
    }
    return '';
}

// One shared 15s clock for every x-ui.time, paused while the page is hidden.
const clock = { listeners: new Set(), timer: null };
function tick() {
    const now = Date.now();
    clock.listeners.forEach((listener) => listener(now));
}
function startClock() {
    if (clock.timer || document.hidden) return;
    clock.timer = setInterval(tick, 15_000);
}
function stopClock() {
    clearInterval(clock.timer);
    clock.timer = null;
}
if (typeof document !== 'undefined') {
    document.addEventListener('visibilitychange', () => {
        if (document.hidden) {
            stopClock();
        } else if (clock.listeners.size) {
            tick();
            startClock();
        }
    });
}

export function uiTime(iso, style = 'long') {
    return {
        text: '',
        update: null,
        init() {
            const ms = new Date(iso).getTime();
            if (!Number.isFinite(ms)) return;
            const locale = document.documentElement.lang || undefined;
            this.$el.title = formatter(`d:${locale}`, () => new Intl.DateTimeFormat(locale, { dateStyle: 'medium', timeStyle: 'medium' })).format(ms);
            this.update = (now) => (this.$el.textContent = relativeTime(ms, now, locale, style));
            this.update(Date.now());
            clock.listeners.add(this.update);
            startClock();
        },
        destroy() {
            clock.listeners.delete(this.update);
            if (!clock.listeners.size) stopClock();
        },
    };
}

export function initializeFoundations() {
    window.Alpine.data('uiTooltipLayer', uiTooltipLayer);
    window.Alpine.data('uiTooltipRich', uiTooltipRich);
    window.Alpine.data('uiTime', uiTime);
}

document.addEventListener('alpine:init', initializeFoundations);
