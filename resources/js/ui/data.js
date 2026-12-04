// Data display helpers for the <x-ui.*> components (docs/ui/data.md).

import { codeLinesHtml } from './code-highlight.js';

/** Ring length (0–100) and tone of one percent value (x-ui.ring). Tone: '', 'warn' (70 %), 'bad' (90 %), 'none'. */
export function ring(value) {
    const known = value !== null && value !== undefined && Number.isFinite(Number(value));
    const percent = known ? Math.max(0, Math.min(100, Number(value))) : 0;
    return {
        known,
        percent,
        label: known ? `${Math.round(percent)}%` : '—',
        tone: !known ? 'none' : percent >= 90 ? 'bad' : percent >= 70 ? 'warn' : '',
    };
}

/** Usage meter (x-ui.meter): ring() and the value as text with one decimal ("21.5 %"), or "—". */
export function meter(value) {
    const r = ring(value);
    return { ...r, text: r.known ? `${Number(value).toFixed(1)} %` : '—' };
}

/** Network rate in Mbit/s as text and unit: kbit/s below 1, Gbit/s from 1000. */
export function linkRate(mbit) {
    if (mbit < 1) return { text: (mbit * 1000).toFixed(0), unit: 'kbit/s' };
    if (mbit < 1000) return { text: mbit.toFixed(mbit < 10 ? 1 : 0), unit: 'Mbit/s' };
    return { text: (mbit / 1000).toFixed(2), unit: 'Gbit/s' };
}

/**
 * One arc gauge (x-ui.gauge): a 270° arc around (100, 100), radius 78, from 135°. Returns the arc
 * length (0–100), the knob position, the readout, and the tone (amber from 70 %, red from 90 % of max).
 * `unit`: 'percent' (readout "42" + "%"), 'mbit' (linkRate), 'load' ("0.57", no unit), or any other text (readout + that unit).
 */
export function gauge(value, max = 100, unit = 'percent') {
    const known = value !== null && value !== undefined && Number.isFinite(Number(value));
    const fraction = known ? Math.max(0, Math.min(1, Number(value) / max)) : 0;
    const angle = ((135 + 270 * fraction) * Math.PI) / 180;
    let readout = { text: '—', unit: '' };
    if (known) {
        readout = unit === 'mbit'
            ? linkRate(Number(value))
            : unit === 'load'
              ? { text: Number(value).toFixed(2), unit: '' }
              : { text: Math.round(Number(value)).toString(), unit: unit === 'percent' ? '%' : unit };
    }
    return {
        known,
        value: known ? Number(value) : null,
        percent: Number((fraction * 100).toFixed(2)),
        x: Number((100 + 78 * Math.cos(angle)).toFixed(2)),
        y: Number((100 + 78 * Math.sin(angle)).toFixed(2)),
        ...readout,
        tone: !known ? 'none' : fraction >= 0.9 ? 'bad' : fraction >= 0.7 ? 'warn' : '',
    };
}

/**
 * x-ui.heatmap: 7 rows (Sun–Sat) by `weeks` columns (ARIA grid). The grid is one tab stop; the
 * arrow keys, Home and End move the active day (aria-activedescendant). The tip shows the day
 * under the pointer or the active day.
 */
export function uiHeatmap(id, weeks, lastW, lastR) {
    return {
        w: lastW,
        r: lastR,
        tip: '',
        get activeId() {
            return `${id}-${this.w}-${this.r}`;
        },
        cell(w, r) {
            return document.getElementById(`${id}-${w}-${r}`);
        },
        valid(w, r) {
            const el = w >= 0 && w < weeks && r >= 0 && r < 7 ? this.cell(w, r) : null;
            return el && el.dataset.pad === undefined ? el : null;
        },
        mark(w, r) {
            const el = this.valid(w, r);
            if (!el) return;
            this.w = w;
            this.r = r;
            this.tip = el.getAttribute('aria-label');
            this.$root.querySelector('[data-active]')?.removeAttribute('data-active');
            el.setAttribute('data-active', '');
            el.scrollIntoView({ block: 'nearest', inline: 'nearest' });
        },
        hover(event) {
            const el = event.target.closest('[data-w]');
            this.tip = el && el.dataset.pad === undefined ? el.getAttribute('aria-label') : '';
        },
        key(event) {
            let { w, r } = this;
            if (event.key === 'ArrowRight') w += 1;
            else if (event.key === 'ArrowLeft') w -= 1;
            else if (event.key === 'ArrowUp') r -= 1;
            else if (event.key === 'ArrowDown') r += 1;
            else if (event.key === 'Home') w = 0;
            else if (event.key === 'End') {
                w = weeks - 1;
                while (w > 0 && !this.valid(w, r)) w -= 1;
            } else return;
            event.preventDefault();
            this.mark(w, r);
        },
    };
}

// ── x-ui.table: sort and resize (docs/ui/data.md#table), ported from the Gitbay table ──

/** Narrowest column after a resize, in px. */
export const TABLE_MIN_WIDTH = 64;

// Text sort ("web-2" before "web-10", case-insensitive). One collator for all tables.
const tableCollator = new Intl.Collator(undefined, { numeric: true, sensitivity: 'base' });

/** Sort value of a cell: `number` and `date` parse (else null), text is trimmed. Empty and "-" are null. */
export function tableSortValue(raw, type = 'text') {
    const text = String(raw ?? '').replace(/\s+/g, ' ').trim();
    if (text === '' || text === '-' || text === '—') return null;
    if (type === 'number') {
        const number = Number.parseFloat(text.replace(/,/g, ''));
        return Number.isFinite(number) ? number : null;
    }
    if (type === 'date') {
        const time = /^-?\d+(\.\d+)?$/.test(text) ? Number(text) : Date.parse(text);
        return Number.isFinite(time) ? time : null;
    }
    return text;
}

/** Compares two sort values. Empty values (null) are last in both directions. */
export function tableCompare(x, y, dir = 'asc') {
    if (x === null || y === null) return x === y ? 0 : x === null ? 1 : -1;
    const order = typeof x === 'number' && typeof y === 'number' ? x - y : tableCollator.compare(String(x), String(y));
    return dir === 'desc' ? -order : order;
}

/** "name-desc" → { key: 'name', dir: 'desc' }; "name" → asc. Empty → null. */
export function tableParseSort(value) {
    if (!value) return null;
    const at = value.lastIndexOf('-');
    const dir = at > 0 ? value.slice(at + 1) : '';
    return dir === 'asc' || dir === 'desc' ? { key: value.slice(0, at), dir } : { key: value, dir: 'asc' };
}

/**
 * Next sort after a click on column `key`: the same column flips; a new column starts high to low
 * for numbers and dates, A to Z for text (like Gitbay: never unsorted).
 */
export function tableNextSort(current, key, type = 'text') {
    if (current?.key === key) return { key, dir: current.dir === 'asc' ? 'desc' : 'asc' };
    return { key, dir: type === 'number' || type === 'date' ? 'desc' : 'asc' };
}

/** Grid template of the visible columns: kept widths in px; the last column takes the rest. */
export function tableTemplate(keys, widths) {
    return keys
        .map((key, i) => (i < keys.length - 1 && widths[key] ? `${widths[key]}px` : 'minmax(0, 1fr)'))
        .join(' ');
}

// ── x-ui.table: column visibility (x-ui.table.columns) ──

/** The kept state of a table (widths, sort, hidden columns) in localStorage `coolify.table.<persist>`. */
export function tableReadState(persist) {
    try {
        return JSON.parse(localStorage.getItem(`coolify.table.${persist}`) ?? '{}') ?? {};
    } catch {
        return {};
    }
}

/** The header cells of a table controller element (x-ui.table's inner element). */
export function tableHeaders(root) {
    const head = root?.querySelector(':scope > table > thead > tr, :scope > .ui-table-head');
    return [...(head?.children ?? [])].filter((th) => th.classList.contains('ui-table-th'));
}

/** Key of a header: its `column`, else its text (lower case), else its position. */
export function tableColumnKey(th, i) {
    return th.dataset.column || th.textContent.replace(/\s+/g, ' ').trim().toLowerCase() || `col-${i}`;
}

/**
 * The columns of a table for the Columns menu: key, label (the header text) and `locked` (always shown:
 * the first column, the identity of the row, and headers with hideable=false).
 */
export function tableColumns(root) {
    return tableHeaders(root).map((th, i) => ({
        key: tableColumnKey(th, i),
        label: th.textContent.replace(/\s+/g, ' ').trim() || tableColumnKey(th, i),
        locked: i === 0 || th.dataset.hideable === 'false',
    }));
}

/**
 * Columns hidden while the user has not chosen any (no `hidden` in the kept state): none, all columns show.
 * Hook for a later step of issue #8: return keys here to hide columns by default on narrow windows.
 */
export function tableDefaultHidden() {
    return [];
}

/** Whether column `key` can be hidden now: not locked, and one other column that is not locked stays. */
export function tableCanHide(columns, hidden, key) {
    const column = columns.find((c) => c.key === key);
    if (!column || column.locked) return false;
    return columns.some((c) => !c.locked && c.key !== key && !hidden.includes(c.key));
}

/** The hidden keys that apply: known columns that are not locked; at least one other column stays shown. */
export function tableHiddenColumns(columns, hidden) {
    const result = [];
    for (const key of hidden ?? []) {
        if (!result.includes(key) && tableCanHide(columns, result, key)) result.push(key);
    }
    return result;
}

/**
 * Kept state after the hidden columns change. Kept widths fit one set of columns (the web library table
 * also keeps widths only for the same columns): a new set drops them, so every visible column takes its
 * template track again (a column that comes back is not squeezed to the minimum, and the table fits its
 * frame). The same set keeps the widths.
 */
export function tableWithHidden(state, hidden) {
    const same = [...(state.hidden ?? [])].sort().join(' ') === [...hidden].sort().join(' ');
    return { ...state, widths: same ? state.widths : {}, hidden: [...hidden] };
}

/** Shows a hidden column, or hides a shown one when it can be hidden. */
export function tableToggleColumn(columns, hidden, key) {
    if (hidden.includes(key)) return hidden.filter((k) => k !== key);
    return tableCanHide(columns, hidden, key) ? [...hidden, key] : hidden;
}

/**
 * Sort when its column is hidden: the table's first sort when that column shows, else the first visible
 * sortable column (A to Z, numbers high to low), else no sort. `sortable`: [{ key, type }] in order.
 */
export function tableSortFallback(current, hidden, sortable, initial = null) {
    if (!current || !hidden.includes(current.key)) return current;
    const first = tableParseSort(initial);
    if (first && !hidden.includes(first.key) && sortable.some((c) => c.key === first.key)) return first;
    const column = sortable.find((c) => !hidden.includes(c.key));
    return column ? tableNextSort(null, column.key, column.type) : null;
}

/** The top-level tracks of a grid template, repeat(n, …) expanded: "1fr repeat(2, 8rem)" → ['1fr', '8rem', '8rem']. */
export function tableTracks(template) {
    const tokens = [];
    let depth = 0;
    let token = '';
    for (const char of String(template ?? '').trim()) {
        if (char === '(') depth += 1;
        if (char === ')') depth -= 1;
        if (/\s/.test(char) && depth === 0) {
            if (token) tokens.push(token);
            token = '';
        } else {
            token += char;
        }
    }
    if (token) tokens.push(token);
    return tokens.flatMap((t) => {
        const repeat = /^repeat\(\s*(\d+)\s*,(.*)\)$/s.exec(t);
        return repeat ? Array.from({ length: Number(repeat[1]) }, () => tableTracks(repeat[2])).flat() : [t];
    });
}

/** Narrowest width of a track or length in px: a px / rem length, or the minimum of minmax(); fr and auto: 0. */
export function tableTrackMin(track, rem = 16) {
    const minmax = /^minmax\(\s*([^,]+),/.exec(String(track).trim());
    const length = /^(\d*\.?\d+)(px|rem)$/.exec((minmax ? minmax[1] : String(track)).trim());
    return length ? Number(length[1]) * (length[2] === 'rem' ? rem : 1) : 0;
}

/**
 * x-ui.table controller, on the element that holds the header and the body (or the <table>).
 * - Resize: drag a header edge, or focus it and use ← →; double-click an edge resets the widths.
 * - Sort: a header with a `column` sorts. Without `model` the rows in the DOM are sorted (all rows
 *   are on the page). With `model` (an Alpine variable, e.g. 'sortBy') the page sorts its own data
 *   (client pages) and the table only shows and sets "key-dir".
 * - Hidden columns (x-ui.table.columns, tables with `persist`): no header, no cells, no grid track.
 *   A sort by a hidden column goes back to the first sort, else to the first visible column.
 * - Kept per table in this browser (localStorage `coolify.table.<persist>`): widths, sort and hidden
 *   columns. Tables with the same `persist` on one page show the same columns and widths. A change of
 *   the hidden columns drops the kept widths (tableWithHidden).
 * - Livewire morphs (wire:poll) reset the DOM: a MutationObserver applies the state again
 *   in the same task, so nothing flickers.
 */
export function uiTable({ persist = null, sort = null, model = null, collapse = false } = {}) {
    // DOM and state stay out of Alpine's reactive data.
    let root;
    let self;
    let observer;
    let resizeObserver;
    let widths = {};
    let current = null;
    let storageKey = null;
    // Hidden column keys the user chose; null: not chosen (tableDefaultHidden applies).
    let hidden = null;
    let onColumns;
    let onWidths;
    const table = () => root.querySelector(':scope > table');
    const head = () => root.querySelector(table() ? ':scope > table > thead > tr' : ':scope > .ui-table-head');
    const body = () => root.querySelector(table() ? ':scope > table > tbody' : ':scope > .ui-table-body');
    const headers = () => tableHeaders(root);
    const keyOf = tableColumnKey;
    const shown = (el) => el.getClientRects().length > 0;
    const stacked = () => collapse && window.matchMedia('(max-width: 639.98px)').matches;
    const isRow = (row) => row.classList.contains('ui-table-row') && !row.classList.contains('ui-table-loading');
    const cellsOf = (row) => [...row.children].filter((child) => child.classList.contains('ui-table-cell'));
    const mark = (el, on) => el.hasAttribute('data-col-hidden') !== on && el.toggleAttribute('data-col-hidden', on);
    const hiddenKeys = () => {
        const columns = tableColumns(root);
        return tableHiddenColumns(columns, hidden ?? tableDefaultHidden(columns));
    };

    function read() {
        try {
            return JSON.parse(localStorage.getItem(storageKey) ?? '{}') ?? {};
        } catch {
            return {};
        }
    }

    function save() {
        try {
            const state = { widths, sort: current ? `${current.key}-${current.dir}` : null };
            if (hidden) state.hidden = hidden;
            localStorage.setItem(storageKey, JSON.stringify(state));
        } catch {
            // Storage full or blocked: the state stays for this page.
        }
    }

    /** New widths go to the other tables with the same key on the page (e.g. /servers Favorites and others). */
    function shareWidths() {
        if (!persist) return;
        window.dispatchEvent(new CustomEvent('ui-table-widths', { detail: { table: persist, widths: { ...widths }, source: root } }));
    }

    /**
     * Hidden columns: marks their header and cells (data-col-hidden), and takes their tracks out of the grid
     * template and their minimum out of the table's min-width. Returns that min-width (px) or null.
     */
    function applyColumns() {
        const all = headers();
        const allKeys = all.map(keyOf);
        const keys = hiddenKeys();
        const off = allKeys.map((key) => keys.includes(key));
        all.forEach((th, i) => mark(th, off[i]));
        const rows = [...(body()?.children ?? [])].filter(isRow);
        rows.forEach((row) => cellsOf(row).forEach((cell, i) => i < all.length && mark(cell, off[i])));
        // Grid: one track per header. A header hidden by a breakpoint has no track: then only the shown ones count.
        const parent = root.parentElement;
        const grid = keys.length > 0 && !table() && parent?.matches('.ui-table[data-cols]');
        const tracks = grid ? tableTracks(getComputedStyle(parent).getPropertyValue('--ui-table-cols')) : [];
        const natural = tracks.length === all.length ? all.map((_, i) => i) : all.flatMap((th, i) => (off[i] || shown(th) ? [i] : []));
        const fits = grid && tracks.length === natural.length;
        const visibleKeys = (fits ? natural : all.map((_, i) => i)).filter((i) => !off[i]).map((i) => allKeys[i]);
        rows.forEach((row) => cellsOf(row).forEach((cell) => cell.dataset.span && spanCell(cell, visibleKeys, keys)));
        const template = fits ? tracks.filter((_, n) => !off[natural[n]]).join(' ') : '';
        if (root.style.getPropertyValue('--ui-table-cols') !== template) {
            template ? root.style.setProperty('--ui-table-cols', template) : root.style.removeProperty('--ui-table-cols');
        }
        if (!fits) return null;
        const rem = parseFloat(getComputedStyle(document.documentElement).fontSize) || 16;
        const min = tableTrackMin(getComputedStyle(parent).getPropertyValue('--ui-table-min'), rem);
        if (!min) return null;
        const gap = head() ? parseFloat(getComputedStyle(head()).columnGap) || 0 : 0;
        const freed = natural.reduce((total, i, n) => total + (off[i] ? tableTrackMin(tracks[n], rem) + gap : 0), 0);
        return Math.max(0, Math.round(min - freed));
    }

    /**
     * A cell with data-span="cpu memory …" covers those columns (e.g. a note over the usage columns; the page
     * places it). With some of them hidden it covers the visible ones; with none visible it hides.
     */
    function spanCell(cell, visibleKeys, keys) {
        const covered = cell.dataset.span.split(/\s+/).filter(Boolean);
        const indexes = visibleKeys.flatMap((key, i) => (covered.includes(key) ? [i] : []));
        const moved = keys.some((key) => covered.includes(key));
        mark(cell, moved && indexes.length === 0);
        const column = moved && indexes.length && !stacked() ? `${indexes[0] + 1} / span ${indexes.length}` : '';
        if (cell.style.gridColumn !== column) cell.style.gridColumn = column;
        const span = String(moved ? indexes.length || covered.length : covered.length);
        if (cell.hasAttribute('aria-colspan') && cell.getAttribute('aria-colspan') !== span) cell.setAttribute('aria-colspan', span);
    }

    function applyWidths(baseMin = null) {
        const all = headers();
        const ths = all.filter(shown);
        const keys = ths.map((th) => keyOf(th, all.indexOf(th)));
        const el = table();
        const off = Object.keys(widths).length === 0 || ths.length < 2 || stacked();
        if (root.classList.contains('is-resized') === off) root.classList.toggle('is-resized', !off);
        if (el) {
            const layout = off ? '' : 'fixed';
            if (el.style.tableLayout !== layout) el.style.tableLayout = layout;
            ths.forEach((th, i) => {
                const width = !off && i < ths.length - 1 && widths[keys[i]] ? `${widths[keys[i]]}px` : '';
                if (th.style.width !== width) th.style.width = width;
            });
        }
        if (off) {
            if (root.style.getPropertyValue('--ui-table-resized')) root.style.removeProperty('--ui-table-resized');
            // Without kept widths: the min-width without the hidden columns, else the table's own.
            const min = baseMin === null || stacked() ? '' : `${baseMin}px`;
            if (root.style.getPropertyValue('--ui-table-min') !== min) {
                min ? root.style.setProperty('--ui-table-min', min) : root.style.removeProperty('--ui-table-min');
            }
            return;
        }
        const template = tableTemplate(keys, widths);
        if (root.style.getPropertyValue('--ui-table-resized') !== template) root.style.setProperty('--ui-table-resized', template);
        // Wider than the frame: the table scrolls sideways (gaps and padding of the header row count).
        const style = !el && head() ? getComputedStyle(head()) : null;
        const extra = style
            ? (parseFloat(style.columnGap) || 0) * (ths.length - 1) + (parseFloat(style.paddingLeft) || 0) + (parseFloat(style.paddingRight) || 0)
            : 0;
        const sum = keys.slice(0, -1).reduce((total, key) => total + (widths[key] ?? TABLE_MIN_WIDTH), 0);
        const min = `${Math.round(sum + TABLE_MIN_WIDTH + extra)}px`;
        if (root.style.getPropertyValue('--ui-table-min') !== min) root.style.setProperty('--ui-table-min', min);
    }

    function applySort() {
        if (model) current = tableParseSort(self[model]);
        const ths = headers();
        // Sorted by a column that is now hidden: back to the first sort, else the first visible column.
        const sortable = ths.flatMap((th) => {
            const key = th.querySelector('[data-sort-key]')?.dataset.sortKey;
            return key ? [{ key, type: th.dataset.type || 'text' }] : [];
        });
        const next = tableSortFallback(current, hiddenKeys(), sortable, sort);
        if (next && next !== current) {
            current = next;
            if (model) self[model] = `${current.key}-${current.dir}`;
            save();
            root.dispatchEvent(new CustomEvent('ui-table-sort', { bubbles: true, detail: { ...current } }));
        }
        ths.forEach((th) => {
            const button = th.querySelector('[data-sort-key]');
            if (!button) return;
            const active = current?.key === button.dataset.sortKey;
            const aria = active ? (current.dir === 'asc' ? 'ascending' : 'descending') : null;
            if (th.getAttribute('aria-sort') !== aria) aria ? th.setAttribute('aria-sort', aria) : th.removeAttribute('aria-sort');
            if (button.classList.contains('is-sorted') !== active) button.classList.toggle('is-sorted', active);
            const icon = button.querySelector('.table-sort-header-icon');
            const down = active && current.dir === 'desc';
            if (icon && icon.classList.contains('is-visible') !== active) icon.classList.toggle('is-visible', active);
            if (icon && icon.classList.contains('rotate-180') !== down) icon.classList.toggle('rotate-180', down);
        });
        // With `model` the page sorts its data; in a <template x-for> Alpine owns the order.
        const tbody = body();
        if (model || !current || !tbody || tbody.querySelector(':scope > template')) return;
        const index = ths.findIndex((th) => th.querySelector(`[data-sort-key="${CSS.escape(current.key)}"]`));
        if (index < 0) return;
        const type = ths[index].dataset.type || 'text';
        const rows = [...tbody.children].filter(isRow);
        if (rows.length < 2) return;
        const values = new Map(rows.map((row) => {
            const cell = [...row.children].filter((child) => child.classList.contains('ui-table-cell'))[index];
            return [row, tableSortValue(cell ? (cell.dataset.sort ?? cell.textContent) : null, type)];
        }));
        // Array sort is stable: equal values keep their order.
        const sorted = [...rows].sort((a, b) => tableCompare(values.get(a), values.get(b), current.dir));
        if (sorted.every((row, i) => row === rows[i])) return;
        const after = rows[rows.length - 1].nextSibling;
        sorted.forEach((row) => tbody.insertBefore(row, after));
    }

    function apply() {
        if (!root?.isConnected) return;
        applyWidths(applyColumns());
        applySort();
        // Our own changes are done: do not run again for them.
        observer?.takeRecords();
    }

    /** First resize: keep the natural widths of all visible columns, so only the dragged one moves. */
    function measure() {
        if (Object.keys(widths).length) return;
        headers().forEach((th, i) => {
            if (shown(th)) widths[keyOf(th, i)] = Math.round(th.getBoundingClientRect().width);
        });
    }

    // A resize handle in the header of this table (not of a table nested in one of its rows).
    function ownHandle(handle) {
        return handle && headers().includes(handle.closest('.ui-table-th')) ? handle : null;
    }

    function resize(th, width) {
        widths[keyOf(th, headers().indexOf(th))] = Math.max(TABLE_MIN_WIDTH, Math.round(width));
        apply();
    }

    return {
        init() {
            root = this.$el;
            self = this;
            storageKey = `coolify.table.${persist || headers().map(keyOf).join(',')}`;
            const saved = read();
            widths = saved.widths && typeof saved.widths === 'object' ? saved.widths : {};
            hidden = Array.isArray(saved.hidden) ? saved.hidden.map(String) : null;
            // The Columns menu (x-ui.table.columns) of this table, or another table with the same key.
            if (persist) {
                onColumns = (event) => {
                    if (event.detail?.table !== persist) return;
                    ({ widths, hidden } = tableWithHidden({ widths, hidden: hiddenKeys() }, event.detail.hidden));
                    save();
                    apply();
                };
                window.addEventListener('ui-table-columns', onColumns);
                onWidths = (event) => {
                    if (event.detail?.table !== persist || event.detail.source === root) return;
                    widths = { ...event.detail.widths };
                    apply();
                };
                window.addEventListener('ui-table-widths', onWidths);
            }
            if (model) {
                if (saved.sort && saved.sort !== this[model]) this[model] = saved.sort;
                // The page's own sort menu changes it too: keep that choice as well.
                this.$watch(model, (value) => {
                    current = tableParseSort(value);
                    save();
                    apply();
                });
            } else {
                current = tableParseSort(saved.sort ?? sort);
            }
            observer = new MutationObserver(apply);
            // data-sort: a cell's value changed (live rows), so a sorted table sorts again.
            // data-col-hidden: a morph took the mark off a hidden column's cell.
            observer.observe(root, { childList: true, subtree: true, attributes: true, attributeFilter: ['style', 'class', 'aria-sort', 'data-sort', 'data-col-hidden'] });
            // Container queries and the window width change the visible columns.
            resizeObserver = new ResizeObserver(() => apply());
            resizeObserver.observe(root);
            apply();
        },
        destroy() {
            observer?.disconnect();
            resizeObserver?.disconnect();
            if (onColumns) window.removeEventListener('ui-table-columns', onColumns);
            if (onWidths) window.removeEventListener('ui-table-widths', onWidths);
        },
        tableClick(event) {
            const button = event.target.closest('[data-sort-key]');
            if (!button || !root.contains(button)) return;
            if (model) current = tableParseSort(self[model]);
            current = tableNextSort(current, button.dataset.sortKey, button.closest('.ui-table-th')?.dataset.type);
            if (model) self[model] = `${current.key}-${current.dir}`;
            save();
            apply();
            root.dispatchEvent(new CustomEvent('ui-table-sort', { bubbles: true, detail: { ...current } }));
        },
        tableDblclick(event) {
            // Only a handle of this table: a table inside a row's details has its own controller.
            if (!ownHandle(event.target.closest('[data-resize]'))) return;
            widths = {};
            save();
            apply();
            shareWidths();
        },
        tablePointerdown(event) {
            const handle = ownHandle(event.target.closest('[data-resize]'));
            if (!handle || event.button !== 0) return;
            event.preventDefault();
            measure();
            const th = handle.closest('.ui-table-th');
            const startX = event.clientX;
            const startWidth = widths[keyOf(th, headers().indexOf(th))] ?? th.getBoundingClientRect().width;
            root.classList.add('is-resizing');
            handle.setPointerCapture?.(event.pointerId);
            const move = (e) => resize(th, startWidth + e.clientX - startX);
            const end = () => {
                root.classList.remove('is-resizing');
                save();
                shareWidths();
                handle.removeEventListener('pointermove', move);
                handle.removeEventListener('pointerup', end);
                handle.removeEventListener('pointercancel', end);
            };
            handle.addEventListener('pointermove', move);
            handle.addEventListener('pointerup', end);
            handle.addEventListener('pointercancel', end);
        },
        tableKeydown(event) {
            const handle = ownHandle(event.target.closest('[data-resize]'));
            if (handle) {
                const step = event.key === 'ArrowRight' ? 16 : event.key === 'ArrowLeft' ? -16 : 0;
                if (!step) return;
                event.preventDefault();
                measure();
                const th = handle.closest('.ui-table-th');
                resize(th, (widths[keyOf(th, headers().indexOf(th))] ?? th.getBoundingClientRect().width) + step);
                save();
                shareWidths();
                return;
            }
            // ↑ ↓ Home End: from a focused row (or its row link) to the next row.
            const row = event.target.closest('.ui-table-row');
            if (!row || !['ArrowDown', 'ArrowUp', 'Home', 'End'].includes(event.key)) return;
            if (event.target !== row && !event.target.hasAttribute('data-row-link')) return;
            const focusTarget = (r) => (r.matches('a, [tabindex]') ? r : r.querySelector(':scope > [data-row-link]'));
            const rows = [...(body()?.children ?? [])].filter((r) => isRow(r) && shown(r) && focusTarget(r));
            const at = rows.indexOf(row);
            const next = rows[{ ArrowDown: at + 1, ArrowUp: at - 1, Home: 0, End: rows.length - 1 }[event.key]];
            if (at < 0 || !next) return;
            event.preventDefault();
            focusTarget(next).focus();
            next.scrollIntoView({ block: 'nearest' });
        },
    };
}

/**
 * x-ui.table.columns: the Columns menu of the tables with persist="<table>" on the page. A checkbox per
 * column (the header text); locked columns show checked and disabled. A change goes to every such table
 * (window event `ui-table-columns`), and each one keeps it.
 */
export function uiTableColumns(table) {
    let onChange;
    return {
        columns: [],
        hidden: [],
        init() {
            this.loadColumns();
            onChange = (event) => {
                if (event.detail?.table === table) this.hidden = [...event.detail.hidden];
            };
            window.addEventListener('ui-table-columns', onChange);
        },
        destroy() {
            window.removeEventListener('ui-table-columns', onChange);
        },
        /** Columns from the first table with this key; the hidden ones from its kept state. */
        loadColumns() {
            this.columns = tableColumns(document.querySelector(`[data-ui-table="${CSS.escape(table)}"]`));
            const saved = tableReadState(table).hidden;
            this.hidden = tableHiddenColumns(this.columns, Array.isArray(saved) ? saved : tableDefaultHidden(this.columns));
        },
        columnShown(key) {
            return !this.hidden.includes(key);
        },
        canToggleColumn(key) {
            return this.hidden.includes(key) || tableCanHide(this.columns, this.hidden, key);
        },
        toggleColumn(key) {
            this.setHidden(tableToggleColumn(this.columns, this.hidden, key));
        },
        showAllColumns() {
            this.setHidden([]);
        },
        setHidden(hidden) {
            this.hidden = hidden;
            window.dispatchEvent(new CustomEvent('ui-table-columns', { detail: { table, hidden: [...hidden] } }));
        },
    };
}

const FILE_LINES_MIN = 5;
const FILE_LINES_MAX = 200;
const FILE_LINES_KEY = 'coolify.ui-files.lines';
const INDENT = '  ';

/** A whole number of lines from 5 to 200; `fallback` for text that is no number. */
export function clampFileLines(value, fallback = null) {
    const number = String(value).trim() === '' ? NaN : Math.round(Number(value));
    return Number.isFinite(number) ? Math.min(FILE_LINES_MAX, Math.max(FILE_LINES_MIN, number)) : fallback;
}

/** The line and the column (from 0) of an offset in the text. */
export function caretPosition(text, offset) {
    const before = text.slice(0, offset);
    const line = before.split('\n').length - 1;
    return { line, column: offset - (before.lastIndexOf('\n') + 1) };
}

/** Tab: two spaces at the caret, or one level more for the selected lines. Shift+Tab: one level less. */
export function indentEdit(text, start, end, outdent = false) {
    if (start === end && !outdent) return { from: start, to: end, text: INDENT, start: start + 2, end: start + 2 };
    const from = start > 0 ? text.lastIndexOf('\n', start - 1) + 1 : 0;
    const last = end > start && text[end - 1] === '\n' ? end - 1 : end;
    const stop = text.indexOf('\n', last);
    const to = stop === -1 ? text.length : stop;
    const before = text.slice(from, to).split('\n');
    const after = before.map((line) => {
        if (outdent) return line.replace(/^ {1,2}/, '');
        return line.trim() === '' ? line : INDENT + line;
    });
    const firstChange = after[0].length - before[0].length;
    const allChange = after.join('\n').length - (to - from);
    const newStart = Math.max(from, start + firstChange);
    return { from, to, text: after.join('\n'), start: newStart, end: Math.max(newStart, end + allChange) };
}

/** Enter: a new line with the indent of this one. */
export function newlineEdit(text, start, end) {
    const lineStart = start > 0 ? text.lastIndexOf('\n', start - 1) + 1 : 0;
    const indent = /^ */.exec(text.slice(lineStart, start))[0];
    const caret = start + 1 + indent.length;
    return { from: start, to: end, text: `\n${indent}`, start: caret, end: caret };
}

/** As formatBytes() of PHP, for the header of the file that is being edited. */
export function fileSize(bytes) {
    if (!bytes) return '0 B';
    const units = ['B', 'KB', 'MB', 'GB'];
    const exponent = Math.min(Math.floor(Math.log(bytes) / Math.log(1024)), units.length - 1);
    return `${Math.round((bytes / 1024 ** exponent) * 100) / 100} ${units[exponent]}`;
}

/**
 * x-ui.files (FileEditor of the web library): the chosen path (a file or a folder; '' is the root), the open folders,
 * the open files as tabs, and the right-click menu (Open, Copy path).
 * A closed folder opens and is chosen; the open, chosen folder closes. The folders above the chosen path open.
 * `lines`: how many lines of a file show at once (null: no limit, from :lines="false"); the browser keeps the number the user types.
 * An editable file (prop `editable`) is a textarea over the lines; showCode draws what it holds.
 */
export function uiFiles({ dirs = [], open = '', root = '', icons = {}, lines = null } = {}) {
    const folders = new Set(dirs);
    const parentOf = (path) => path.split('/').slice(0, -1).join('/');
    const shownCode = new WeakMap();
    let charWidth = 0;
    let tabLeaves = false;
    let resizes = null;
    return {
        icons,
        lineCap: lines,
        scrollbar: 0,
        editMeta: {},
        selected: open,
        opened: [],
        tabs: [],
        menu: { open: false, x: 0, y: 0, target: '' },
        init() {
            this.reveal(this.selected);
            if (this.selected && !folders.has(this.selected)) this.tabs = [this.selected];
            if (this.lineCap !== null) {
                try {
                    this.lineCap = clampFileLines(window.localStorage.getItem(FILE_LINES_KEY) ?? '', this.lineCap);
                } catch {
                    // No storage: the default stays.
                }
                const measure = () => this.$nextTick(() => this.measureScrollbar());
                this.$watch('selected', measure);
                this.$watch('lineCap', measure);
                resizes = new ResizeObserver(measure);
                resizes.observe(this.$root);
            }
        },
        destroy() {
            resizes?.disconnect();
        },
        get linesStyle() {
            return { '--ui-files-lines': this.lineCap, '--ui-files-bar': `${this.scrollbar}px` };
        },
        // A sideways scrollbar that takes room would hide part of the last line: the code area grows by its height.
        measureScrollbar() {
            const shown = [...this.$root.querySelectorAll('.ui-files-scroll')].find((scroller) => scroller.offsetParent);
            this.scrollbar = shown ? shown.offsetHeight - shown.clientHeight : 0;
        },
        // While typing: a number in the range counts at once; "1" on the way to "15" waits.
        typeLines(value) {
            if (clampFileLines(value) === Number(value)) this.keepLines(Number(value));
        },
        // On leaving the field: the nearest allowed number. The field shows what counts.
        commitLines(value) {
            this.keepLines(clampFileLines(value, this.lineCap));
            return this.lineCap;
        },
        keepLines(count) {
            if (count === this.lineCap) return;
            this.lineCap = count;
            try {
                window.localStorage.setItem(FILE_LINES_KEY, String(count));
            } catch {
                // No storage: it holds until the page closes.
            }
            window.dispatchEvent(new CustomEvent('ui-files-lines', { detail: count }));
        },
        // Another x-ui.files on the page changed the number.
        followLines(count) {
            if (this.lineCap !== null) this.lineCap = count;
        },
        // Draws the text of the editor, as the server draws a file. Called for typing and for a new value from the server.
        showCode(textarea, value, language, path) {
            const text = value ?? '';
            if (text === shownCode.get(textarea)) return;
            shownCode.set(textarea, text);
            const codeLines = text.split(/\r\n|\r|\n/);
            const box = textarea.closest('.ui-files-code');
            box.querySelector('.ui-files-gutter').innerHTML = codeLines.map((_, i) => `<span>${i + 1}</span>`).join('');
            box.querySelector('code').innerHTML = codeLinesHtml(codeLines, language);
            const count = text.replace(/\r?\n$/, '').split(/\r\n|\r|\n/).length;
            this.editMeta[path] = `${count} ${count === 1 ? 'line' : 'lines'} · ${fileSize(new TextEncoder().encode(text).length)}`;
            if (this.lineCap !== null) this.$nextTick(() => this.measureScrollbar());
        },
        // The textarea is as large as the code and the frame scrolls, so the caret is kept in view here.
        revealCaret(textarea) {
            const scroller = textarea.closest('.ui-files-scroll');
            const box = textarea.closest('.ui-files-code');
            const style = window.getComputedStyle(textarea);
            const lineHeight = parseFloat(style.lineHeight);
            const padding = parseFloat(style.paddingTop);
            if (!charWidth) {
                const probe = document.createElement('span');
                probe.textContent = '0'.repeat(10);
                probe.style.cssText = 'position: absolute; visibility: hidden';
                box.querySelector('code').append(probe);
                charWidth = probe.getBoundingClientRect().width / 10;
                probe.remove();
            }
            const offset = textarea.selectionDirection === 'backward' ? textarea.selectionStart : textarea.selectionEnd;
            const { line, column } = caretPosition(textarea.value, offset);
            const top = padding + line * lineHeight;
            // The line stays clear of the 12px strips at the top and the bottom.
            if (top - padding < scroller.scrollTop) scroller.scrollTop = top - padding;
            else if (top + lineHeight + padding > scroller.scrollTop + scroller.clientHeight) scroller.scrollTop = top + lineHeight + padding - scroller.clientHeight;
            const gutter = box.querySelector('.ui-files-gutter').offsetWidth;
            const left = gutter + padding + column * charWidth;
            if (left < scroller.scrollLeft + gutter + padding) scroller.scrollLeft = Math.max(0, left - gutter - padding);
            else if (left + charWidth > scroller.scrollLeft + scroller.clientWidth) scroller.scrollLeft = left + charWidth + padding - scroller.clientWidth;
        },
        // Tab indents; Escape and then Tab leaves the editor, so the keyboard is not trapped here.
        editorKey(event) {
            const textarea = event.target;
            if (event.isComposing || event.ctrlKey || event.metaKey || event.altKey) return;
            if (event.key === 'Escape') {
                tabLeaves = true;
            } else if (event.key === 'Tab') {
                if (tabLeaves) {
                    tabLeaves = false;
                    return;
                }
                event.preventDefault();
                this.applyEdit(textarea, indentEdit(textarea.value, textarea.selectionStart, textarea.selectionEnd, event.shiftKey));
            } else if (event.key === 'Enter' && !event.shiftKey) {
                event.preventDefault();
                this.applyEdit(textarea, newlineEdit(textarea.value, textarea.selectionStart, textarea.selectionEnd));
            }
            if (event.key !== 'Shift' && event.key !== 'Escape') tabLeaves = false;
        },
        // execCommand keeps the undo history of the browser; setRangeText is the way without it.
        applyEdit(textarea, edit) {
            textarea.setSelectionRange(edit.from, edit.to);
            const done = edit.text ? document.execCommand('insertText', false, edit.text) : edit.from === edit.to || document.execCommand('delete');
            if (!done) {
                textarea.setRangeText(edit.text, edit.from, edit.to, 'end');
                textarea.dispatchEvent(new Event('input', { bubbles: true }));
            }
            textarea.setSelectionRange(edit.start, edit.end);
        },
        isDir(path) {
            return path === '' || folders.has(path);
        },
        isOpen(path) {
            return this.opened.includes(path);
        },
        // The folder whose listing shows, or '' when a file shows.
        get folder() {
            return this.isDir(this.selected) ? this.selected : null;
        },
        get active() {
            return this.isDir(this.selected) ? '' : this.selected;
        },
        reveal(path) {
            const parts = path.split('/');
            for (let i = 1; i <= parts.length; i++) {
                const at = parts.slice(0, i).join('/');
                if (folders.has(at) && !this.opened.includes(at)) this.opened.push(at);
            }
        },
        choose(path) {
            this.selected = path;
            this.reveal(parentOf(path));
            if (!this.isDir(path) && !this.tabs.includes(path)) this.tabs.push(path);
        },
        toggle(path) {
            if (this.isOpen(path) && this.selected === path) {
                this.opened = this.opened.filter((p) => p !== path);
            } else if (!this.isOpen(path)) {
                this.opened.push(path);
            }
            this.selected = path;
        },
        key(event, path) {
            if (event.key === 'ArrowRight' && !this.isOpen(path)) this.opened.push(path);
            else if (event.key === 'ArrowLeft' && this.isOpen(path)) this.opened = this.opened.filter((p) => p !== path);
            else return;
            event.preventDefault();
        },
        close(tab) {
            const i = this.tabs.indexOf(tab);
            this.tabs = this.tabs.filter((p) => p !== tab);
            // Closing the shown file: show the next tab, or the file's folder.
            if (this.selected === tab) this.selected = this.tabs[Math.min(i, this.tabs.length - 1)] ?? parentOf(tab);
        },
        openMenu(event, path) {
            // Read-only: a file has Open and Copy path, a folder Copy path, the empty space nothing.
            if (path === '') return;
            event.preventDefault();
            this.menu = { open: true, x: Math.min(event.clientX, window.innerWidth - 220), y: Math.min(event.clientY, window.innerHeight - 100), target: path };
        },
        menuFor(event) {
            const row = event.target.closest('[data-path]');
            this.openMenu(event, row?.dataset.path ?? '');
        },
        async copyPath(path) {
            this.menu.open = false;
            const text = `${root.replace(/\/$/, '')}/${path}`;
            try {
                await navigator.clipboard.writeText(text);
                window.toast?.('Path copied', { type: 'success' });
            } catch {
                window.toast?.('Could not copy to clipboard.', { type: 'warning' });
            }
        },
    };
}

if (typeof window !== 'undefined') {
    // Bound gauges, rings and meters (`bind` prop) call these in their Alpine expressions.
    window.uiGauge = gauge;
    window.uiRing = ring;
    window.uiMeter = meter;

    document.addEventListener('alpine:init', () => {
        window.Alpine.data('uiHeatmap', uiHeatmap);
        window.Alpine.data('uiTable', uiTable);
        window.Alpine.data('uiTableColumns', uiTableColumns);
        window.Alpine.data('uiFiles', uiFiles);
    });
}
