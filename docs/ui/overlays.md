# Overlays

Overlays and navigation: dialog, confirm, popover, menu, command, tabs, disclosure, pager, section, card, rows.

- CSS: `resources/css/ui/overlays.css` (in `@layer components`, so Tailwind utilities that callers pass win).
- Behaviour: `resources/js/ui/overlays.js` (`uiMenu`, `uiPopover`, `uiTabsScroller`, `window.uiDialog`, `window.uiTabsKeydown`).
- Catalog: `resources/views/ui-catalog/overlays.blade.php` (`/ui`, local only).
- Colors are Coolify's (`--island-*`, `--coollabs-*`, `--tile-*`); structure, keyboard, ARIA and states follow the web library.
- Shared tokens used (with fallbacks until foundations defines them): `--ui-radius` (0.5rem), `--ui-radius-sm` (0.375rem), `--ui-focus-ring`.
- Buttons inside the components are `x-ui.button`.

## Dialog — `<x-ui.dialog>`

One panel over a scrim (library `Dialog`): header (title, description, actions, ×) with a faint divider, a plain body that scrolls (no inset box), an optional footer under a faint divider.

| Prop | Default | |
|---|---|---|
| `title`, `description` | null | Header text (`aria-labelledby` / `aria-describedby`). |
| `size` | `md` | `sm` 24rem, `md` 32rem (normal dialogs, confirms), `lg` 44rem (big forms), `xl` 64rem (reports, wide tables), `full` (the window), `auto` (caller sets the width in `panel-class`). Side sheets: `sm` 20rem, `md` 28rem, `lg` 40rem. |
| `placement` | `center` | `left` / `right`: a side sheet (drawer) with the same parts. |
| `open` | false | First state. |
| `wire-open` | null | Livewire bool property to entangle the open state with. |
| `dismissable` | true | False: no Esc, scrim click or ×; only the footer buttons close it. |
| `close-event` | null | Livewire event dispatched when it closes. |
| `flush` | false | Body without padding and own scroll. |
| `id` | random | For the window events and the ids. |
| `panel-class`, `body-class` | | Extra classes. |

Slots: `trigger` (a click opens), default (body), `footer` (buttons right-aligned, primary last), `actions` (header buttons left of ×), `media` (left of the title).
State: the Alpine property `open` (use `open = false` in the footer).
Events: window `open-dialog` / `close-dialog` with `{ id }` (`close-dialog` without id closes all).
Behaviour: focus stays inside (`x-trap.inert.noscroll`); on open the focus goes to `[data-autofocus]`, else the first visible body field, else the first footer button (not on touch screens). Esc closes only the dialog that opened last.

### Dialog with a sidebar

Slot `nav` of `<x-ui.dialog>` (and of the panel): the sections of a big form at the left, full height; the header, body
and footer are the column at the right; the panel has a fixed height (42rem), so a change of section does not move it.
Put `<x-ui.dialog.nav-item icon label active>` buttons in it: the items of the main sidebar (`menu-item`, the accent
fill for the current one; `active` is an Alpine expression) and, first, an optional
`<p class="ui-dialog-nav-title">Name<small>line</small></p>`. Keep the section in Alpine state around the dialog
(`x-data="{ tab: 'route' }"`), show each section with `x-show`, use `flush` and a scrolling body. Fields keep their label
above, as on every page. Slot `header` replaces the title (e.g. the name of the section:
`<h3 class="ui-dialog-title" x-text="…">`). Under 720px the sidebar is a row above the body. Used by Proxy › Routing
(the form of a custom route).

### `<x-ui.dialog.panel>`

The scrim and panel alone, teleported to `<body>`, for components that keep their own Alpine state (old modals).
Props: `show` (Alpine property name, default `open`), `close` (JS that closes; default `show = false`), `title`, `description`, `size`, `placement`, `close-on-escape`, `close-on-backdrop`, `close-button`, `flush`, `autofocus`, `id`, `panel-class`, `body-class`, `header-class`; other attributes go on the panel.
Slots: default, `header` (replaces the title; give your heading the id `{id}-title`), `actions`, `media`, `footer`.
Classes for parts in the body: `.ui-dialog-actions` (a button row of one step), `.ui-dialog-media[data-tone=danger]` (warning tile).

## Confirm — `<x-ui.confirm>`

"Are you sure?" (library `ConfirmDialog`). Props: `title`, `description`, `tone` (`primary` | `danger`: warning tile, red confirm), `confirm-label`, `cancel-label`, `warning` (callout title; default with `confirm-text`: "This cannot be undone."), `confirm-text` (type this exact text to enable confirm; Enter confirms), `checkboxes` (`[['id', 'label', 'checked']]`), `action` (Livewire method; called with the chosen checkbox ids when there are checkboxes), `open`, `wire-open`, `id`.
Slots: `trigger`, default (more fields under the description).
Events: `confirmed` (`{ selected }`) after the action. It cannot close while the action runs; typed text and choices reset on close.
Coolify's delete flow (checkbox step, typed name, password step) stays `<x-modal-confirmation>`; it renders the same panel.

## Popover — `<x-ui.popover>`

A panel anchored to a trigger (library `Popover`): any content. Props: `align` (`start` | `end`), `width` (CSS), `padding` (4px, default true), `label` (`aria-label`), `panel-class`. Slots: `trigger`, default.
The trigger gets `aria-haspopup="dialog"` and `aria-expanded`. Focus moves to the first control inside; Esc closes and focuses the trigger; a click outside or Tab out closes it. The panel is `position: fixed` (escapes scrolling cards, also inside a dialog), placed under the trigger or over it when there is no room, and follows on scroll and resize. Opaque, also inside a dark well.

## Menu — `<x-ui.menu>`

A dropdown menu (library `Menu`). Props: `align` (default `end`), `label`, `panel-class`, `hover`. Slots: `trigger`, default (items), `danger` (red items under a separator).

**Dropdown button (`hover`).** Use `<x-ui.menu hover>` for every labelled button that opens a menu (a caret after the label): "New …" / "Add …" menus, Links, Export, Actions, and the caret of `<x-split-action>`. A mouse or pen on the trigger opens the menu after 120ms, without moving the focus. It stays open while the pointer is on the trigger or the panel, and closes 250ms after the pointer leaves both (the delay lets the pointer cross the 4px gap). Click, Enter, Space and ↓ open it as before and move the focus to the first item; a click on a menu opened by hover keeps it open (no more hover close). Esc closes it. Touch uses click only. A disabled trigger does not open. Icon-only row menus (`x-table.row-actions`), selects and the team switcher stay click-only.

`<x-split-action>`: the main button and a caret, both `--ui-h-md` (30px). The caret is `<x-ui.menu hover>`; items are `<x-ui.menu.item>`, and `open = false` in an item closes the menu.

- `<x-ui.menu.item>`: a button, or a link with `href` (wire:navigate unless `:navigate="false"`). Props: `icon` (reicon name), `shortcut`, `checked` (true/false: `menuitemcheckbox`; with `radio`: `menuitemradio`; slot `check` for an Alpine-driven check), `danger`, `disabled`, `keep-open`.
- `<x-ui.menu.heading>`: a group title. `<x-ui.menu.separator>`: a hairline.

Keyboard (WAI-ARIA menu button): ↓ / ↑ on the trigger open it on the first / last item; in the menu ↓ ↑ Home End move, a letter jumps to the next item that starts with it, Esc closes and focuses the trigger, Tab closes. A click on an item closes the menu, also when the item opens a dialog.

## Command — `<x-ui.command>`

The look of the command palette (style only: the global search keeps its own logic and markup; both use the `.command-palette*` classes). Props: `placeholder`, `loading`, `input-attributes` (e.g. `['x-model' => 'query']`), `label`. Slots: default, `scope` (buttons at the right of the field), `empty`.
`<x-ui.command.group label>` and `<x-ui.command.item>` (props `icon`, `image`, `create`, `badge`, `hint`, `meta`, `href`).

## Tabs — `<x-ui.tabs>`

Library `Tabs`. Link tabs (items with `href`): a `<nav>` of links, the current one `aria-current="page"`. In-page tabs (`model`: an Alpine property of the scope around): `role="tablist"`, roving tabindex, ← → Home End move and choose; panels are `<x-ui.tabs.panel model value>`.
Props: `items` (`[['value', 'label', 'href', 'count', 'dot', 'dotLabel', 'disabled', 'active', 'navigate']]`), `value` (current), `model`, `variant` (`fill`: coollabs tint; `underline`: 2px accent line), `label`, `scroll` (one row with arrow buttons when tabs are off-screen; the active tab scrolls into view on load and after wire:navigate), `bordered`, `list-class`.
Slot: other tabs (`<x-ui.tabs.tab value href model active count dot disabled>`) or links.

## Disclosure — `<x-ui.disclosure>`

Library `Collapsible`. Props: `title`, `look` (`inline`: text toggle with a chevron, body in an outlined box; `card`: outlined card with the header row as the toggle), `open`, `model` (bind to an Alpine property instead), `description` and `count` (card: meta at the right; inline: "(3)"), `id`, `content-class`. Slots: default, `actions` (card, outside the toggle), `meta` (card).
`aria-expanded` / `aria-controls`, body `role="region"`; it folds with `x-collapse`.

## Pager — `<x-ui.pager>`, `<x-ui.pager.size>`

Pager bar: summary, page size menu, previous / next. Alpine expressions run in the scope around (`page`, `totalPages`). Props: `summary`, `total`, `page-size-model`, `storage-key`, `options`, `previous-action`, `next-action`, `previous-disabled`, `next-disabled`, `label`. Hidden while `total` is at most the smallest page size.
`<x-ui.pager.size>`: props `model`, `livewire`, `options`, `selected`, `storage-key`, `disabled`. A menu of sizes (menuitemradio) and "Custom…" (a 1–100 number field); the choice is kept in localStorage.

## Section — `<x-ui.section>`, `<x-ui.section.heading>`, `<x-ui.section.link>`

The section island (Coolify `.application-settings-section`; library `Section`): one rounded surface (`--island-bg`, `--island-radius`), a header with a faint divider, a plain body (no inset box). Below lg, and on canvas pages, the island has a faint hairline. A section in a section or a dialog is flat: a small title row, no second box. Props: `title`, `href` (the title is a link, wire:navigate), `description` (or the older `helper`; HTML allowed), `flush` (body without padding; it runs to the island's sides and bottom), `collapsible` (title toggles the body; window event `open-settings-section` with `{ id }` opens and scrolls to it), `open`. Slots: default (body; none: header only), `badges`, `actions`, `media`.
`<x-ui.section.heading>`: a heading on the page or at the top of a `.section-island`. Props `title`, `subtitle`, `href`, `action-label`, `icon`; slots `actions`, `titleAction`. `<x-ui.section.link>`: its "View all" link.

## Card — `<x-ui.card>`

The collection tile (Coolify `.card-tile`; library `ResourceCard`). Props: `name`, `href` (the whole card is a link), `description` (two lines; or the default slot), `meta`, `icon` (reicon; initials without it; slot `avatar`), `value` (big number at the top right), `compact` (one row; the description is the tooltip), `dim` (offline: faded until hover), `external`, `navigate`. Slots: `actions` (show on hover or focus), `pinned` (always).
Lay out with `grid grid-cols-[repeat(auto-fill,minmax(15.5rem,1fr))] gap-2`.

## Rows — `<x-ui.rows>`, `<x-ui.rows.row>`

Rows split by hairlines. `variant="kv"` (a `<dl>`; rows with `label` and the value in the slot, `mono`) or `variant="list"` (a `<ul>`; rows with `title`, `description`, `href`, slots `leading`, `actions`). Props on the list: `padded` (side padding, for a flush body), `label-width`.

## Old components

Each keeps all its props, slots, attributes and events, and renders the new component.

| Old | New | Notes |
|---|---|---|
| `x-modal-input` | `x-ui.dialog.panel` | `subtitle` is the description, `headerActions` the actions, `footer` the footer; `closeOutside`, `wireOpen`, `closeEvent`, `isLarge`, `fixedHeight` kept. Esc moved into the panel (top dialog only). |
| `x-modal-confirmation` | `x-ui.dialog.panel` | Same steps and logic; danger tile in the header; step button rows are `.ui-dialog-actions`. |
| `x-process-dialog` | `x-ui.dialog.panel` | `header` slot with the status; `closeWithX` turns off Esc and the scrim. |
| `x-domain-conflict-modal` | `x-ui.dialog.panel` | Style only. |
| `x-popup` | (floating surface) | Style only: the opaque `surface-popover` panel, `.button`. `x-popup-small` already uses that surface; unchanged. |
| `x-table.row-actions`, `x-table.row-action` | `x-ui.menu`, `x-ui.menu.item` | Now with menu keyboard navigation. `x-table.dropdown` (listbox for filters) is not changed. |
| `x-resource-heading-tabs` | `x-ui.tabs scroll` | The scroller logic moved to `uiTabsScroller`. |
| `x-backup-tabs` | `x-ui.tabs` | Links, or in-page tabs on `activeSection` (`service-schedule`). |
| `x-forms.collapsible` | `x-ui.disclosure` | `look="inline"`. |
| `x-client-pagination` | `x-ui.pager` | |
| `x-page-size-select` | `x-ui.pager.size` | `canGate` / `canResource` become `disabled`. The size list is a menu (menuitemradio) now. |
| `x-application.settings-section` | `x-ui.section` | |
| `x-section-heading`, `section-heading-link` | `x-ui.section.heading`, `x-ui.section.link` | |
