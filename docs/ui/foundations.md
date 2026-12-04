# Foundations

Shared `--ui-*` tokens and the base components: button, icon, badge, avatar,
kbd, tooltip, skeleton, progress, empty, notice, toast, clipboard, time.

- CSS: `resources/css/ui/foundations.css` (tokens unlayered; component classes
  in `@layer components`, so Tailwind utilities passed with `class` win).
- Alpine: `resources/js/ui/foundations.js` (`uiTooltipLayer`, `uiTooltipRich`,
  `uiTime`). The clipboard uses the existing `copyButton` data.
- Catalog: `resources/views/ui-catalog/foundations.blade.php` (`/ui`).
- Ported from the web library (`components/button`, `badge`, `avatar`,
  `tooltip`, `skeleton`, `progress`, `empty`, `notice`, `toast`, `clipboard`,
  `time`). Structure, states, keyboard and ARIA follow the library; colors
  are the Coolify tokens.

## Tokens

Defined on `:root` (light) and `.dark`. Use them in other groups.

| Token | Value | Use |
|---|---|---|
| `--ui-radius-xs` / `-item` / `-control` / `-card` / `-island` / `-full` | 4 / 6 / 8 / 10 / 12px / pill | Nested radius: outer > inner |
| `--ui-h-sm` / `-md` / `-lg` | 26 / 30 / 34px | Control heights. `--ui-h-control`, `--ui-h-field` = md |
| `--ui-h-icon-button` | 28px | Ghost icon button |
| `--ui-space-1` … `-6`, `--ui-gap-island`, `--ui-pad-section` | 4px … 24px, 8px, 24px | Spacing |
| `--ui-ease-standard` / `-out` / `-smooth` / `-in-out` | curves | Hover / size and menus / reveals / open-close |
| `--ui-duration-hover` / `-press` / `-layout` | 150 / 120 / 200ms | Motion |
| `--ui-focus-color`, `--ui-focus-ring` | accent 60%, 2px ring | Focus on controls (fields: accent border only) |
| `--ui-fg`, `--ui-fg-2`, `--ui-fg-3` | text ladder | Primary / descriptions / labels and meta |
| `--ui-line`, `--ui-line-strong`, `--ui-fill`, `--ui-fill-hover` | alpha | Lines and neutral fills |
| `--ui-floating-bg`, `--ui-shadow-menu` | | Floating layers |
| `--ui-<tone>`, `--ui-<tone>-text` | tones: `neutral accent success warning error info` | Base color (dots, fills) and text on a tint |

`data-tone="<tone>"` on any element sets `--ui-tone` and `--ui-tone-text`.
Every toned component renders it.

## Button

`<x-ui.button>`: the one button. Renders `<button>`, or `<a>` with `href`.

| Prop | Default | |
|---|---|---|
| `variant` | `default` | `default` (alias `secondary`), `primary`, `danger`, `ghost`, `none` (no look, for custom classes) |
| `size` | `md` | `sm` (26px), `md` (30px), `lg` (34px) |
| `square` | `false` | Icon only: a square. Give it a `label` |
| `label` | | `aria-label`; on a square button also its tooltip |
| `href`, `target` | | A link with the same look. `target="_blank"` adds `rel="noopener noreferrer"` |
| `navigate` | `false` | Link: SPA navigation (`wire:navigate` when the instance enables it) |
| `loading` | `false` | Spinner over the content (width stays), disabled, `aria-busy` |
| `loadingTarget` | | A Livewire action: adds `wire:loading.attr="disabled"`, `wire:loading.class="is-loading"`, `wire:target` |
| `disabled` | `false` | A disabled link has no `href`, `aria-disabled="true"`, `role="link"` |
| `pressed` | | Toggle: `aria-pressed`; a pressed ghost is the star yellow |
| `tooltip` | | Tooltip text. On a disabled button a focusable wrapper carries it |
| `danger` | `false` | Ghost only: red on hover |
| `type` | `button` | |

States: hover (fill a step up), focus-visible (accent ring), disabled, loading
(`.is-loading` or `aria-busy`), pressed. Slot: the label, icons at 14px
(`<x-ui.icon :size="14">`).

Look: default, primary and danger use the Coolify `.button`,
`.button-highlighted` and `.button-error` utilities, so the page CSS that
targets `.button` keeps working. They follow Gitbay exactly (values:
`DESIGN.md` Buttons): default (also `secondary`) is neutral, with no accent;
primary is the only accent. All three have the same gradient structure (top
lighter, bottom darker, 1px edge, lighter on hover): neutral a gray sheen,
primary the accent, danger red (Gitbay's danger tokens). Ghost is flat. Focus: a 2px
accent ring at 60% on every variant. Press: a CSS scale to 0.96 (the
library's Squish, without the spring). Disabled: the look at 50% opacity.

Old → new: `x-forms.button` renders `x-ui.button` and keeps all its props.
`defaultClass="button button-highlighted"` or `isHighlighted` → `primary`;
`isError` → `danger`; `noStyle` or a `defaultClass` without `button` →
`variant="none"` with that class. `authDisabled` / `tooltip` →
`tooltip`. Its derived Livewire loading target → `loadingTarget`.

## Icon

`<x-ui.icon name="servers" :size="16" />` wraps `x-reicon` at a size in px.
`label` makes it an image with that name; without it, it is decorative
(`aria-hidden`). Color: from the text (`class="text-warning"`).

Icon style: the user picks Outline (default) or Duotone in Appearance > Icons
(`localStorage.iconStyle`, set on `<html data-icon-style>` before paint in
`layouts/base`). `x-reicon` renders the outline glyph and, when the name has
one, the duotone glyph in two `<g>` groups (`.icon-outline`, `.icon-duotone`);
CSS in `resources/css/ui/foundations.css` shows one. So the setting changes at
once, with no reload and no flash, also after `wire:navigate`.

- At 14px and smaller (`:size` <= 14, or `size-2` .. `size-3.5` on
  `x-reicon`) the icon stays outline (`docs/decisions.md` row 8 of the library).
- `.ui-icon-lined` on a duotone icon in a small control outlines its pale shape, so it does
  not read as a solid blob (search, filter, settings at 16px).
- `variant="outline"` or `variant="duotone"` fixes the style (previews, catalog).
- Outline glyphs: the `$icons` map in `components/reicon.blade.php`; add glyphs
  there. Duotone glyphs: `resources/icons/duotone.php`, generated from the web
  library for only the names in the `MAP` of `scripts/build-duotone-icons.py`.
  To add one: add the name to `MAP` and run
  `python3 scripts/build-duotone-icons.py /path/to/web-library`. Names not in
  `MAP` stay outline. Filled set: not ported.

## Badge

`<x-ui.badge>`: pill, tag or label.

| Prop | Default | |
|---|---|---|
| `variant` | `status` | `status` (tinted pill + dot), `tag` (small label), `outline`, `text` (dot + label, for tables), `code` (mono value) |
| `tone` | `neutral` | `neutral accent success warning error info` |
| `dot` | status only | Show the 6px dot on `status` / `tag` |
| `live`, `spinning`, `hollow` | `false` | `text`: the dot's state |
| `icon` | | reicon name before the label, instead of the dot |

`<x-ui.badge.dot tone="success" live label="Running" />`: the 8px status dot
(`halo`, `live`, `hollow`, `spinning`; `label` for screen readers). Motion
stops with reduced motion.

Old → new: `x-beta-badge` → `<x-ui.badge variant="tag" tone="accent">Beta</x-ui.badge>`
(was a flask icon; now a label). `x-deprecated-badge` →
`<x-ui.badge variant="tag" tone="warning">Deprecated</x-ui.badge>`.

Not ported: `copy` pill (use `<x-ui.clipboard pill>`), `priority`, `color`
(any hex), `onremove`.

## Avatar

`<x-ui.avatar name="Ada Lovelace" />`: picture, or initials on the accent tint.

| Prop | Default | |
|---|---|---|
| `name` | required | Alt text, title and the initials |
| `src` | | Picture; if it fails to load, the initials show |
| `size` | `32` | 16 … 96 px |
| `shape` | `round` | `round` (people), `square` (projects, servers) |
| `status` | | Tone of a presence dot |
| `icon` | | reicon name on a neutral tile instead of initials |

Not ported: `mono` (mask) and the avatar group.

## Kbd

`<x-ui.kbd>Esc</x-ui.kbd>` or `<x-ui.kbd :keys="['⌘', 'K']" />`.

## Tooltip

Text tooltip: one shared layer, `<x-ui.tooltip.layer />` (in the layout
through `x-icon-tooltip`). It shows for every `[data-tooltip]` element and
every icon-only button or link (`aria-label` or `title`).

- Hover: after 500ms; when a tooltip closed less than 400ms ago, at once.
  Keyboard focus (`:focus-visible`): at once. Any key except Tab, a click
  or a scroll hides it. No tooltip on touch.
- Above the element, below when there is no room. `data-tooltip-wrap` lets a
  long sentence wrap. Close / Dismiss buttons get none.
- The target gets `aria-describedby` while it shows; an element without text
  gets the label as `aria-label`.

`<x-ui.tooltip text="Restart">…</x-ui.tooltip>` wraps any trigger
(`wrap` for long text). On one element, set `data-tooltip="…"`.

Rich tooltip: `<x-ui.tooltip label="More information"><x-slot:content>…</x-slot:content></x-ui.tooltip>`.
A popup with markup that the pointer can move into; opens on hover, focus and
click (touch), closes with Esc, a click outside or focus leaving. The slot is
the trigger (default: an info icon). `triggerClass`, `popupClass` add classes.

Old → new: `x-icon-tooltip` → `x-ui.tooltip.layer` (now with the hover
delay). `x-helper` → rich `x-ui.tooltip` (keeps `.info-helper` and
`.info-helper-popup`, its `helper`, `label`, `trigger` and `icon`).
`x-forms.button` tooltip → `x-ui.button tooltip`.

## Skeleton

`<x-ui.skeleton class="h-5 w-32" />`: a placeholder with a light band that
slides across (a static block with reduced motion). `circle`;
`:lines="3"` for text (the last line is shorter). Size and shape come from
`class`.

Old → new: `x-skeleton` → `x-ui.skeleton` (was a pulse; now the shimmer).

## Progress

`<x-ui.progress>`.

| Prop | Default | |
|---|---|---|
| `variant` | `bar` | `bar`, `ring`, `spinner` |
| `value`, `max` | 0, 100 | |
| `tone` | `accent` | `accent success warning error info neutral` |
| `size` | `md` | bar: `sm` 4px, `md` 6px, `lg` 8px. spinner: `xs` 12px, `sm` 14px, `md` 16px, `lg` 24px |
| `label` | | Text above the bar; the accessible name (or `aria-label`) |
| `valueText` | | Text above the bar at the right; `true`: the percent |
| `indeterminate` | `false` | bar: a segment glides across (steady with reduced motion) |
| `ring` | 44 | ring: size in px |
| `text` | | spinner: text after it |
| `inline` | `false` | spinner: inside a button or text, takes its color, no `role="status"` |

ARIA: `role="progressbar"` with `aria-valuenow/min/max/valuetext`; a spinner
is `role="status"` (`aria-live="polite"`).

Old → new: `x-loading` (`text`, `compact`) → `variant="spinner"`
(`compact` → `size="xs"`). `x-loading-on-button` → `variant="spinner" inline`.

Not ported: `target` marker and `share` variant; the page loading bar
(Livewire has its own).

## Empty

`<x-ui.empty title="No servers" description="…" icon="servers">`

| Prop / slot | | |
|---|---|---|
| `title` | required | |
| `description` | | |
| `icon` | | reicon name, or an `icon` slot with any markup |
| `size` | `base` | `sm`, `base`, `lg` |
| `heading` | `h2` | Element of the title |
| `dashed` | `false` | Dashed frame (drop target, placeholder) |
| `minimal` | `false` | Only the title as a grey line, 4rem tall (tables, charts) |
| default slot | | More content under the text |
| `actions` slot | | Buttons |

One surface only. On its own (not in a section, body or dialog) the
`.empty-state` is an island (`--island-bg`, `--island-radius`). In a section,
a body or a dialog it is one faint frame (1px `--tile-line`, `--ui-radius-card`,
no fill); dashed when `dashed`. In a standalone section body it has no frame
(the body is the frame). The inner `.empty-state-well` is only the centered
content block, not a box. The icon tile has the library's soft accent glow.

Old → new: `x-empty` (`title`, `description`, `size`, `iconName`, `icon`,
`contents` / `actions` slots) → `x-ui.empty`.

## Notice

`<x-ui.notice>`: a message in the page.

| Prop | Default | |
|---|---|---|
| `variant` | `callout` | `callout` (icon, title, text), `row` (dashboard notice: dot, title, detail, action), `verdict` (result of a check: big toned word, `role="status"`), `bar` (strip at the top of the page) |
| `tone` | `info` | `info success warning error accent` (`danger` = `error`) |
| `title`, `detail` | | `detail`: row / verdict line after the title (or the slot) |
| `icon` | tone icon | callout |
| `dismissible`, `onDismiss` | | callout: an × that runs the Alpine expression |
| `closable` | `true` | bar: an × that hides it |
| `action` slot | | row / verdict: usually one button |

Old → new: `x-callout` (`type`, `title`, `class`, `dismissible`, `onDismiss`)
→ `variant="callout"`. `x-banner` (`closable`) → `variant="bar"`.

## Toast

The `x-toast` queue (`window.toast(message, { type, description, html,
position, persistent })`) is unchanged; its markup uses `.ui-toast`:
icon on the first text line in the tone's color, title, description, and a
copy (shows on hover or focus) and dismiss ghost button at the top right.
`role="alert"` for errors, `role="status"` for the rest. A toast pauses while
the pointer is over it.

Not ported: the library's popover top layer and action button.

## Clipboard

`<x-ui.clipboard value="…" />`: a copy icon button. `resolve="$wire.getKey()"`
for a value that loads (a JS expression, may be a promise). `label` (default
"Copy to clipboard"). After a copy the icon is a check and the name is
"Copied" for 1.2s. Disabled when there is no value. Works on plain http
(textarea fallback, also inside modals). `pill`: the value in a round mono
pill with the copy button.

Old → new: `x-copy-button` (`value`, `resolve`, `label`) → `x-ui.clipboard`.

## Time

`<x-ui.time :datetime="$model->created_at" />`: relative time ("3 minutes
ago") that stays current (one shared 15s clock, paused while the page is
hidden), the exact date and time as its `title`. Renders
`<time datetime="…">`. `format`: `long`, `short`, `narrow`. Takes a Carbon,
a `DateTimeInterface`, an ISO string or Unix seconds; an invalid date shows
"—". The server renders the first text, so it also works without JS.
