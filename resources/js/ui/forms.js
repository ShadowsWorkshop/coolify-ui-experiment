// Alpine data for the form components (resources/views/components/ui/*). docs/ui/forms.md
// uiTagInput, uiDatePicker, uiColorPicker, uiFileUpload. Each root has x-modelable, so wire:model and
// x-model on the component bind its value.

// ------------------------------------------------------------------ tag input

/** Splits typed or pasted text into tags: commas, semicolons and new lines separate them. */
export function splitTags(text) {
    return String(text ?? '')
        .split(/[,;\n]/)
        .map((tag) => tag.trim())
        .filter(Boolean);
}

/** Adds the tags in `text` to `tags` (no duplicates). Returns the new list. */
export function addTags(tags, text) {
    const next = [...tags];
    for (const tag of splitTags(text)) {
        if (!next.includes(tag)) next.push(tag);
    }
    return next;
}

function tagInput({ tags = [], suggest = [], max = null } = {}) {
    return {
        tags: Array.isArray(tags) ? tags : [],
        suggest,
        text: '',
        active: 0,
        focused: false,
        get matches() {
            const query = this.text.trim().toLowerCase();
            if (!query || !this.focused) return [];
            return this.suggest
                .filter((option) => !this.tags.includes(option.value)
                    && `${option.value} ${option.label ?? ''} ${option.detail ?? ''}`.toLowerCase().includes(query))
                .slice(0, 8);
        },
        labelOf(tag) {
            return this.suggest.find((option) => option.value === tag)?.label ?? tag;
        },
        add(text) {
            let next = addTags(this.tags, text);
            if (max) next = next.slice(0, max);
            if (next.length !== this.tags.length) this.tags = next;
        },
        remove(tag) {
            this.tags = this.tags.filter((item) => item !== tag);
            this.$refs.input?.focus();
        },
        pick(value) {
            this.add(value);
            this.text = '';
            this.active = 0;
            this.$refs.input?.focus();
        },
        keydown(event) {
            const matches = this.matches;
            if (matches.length && ['ArrowDown', 'ArrowUp', 'Tab', 'Enter', 'Escape'].includes(event.key)) {
                if (event.key === 'ArrowDown') this.active = (this.active + 1) % matches.length;
                else if (event.key === 'ArrowUp') this.active = (this.active - 1 + matches.length) % matches.length;
                else if (event.key === 'Escape') this.text = '';
                else this.pick(matches[this.active].value);
                event.preventDefault();
                return;
            }
            if ((event.key === 'Enter' || event.key === ',' || event.key === ';') && this.text.trim()) {
                event.preventDefault();
                this.add(this.text);
                this.text = '';
            } else if (event.key === 'Backspace' && !this.text && this.tags.length) {
                this.tags = this.tags.slice(0, -1);
            }
        },
        blur() {
            this.focused = false;
            if (this.text.trim()) {
                this.add(this.text);
                this.text = '';
            }
        },
        paste(event) {
            const pasted = event.clipboardData?.getData('text') ?? '';
            if (/[,;\n]/.test(pasted)) {
                event.preventDefault();
                this.add(pasted);
            }
        },
    };
}

// ------------------------------------------------------------------ date picker

const pad = (n) => String(n).padStart(2, '0');

/** "YYYY-MM-DD" of a local Date. */
export function isoDate(date) {
    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
}

/** Local Date of "YYYY-MM-DD" (a time part is ignored), or null. */
export function parseIsoDate(value) {
    const match = /^(\d{4})-(\d{2})-(\d{2})/.exec(String(value ?? ''));
    if (!match) return null;
    const date = new Date(Number(match[1]), Number(match[2]) - 1, Number(match[3]));
    return Number.isNaN(date.getTime()) ? null : date;
}

export function addDays(iso, days) {
    const date = parseIsoDate(iso);
    date.setDate(date.getDate() + days);
    return isoDate(date);
}

/** Same day in another month; the last day of the month when it is shorter (31 Jan + 1 month = 28/29 Feb). */
export function addMonths(iso, months) {
    const date = parseIsoDate(iso);
    const day = date.getDate();
    date.setDate(1);
    date.setMonth(date.getMonth() + months);
    const last = new Date(date.getFullYear(), date.getMonth() + 1, 0).getDate();
    date.setDate(Math.min(day, last));
    return isoDate(date);
}

/** The 42 days (6 weeks, Monday first) shown for the month of `iso`. */
export function monthGrid(iso) {
    const first = parseIsoDate(iso);
    first.setDate(1);
    const offset = (first.getDay() + 6) % 7;
    const start = isoDate(first);
    return Array.from({ length: 42 }, (_, i) => addDays(start, i - offset));
}

/** The new focused day for a calendar key, or null for another key. */
export function dateKeyMove(iso, key, shift = false) {
    const date = parseIsoDate(iso);
    const weekday = (date.getDay() + 6) % 7;
    switch (key) {
        case 'ArrowLeft': return addDays(iso, -1);
        case 'ArrowRight': return addDays(iso, 1);
        case 'ArrowUp': return addDays(iso, -7);
        case 'ArrowDown': return addDays(iso, 7);
        case 'Home': return addDays(iso, -weekday);
        case 'End': return addDays(iso, 6 - weekday);
        case 'PageUp': return addMonths(iso, shift ? -12 : -1);
        case 'PageDown': return addMonths(iso, shift ? 12 : 1);
        default: return null;
    }
}

function datePicker({ value = null, min = null, max = null, locale = undefined } = {}) {
    return {
        value: value || '',
        min,
        max,
        open: false,
        focus: '',
        get today() {
            return isoDate(new Date());
        },
        get days() {
            return monthGrid(this.focus || this.value || this.today);
        },
        get month() {
            const date = parseIsoDate(this.focus || this.value || this.today);
            return date.toLocaleDateString(locale, { month: 'long', year: 'numeric' });
        },
        get weekdays() {
            // 2024-01-01 is a Monday.
            return Array.from({ length: 7 }, (_, i) => new Date(2024, 0, 1 + i).toLocaleDateString(locale, { weekday: 'short' }).slice(0, 2));
        },
        get text() {
            const date = parseIsoDate(this.value);
            return date ? date.toLocaleDateString(locale, { year: 'numeric', month: 'short', day: 'numeric' }) : '';
        },
        label(iso) {
            return parseIsoDate(iso).toLocaleDateString(locale, { weekday: 'long', year: 'numeric', month: 'long', day: 'numeric' });
        },
        dayNumber(iso) {
            return Number(iso.slice(8, 10));
        },
        outside(iso) {
            return iso.slice(0, 7) !== (this.focus || this.value || this.today).slice(0, 7);
        },
        blocked(iso) {
            return (this.min && iso < this.min) || (this.max && iso > this.max);
        },
        show() {
            if (this.open) return this.hide();
            this.focus = this.value || this.today;
            this.open = true;
            this.$nextTick(() => this.$refs.grid?.focus());
        },
        hide(focusTrigger = true) {
            this.open = false;
            if (focusTrigger) this.$refs.trigger?.focus();
        },
        pick(iso) {
            if (this.blocked(iso)) return;
            this.value = iso;
            this.hide();
        },
        clear() {
            this.value = '';
            this.hide();
        },
        shiftMonth(months) {
            this.focus = addMonths(this.focus || this.value || this.today, months);
        },
        keydown(event) {
            if (event.key === 'Escape') {
                event.preventDefault();
                return this.hide();
            }
            if (event.key === 'Enter' || event.key === ' ') {
                event.preventDefault();
                return this.pick(this.focus);
            }
            const next = dateKeyMove(this.focus, event.key, event.shiftKey);
            if (next) {
                event.preventDefault();
                this.focus = next;
            }
        },
    };
}

// ------------------------------------------------------------------ color

/** "#abc", "abc", "#AABBCC" → "#aabbcc"; anything else → null. */
export function normalizeHex(value) {
    let hex = String(value ?? '').trim().replace(/^#/, '').toLowerCase();
    if (/^[0-9a-f]{3}$/.test(hex)) hex = hex.split('').map((c) => c + c).join('');
    return /^[0-9a-f]{6}$/.test(hex) ? `#${hex}` : null;
}

/** True when black text reads better than white on the color. */
export function isLightColor(hex) {
    const value = normalizeHex(hex);
    if (!value) return true;
    const [r, g, b] = [1, 3, 5].map((i) => parseInt(value.slice(i, i + 2), 16) / 255);
    return 0.2126 * r + 0.7152 * g + 0.0722 * b > 0.6;
}

function colorPicker({ value = null, presets = [] } = {}) {
    return {
        value: normalizeHex(value) ?? '',
        presets,
        open: false,
        active: 0,
        draft: '',
        show() {
            if (this.open) return this.hide();
            this.draft = this.value;
            const index = this.presets.indexOf(this.value);
            this.active = index >= 0 ? index : 0;
            this.open = true;
            this.$nextTick(() => this.$refs.presets?.querySelectorAll('button')[this.active]?.focus());
        },
        hide(focusTrigger = true) {
            this.open = false;
            if (focusTrigger) this.$refs.trigger?.focus();
        },
        pick(color, close = true) {
            const hex = normalizeHex(color);
            if (!hex) return;
            this.value = hex;
            this.draft = hex;
            if (close) this.hide();
        },
        commitDraft() {
            const hex = normalizeHex(this.draft);
            if (hex) this.pick(hex);
        },
        isLight: isLightColor,
        keydown(event, columns = 8) {
            const steps = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: -columns, ArrowDown: columns };
            if (event.key in steps) {
                event.preventDefault();
                this.active = Math.min(this.presets.length - 1, Math.max(0, this.active + steps[event.key]));
                this.$refs.presets?.querySelectorAll('button')[this.active]?.focus();
            } else if (event.key === 'Escape') {
                event.preventDefault();
                this.hide();
            }
        },
    };
}

// ------------------------------------------------------------------ file upload

/** True when the file matches an <input accept> list (".env,.json", "image/*", "text/plain"). */
export function acceptsFile(file, accept) {
    if (!accept) return true;
    return accept.split(',').some((rule) => {
        const r = rule.trim().toLowerCase();
        if (!r) return false;
        if (r.startsWith('.')) return file.name.toLowerCase().endsWith(r);
        if (r.endsWith('/*')) return (file.type || '').startsWith(r.slice(0, -1));
        return file.type === r;
    });
}

/** 1536 → "1.5 KB". */
export function formatFileSize(bytes) {
    if (bytes < 1024) return `${bytes} B`;
    if (bytes < 1048576) return `${(bytes / 1024).toFixed(1)} KB`;
    return `${(bytes / 1048576).toFixed(1)} MB`;
}

function fileUpload({ accept = '', maxSize = null, multiple = false } = {}) {
    return {
        over: false,
        files: [],
        refused: [],
        size: formatFileSize,
        // Checks the chosen files; refused files are taken out of the input before Livewire or the form sees them.
        check(input) {
            const kept = new DataTransfer();
            this.refused = [];
            for (const file of input.files) {
                if (!acceptsFile(file, accept)) this.refused.push(`${file.name}: this file type is not allowed.`);
                else if (maxSize && file.size > maxSize) this.refused.push(`${file.name}: larger than ${formatFileSize(maxSize)}.`);
                else kept.items.add(file);
            }
            if (this.refused.length) input.files = kept.files;
            this.files = [...input.files].map((file) => ({ name: file.name, size: file.size }));
        },
        drop(event) {
            this.over = false;
            const input = this.$refs.input;
            if (!input || input.disabled || !event.dataTransfer?.files.length) return;
            const dropped = new DataTransfer();
            for (const file of [...event.dataTransfer.files].slice(0, multiple ? undefined : 1)) dropped.items.add(file);
            input.files = dropped.files;
            input.dispatchEvent(new Event('change', { bubbles: true }));
        },
        remove(index) {
            const input = this.$refs.input;
            const kept = new DataTransfer();
            [...input.files].forEach((file, i) => i !== index && kept.items.add(file));
            input.files = kept.files;
            input.dispatchEvent(new Event('change', { bubbles: true }));
        },
    };
}

export function initializeFormComponents() {
    window.Alpine.data('uiTagInput', tagInput);
    window.Alpine.data('uiDatePicker', datePicker);
    window.Alpine.data('uiColorPicker', colorPicker);
    window.Alpine.data('uiFileUpload', fileUpload);
}

if (typeof document !== 'undefined') {
    document.addEventListener('alpine:init', initializeFormComponents);
}
