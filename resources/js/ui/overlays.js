// Alpine behaviour of the overlay components (docs/ui/overlays.md):
// x-ui.dialog (open stack, first focus), x-ui.popover, x-ui.menu, x-ui.tabs.

const FOCUSABLE =
    'a[href], button:not([disabled]), input:not([disabled]):not([type="hidden"]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])';

/** Open dialogs, in the order they opened. Esc closes only the last one. */
const openDialogs = [];

/** Keeps the open stack up to date. Called from the dialog panel's x-effect. */
export function trackDialog(el, open) {
    const index = openDialogs.indexOf(el);
    if (open && index === -1) {
        openDialogs.push(el);
    } else if (!open && index !== -1) {
        openDialogs.splice(index, 1);
    }
}

/** True when `el` is the dialog that opened last (or no dialog is tracked). */
export function isTopDialog(el) {
    return openDialogs.length === 0 || openDialogs[openDialogs.length - 1] === el;
}

/**
 * First focus in an open dialog: a control with data-autofocus, else the first field of the
 * body, else the first footer button. Touch screens keep the trap's focus, so no keyboard opens.
 */
export function focusDialog(panel) {
    if (!panel || window.matchMedia('(pointer: coarse)').matches) {
        return;
    }
    // The first visible match: multi-step dialogs keep hidden steps in the DOM.
    const visible = (selector) => Array.from(panel.querySelectorAll(selector)).find((el) => el.offsetParent !== null);
    const first =
        visible('[data-autofocus]') ??
        visible('[data-body] :is(input:not([type="hidden"]):not([readonly]), textarea, select, [role="combobox"])') ??
        visible('footer button:not([disabled])');
    first?.focus();
}

/**
 * Position of a `position: fixed` panel under its trigger (over it when there is no room below),
 * inside the window. Measures the panel's origin first, so it is also right inside a
 * transformed parent (a dialog), where fixed is relative to that parent.
 */
export function placePanel(trigger, panel, align = 'start', gap = 4) {
    // Measure the panel at 0,0 (its offset from a transformed ancestor), then put its old place back: the caller
    // binds the result with :style, and Alpine writes nothing when the new place is the same as the old one.
    const { left: oldLeft, top: oldTop } = panel.style;
    panel.style.left = '0px';
    panel.style.top = '0px';
    const origin = panel.getBoundingClientRect();
    panel.style.left = oldLeft;
    panel.style.top = oldTop;
    const t = trigger.getBoundingClientRect();
    const pad = 8;
    const wanted = align === 'end' ? t.right - origin.width : t.left;
    const left = Math.max(pad, Math.min(wanted, window.innerWidth - origin.width - pad));
    const below = window.innerHeight - t.bottom - pad;
    const top = below >= origin.height + gap ? t.bottom + gap : Math.max(pad, t.top - origin.height - gap);
    return { left: left - origin.left, top: top - origin.top, up: top < t.top };
}

/** Shared state of a panel anchored to a trigger (popover, menu). */
function anchored(align) {
    return {
        open: false,
        up: false,
        align,
        panelStyle: 'visibility: hidden',
        toggle() {
            this.open ? this.close() : this.show();
        },
        show() {
            if (this.open) {
                return;
            }
            this.panelStyle = 'visibility: hidden';
            this.open = true;
            // x-show shows the panel after this tick; measure it in the next frame.
            this.$nextTick(() =>
                requestAnimationFrame(() => {
                    this.place();
                    // After Alpine drops visibility: hidden, else focus() does nothing.
                    this.$nextTick(() => this.opened());
                }),
            );
        },
        opened() {},
        close(focusTrigger = false) {
            if (!this.open) {
                return;
            }
            this.open = false;
            if (focusTrigger) {
                this.triggerControl()?.focus();
            }
        },
        triggerControl() {
            const trigger = this.$refs.trigger;
            return trigger?.matches(FOCUSABLE) ? trigger : trigger?.querySelector(FOCUSABLE);
        },
        place() {
            if (!this.open || !this.$refs.panel || !this.$refs.trigger) {
                return;
            }
            // The trigger ref is a display: contents wrapper (no box): measure its control.
            const anchor = this.triggerControl() ?? this.$refs.trigger.firstElementChild ?? this.$refs.trigger;
            const { left, top, up } = placePanel(anchor, this.$refs.panel, this.align);
            this.up = up;
            this.panelStyle = `left: ${left}px; top: ${top}px;`;
        },
        // Esc closes the panel only (not a dialog around it) and gives the focus back.
        onEscape(event) {
            if (!this.open) {
                return;
            }
            event.stopPropagation();
            this.close(true);
        },
    };
}

/** <x-ui.popover>: any content; focus moves in, Esc / outside click / Tab out close it. */
export function popover({ align = 'start' } = {}) {
    return {
        ...anchored(align),
        opened() {
            const panel = this.$refs.panel;
            (panel?.querySelector(FOCUSABLE) ?? panel)?.focus({ preventScroll: true });
        },
        onFocusOut(event) {
            if (this.open && event.relatedTarget && !this.$root.contains(event.relatedTarget)) {
                this.close();
            }
        },
    };
}

/**
 * <x-ui.menu>: role="menu" with items. Keyboard as WAI-ARIA menu button: ↓ / ↑ on the trigger
 * open it on the first / last item; in the menu ↓ ↑ Home End move, a letter jumps to the next
 * item that starts with it, Esc closes and focuses the trigger, Tab closes.
 * `hover`: a mouse or pen on the trigger also opens it (after HOVER_OPEN ms), without moving the
 * focus. It closes HOVER_CLOSE ms after the pointer leaves the trigger and the panel: that delay
 * lets the pointer cross the gap between them. A click on a menu opened by hover keeps it open.
 * Touch only uses click.
 */
const HOVER_OPEN = 120;
const HOVER_CLOSE = 250;

export function menu({ align = 'end', hover = false } = {}) {
    const base = anchored(align);
    return {
        ...base,
        startAt: 0,
        hover,
        byHover: false,
        hoverTimer: null,
        close(focusTrigger = false) {
            clearTimeout(this.hoverTimer);
            this.byHover = false;
            base.close.call(this, focusTrigger);
        },
        onPointerEnter(event) {
            if (!this.hover || event.pointerType === 'touch') {
                return;
            }
            clearTimeout(this.hoverTimer);
            // A disabled trigger opens nothing (its wrapper still gets the pointer).
            const control = this.$refs.trigger?.querySelector('button, a');
            if (control?.disabled || control?.getAttribute('aria-disabled') === 'true') {
                return;
            }
            if (!this.open) {
                this.hoverTimer = setTimeout(() => {
                    this.byHover = true;
                    this.show();
                }, HOVER_OPEN);
            }
        },
        onPointerLeave(event) {
            if (!this.hover || event.pointerType === 'touch') {
                return;
            }
            clearTimeout(this.hoverTimer);
            if (this.open && this.byHover) {
                this.hoverTimer = setTimeout(() => this.close(), HOVER_CLOSE);
            }
        },
        // Click (or Enter / Space) toggles. On a menu opened by hover it keeps the menu open;
        // from the keyboard (detail 0) the focus moves to the first item.
        onTriggerClick(event) {
            clearTimeout(this.hoverTimer);
            if (this.open && this.byHover) {
                this.byHover = false;
                if (event.detail === 0) {
                    this.focusItem(0);
                }
                return;
            }
            this.toggle();
        },
        items() {
            return Array.from(
                this.$refs.panel?.querySelectorAll('[role^="menuitem"]:not([disabled]):not([aria-disabled="true"])') ?? [],
            ).filter((item) => item.offsetParent !== null);
        },
        opened() {
            // Opened by hover: the focus stays where it is (the pointer lights the items).
            if (!this.byHover) {
                this.focusItem(this.startAt);
            }
            this.startAt = 0;
        },
        focusItem(index) {
            const items = this.items();
            if (items.length === 0) {
                this.$refs.panel?.focus({ preventScroll: true });
                return;
            }
            items[((index % items.length) + items.length) % items.length].focus();
        },
        onTriggerKeydown(event) {
            if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                event.preventDefault();
                this.startAt = event.key === 'ArrowDown' ? 0 : -1;
                clearTimeout(this.hoverTimer);
                this.byHover = false;
                if (this.open) {
                    this.focusItem(this.startAt);
                } else {
                    this.show();
                }
            }
        },
        onPanelKeydown(event) {
            const items = this.items();
            const current = items.indexOf(document.activeElement);
            if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                event.preventDefault();
                this.focusItem(current + (event.key === 'ArrowDown' ? 1 : -1));
            } else if (event.key === 'Home' || event.key === 'End') {
                event.preventDefault();
                this.focusItem(event.key === 'Home' ? 0 : -1);
            } else if (event.key === 'Tab') {
                this.close();
            } else if (event.key.length === 1 && /\S/.test(event.key) && !event.ctrlKey && !event.metaKey && !event.altKey) {
                const key = event.key.toLowerCase();
                const order = [...items.slice(current + 1), ...items.slice(0, current + 1)];
                order.find((item) => item.textContent.trim().toLowerCase().startsWith(key))?.focus();
            }
        },
        // A click on an item closes the menu, also when it opens a dialog. data-keep-open keeps it.
        onPanelClick(event) {
            const item = event.target.closest('[role^="menuitem"]');
            if (item && !item.hasAttribute('data-keep-open') && !item.disabled) {
                this.close();
            }
        },
    };
}

/** <x-ui.tabs> in-page tabs: ← → Home End move and choose (automatic activation). */
export function tabKeydown(event) {
    if (!['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) {
        return;
    }
    const tablist = event.target.closest('[role="tablist"]');
    const tabs = Array.from(tablist?.querySelectorAll('[role="tab"]:not([disabled])') ?? []);
    const current = tabs.indexOf(event.target.closest('[role="tab"]'));
    if (current === -1) {
        return;
    }
    event.preventDefault();
    const next = { ArrowLeft: current - 1, ArrowRight: current + 1, Home: 0, End: tabs.length - 1 }[event.key];
    const tab = tabs[(next + tabs.length) % tabs.length];
    tab.focus();
    tab.click();
}

/**
 * <x-ui.tabs scroll>: a horizontal tab strip with arrow buttons when tabs are off-screen. The
 * active tab (aria-current, data-active or the active classes) is scrolled into view on load
 * and after wire:navigate.
 */
export function tabsScroller() {
    return {
        canStart: false,
        canEnd: false,
        ro: null,
        mo: null,
        onNavigated: null,
        update() {
            const el = this.$refs.list;
            if (!el) {
                return;
            }
            const max = Math.max(0, el.scrollWidth - el.clientWidth);
            const left = Math.min(Math.max(0, el.scrollLeft), max);
            this.canStart = left > 1;
            this.canEnd = max - left > 1;
        },
        scrollByDir(dir) {
            const el = this.$refs.list;
            if (!el) {
                return;
            }
            const amount = Math.max(80, Math.floor(el.clientWidth * 0.7));
            el.scrollBy({ left: dir === 'start' ? -amount : amount, behavior: 'smooth' });
        },
        findActiveTab() {
            const el = this.$refs.list;
            if (!el) {
                return null;
            }
            return (
                Array.from(el.querySelectorAll(':scope > *, :scope > * > [role="tab"]')).find((child) => {
                    if (!(child instanceof HTMLElement)) {
                        return false;
                    }
                    if (child.getAttribute('aria-current') === 'page' || child.getAttribute('aria-selected') === 'true') {
                        return true;
                    }
                    if (child.hasAttribute('data-active') || child.dataset.active === 'true') {
                        return true;
                    }
                    // Active resource tabs use coollabs/warning highlight classes.
                    const cls = typeof child.className === 'string' ? child.className : '';
                    return (
                        cls.includes('ring-coollabs') ||
                        cls.includes('bg-coollabs') ||
                        cls.includes('ring-warning') ||
                        cls.includes('bg-warning') ||
                        cls.includes('app-tab-active')
                    );
                }) ?? null
            );
        },
        scrollActiveIntoView() {
            const list = this.$refs.list;
            const active = this.findActiveTab();
            if (!list || !active) {
                this.update();
                return;
            }
            // Center the active tab so right-edge items are fully visible after navigate.
            const listWidth = list.clientWidth;
            const maxScroll = Math.max(0, list.scrollWidth - listWidth);
            const activeCenter = active.offsetLeft + active.offsetWidth / 2;
            const target = Math.min(maxScroll, Math.max(0, activeCenter - listWidth / 2));
            list.scrollTo({ left: target, behavior: 'auto' });
            this.update();
        },
        scheduleScrollActiveIntoView() {
            // Layout may not be final on first paint (fonts, Livewire morph, flex).
            this.$nextTick(() => {
                this.scrollActiveIntoView();
                requestAnimationFrame(() => {
                    this.scrollActiveIntoView();
                    requestAnimationFrame(() => this.scrollActiveIntoView());
                });
            });
        },
        init() {
            this.onNavigated = () => this.scheduleScrollActiveIntoView();
            document.addEventListener('livewire:navigated', this.onNavigated);
            this.$nextTick(() => {
                this.scheduleScrollActiveIntoView();
                const el = this.$refs.list;
                if (!el || typeof ResizeObserver === 'undefined') {
                    return;
                }
                this.ro = new ResizeObserver(() => this.update());
                this.ro.observe(el);
                if (typeof MutationObserver !== 'undefined') {
                    this.mo = new MutationObserver(() => this.update());
                    this.mo.observe(el, {
                        childList: true,
                        subtree: true,
                        characterData: true,
                        attributes: true,
                        attributeFilter: ['class', 'aria-current', 'aria-selected', 'data-active'],
                    });
                }
            });
        },
        destroy() {
            this.ro?.disconnect();
            this.mo?.disconnect();
            if (this.onNavigated) {
                document.removeEventListener('livewire:navigated', this.onNavigated);
            }
        },
    };
}

window.uiDialog = { track: trackDialog, isTop: isTopDialog, focus: focusDialog };
window.uiTabsKeydown = tabKeydown;

document.addEventListener('alpine:init', () => {
    window.Alpine.data('uiPopover', popover);
    window.Alpine.data('uiMenu', menu);
    window.Alpine.data('uiTabsScroller', tabsScroller);
});
