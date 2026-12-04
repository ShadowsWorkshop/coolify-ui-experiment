# Data

Data display: table, stat, gauge, ring, charts, area chart, heatmap, logs, code,
diff, markdown. CSS: `resources/css/ui/data.css`. JS: `resources/js/ui/data.js`
(ring and gauge math, `uiHeatmap`) and `resources/js/ui/area-chart.js`
(`uiAreaChart`). Demos: `/ui` (Data).

Shared tokens used with a fallback (foundations adds them): `--ui-radius`,
`--ui-radius-sm`, `--ui-radius-lg`, `--ui-success`, `--ui-warning`,
`--ui-danger`. Everything else uses the Coolify tokens (`--table-line`,
`--table-band`, `--tile-line`, `--tile-fill`, `--input-bg`, `--input-line`,
`--coollabs-*`, `--color-*`, `--font-mono`, `--font-logs`).

## Table

`<x-ui.table>` and its parts. One API for the CSS-grid tables Coolify uses
(`as="grid"`, the default) and a real `<table>` (`as="table"`). The component
renders Coolify's base classes (`.table-shell`, `.data-table`,
`.data-table-header`, `.data-table-row`, `.table-sort-header` in `app.css`), so
old and new tables look the same, and a change to those classes changes both.

```blade
<x-ui.table columns="minmax(12rem,1fr) 8rem 3rem" label="Servers" min-width="600px" persist="servers" sort="name-asc">
    <x-slot:head>
        <x-ui.table.th column="name">Name</x-ui.table.th>
        <x-ui.table.th column="resources" type="number">Resources</x-ui.table.th>
        <x-ui.table.th align="right"><span class="sr-only">Actions</span></x-ui.table.th>
    </x-slot:head>
    @forelse ($servers as $server)
        <x-ui.table.row :link="route('server.show', $server)" link-label="Open {{ $server->name }}" wire:key="server-{{ $server->id }}">
            <x-ui.table.cell label="Name">{{ $server->name }}</x-ui.table.cell>
            <x-ui.table.cell label="Resources" :sort="$server->resources_count">{{ $server->resources_count }}</x-ui.table.cell>
            <x-ui.table.actions><x-table.row-actions>…</x-table.row-actions></x-ui.table.actions>
        </x-ui.table.row>
    @empty
        <x-ui.table.empty text="No servers yet." />
    @endforelse
</x-ui.table>
```

### Resize and sort (from the Gitbay table)

A controller (`uiTable` in `resources/js/ui/data.js`) runs on tables with a
`head` and a grid template (`columns`), a real `<table>`, or headers with a
`column`. Other tables stay as they are.

- **Resize:** drag the edge of a header. Focus the edge and use ← → (16px a
  step). Double-click an edge to reset the widths. The first drag keeps the
  natural widths of all visible columns, so only that column moves. The last
  column takes the rest and has no edge. Minimum: 64px. Columns hidden by
  breakpoints or container queries are skipped, and come back with their kept
  width. Wider than the frame: the table scrolls sideways. Stacked rows
  (`collapse`, below 640px) ignore the widths. `:resizable="false"` turns it off
  for a table, `:resize="false"` for one column.
- **Sort:** a header with a `column` is a sort button. A new column starts A to
  Z for text, and high to low for `type="number"` and `type="date"`. The same
  column again flips the order. A table is never unsorted. Values: the cell's
  `sort` (e.g. a count or a timestamp), else its text. Text sorts naturally
  ("web-2" before "web-10", case-insensitive). Empty values and "-" are last in
  both directions. The sort is stable (equal values keep their order).
  Enter and Space on a header sort, as on any button.
- **Where the rows sort:**
  - Rows rendered on the server, all on the page (Blade or Livewire
    `@foreach`): the table sorts the rows in the DOM. This is instant and
    needs no request. Set the first sort with `sort="name-asc"`.
  - Rows in an Alpine `<template x-for>` with a client pager: set
    `model="sortBy"`. The table writes `"key-dir"` into that variable, the page
    sorts its data, and the table dispatches `ui-table-sort` (e.g.
    `x-on:ui-table-sort="page = 1"`).
  - Rows paged on the server: keep `<x-ui.table.sort action="…">` in the
    header (a Livewire request; the server sorts).
- **Kept in this browser:** the widths, the sort and the hidden columns, in
  localStorage `coolify.table.<persist>`. The default key is the column keys.
- **Livewire:** a morph (`wire:poll`, an action) gives the DOM back. A
  MutationObserver applies the widths and the sort again in the same task, so
  rows do not jump.
- **Keyboard:** ↑ ↓ Home End move the focus between rows from a focused row or
  row link. Enter opens the link.
- **Live values:** a cell whose `data-sort` changes (e.g.
  `x-bind:data-sort="stats.cpu ?? ''"` in a row that loads its values) sorts
  the table again, so a sorted column stays sorted when the values arrive.

### Column visibility

A table with `persist` can hide columns. Put `<x-ui.table.columns
table="<persist>" />` in the page toolbar (e.g. `x-show="viewMode === 'table'"
x-cloak` when the page also has a grid view). It is a "Columns" button
(`x-ui.menu`) with a checkbox (`menuitemcheckbox`) per header, labelled with the
header text, and "Show all columns". The button says "N hidden" while columns
are hidden.

- **Always shown:** the first column (the row's identity, e.g. Server) and
  headers with `:hideable="false"` (e.g. Actions): listed checked and disabled.
  One other column always stays: its checkbox is disabled while it is the last.
- **Hidden column:** its header and cells get `data-col-hidden`
  (`display: none`), and `uiTable` takes its track out of the grid template
  (`--ui-table-cols` on the inner element, from the outer one's value; `repeat()`
  is expanded) and its minimum out of `--ui-table-min`, so the row stays aligned
  and the table scrolls sideways later. Resized widths (`--ui-table-resized`)
  count only the visible columns. Kept widths fit one set of columns (like the
  web library table): when the menu shows or hides a column, the kept widths
  are dropped (`tableWithHidden()`), so every visible column takes its
  template width again (a column that comes back is not 64px, and Actions keeps
  its width) and the table fits its frame. A cell with `span="cpu memory"` (a note over
  several columns, after the column cells; the page places it) moves over the
  visible ones and hides when none of them shows.
- **Sort:** a sort by a column that gets hidden goes back to the table's `sort`,
  else to the first visible sortable column, and dispatches `ui-table-sort`
  (with `model`, the page variable changes too).
- **Kept:** `hidden` in `coolify.table.<persist>`, next to the widths and the
  sort; restored on reload and after browser Back. Every table with the same
  `persist` on the page shows the same columns and, after a resize, the same
  widths (the /servers Favorites and other servers tables share
  `servers-table`). The menu sends a `ui-table-columns` window event
  `{ table, hidden }`; each table keeps it. A resize sends `ui-table-widths`
  `{ table, widths }` to the other tables with the key.
- **Default:** all columns show while the user has not chosen
  (`tableDefaultHidden()` in `data.js` returns none). That function is the hook
  for defaults by window width later; no config.
- In use: /servers (`servers-table`), dashboard Servers
  (`dashboard-servers-table`), and the `/ui` table demos.

### Column lines

`lines` draws a 1px line (`--table-line`, as Gitbay's `line-table`) between
the columns, over the full row height. The cells take the padding (10px 16px)
instead of the row and the row gap; right-aligned cells fill their column and
put the value at the end. Stacked rows (below 640px) have no column lines, and
stacked rows never keep the `min-width` (no sideways scroll).

### Server table

`<x-server-table.head>` and `<x-server-table.cells>` (in
`resources/views/components/server-table/`) build the server tables of the
/servers list and the dashboard (and the `/ui` demo): Server (`x-server-icon`,
name and status badge on one line (`.server-name-line`, in the container `.server-name-box`: when
it is too narrow for the name and the full badge, the badge shows only its dot, screen readers still
read its label, and the status line under the name starts with the state word (`.server-state-label`),
so the state is always text; the widths per label are in `resources/css/ui/data.css`), status badge `facts.badge` (`ReadsServerUsage::serverBadge()`: `state`,
`label`, `tone`, `note`) — Online, Issue, Unreachable, Unknown, Disabled,
Transferred — then the badge note `facts.badge.note` in the badge tone
(`.server-status-note`: why the server is not Online, e.g. "Proxy not
running", "Sentinel out of sync" or "Coolify does not connect: unreachable 7+
days", from `Server::disabledCause()`; a line with a note wraps to two lines)
and the description, else "OS · architecture"), CPU, Memory and
Disk (`x-ui.meter`), Inbound (↓ receive) and Outbound (↑ transmit), each in
B/KB/MB/GB per second and sorted as numbers, Updates (count, "N security" in
the warning tone) and Actions (labelled; the slot, e.g. the star, then a settings button to the
server page: pass `href` or, in an x-for row, `href-bind`; not sortable, no
resize edge). Use `<x-ui.table lines columns="var(--server-table-cols)"
class="server-table">` (52px rows like Gitbay, cells padded 8px 12px; 960px
before it scrolls sideways, so it fits a 1280px window). Rows in a
`<template x-for>` use `x-bind:link` (not `x-bind:href`), so the star does not
open the server. The row
is `x-data="serverTableRow(uuid, { facts, target })"`
(`resources/js/server-usage.js`): it calls `$wire.serverStats(uuid)` when it
scrolls into view and then at most every 30 s while visible, like the rings.
`facts` come with the page (`serverTableFacts()` in `ReadsServerUsage`);
`target` gets the values as `stats` for a page that sorts its own data
(`model="sortBy"`), and the state as `usageState`, so a card or row of the same
server starts with them. Usage states: `loading` (faint pulsing bars on the
values, `data-usage="loading"`), `ok`, and the states without values (`off`,
`empty`, `unreachable`, `unusable`, `disabled`, `error`): the five usage cells
hide and the last cell (`.server-table-usage-note`, over columns 2–6, last in
the DOM so that a DOM sort still finds each column) says why, e.g. "No usage:
server unreachable". "—" means one value is missing, or no saved patch check
(updates). The Columns menu hides any column except Server and Actions
(`:hideable="false"`); the usage note has `span="cpu memory disk inbound
outbound"`, so it covers the usage columns that still show.

| Part | Props | Notes |
|---|---|---|
| `x-ui.table` | `as` (`grid`, `table`), `columns` (grid template), `label` (accessible name), `collapse` (true), `framed` (true), `min-width`, `loading`, `loading-rows` (5), `cols`, `table-class` (grid: classes on the inner `.data-table`), `resizable` (true), `persist` (storage key; the Columns menu finds the table by it), `sort` (first sort, `key-asc` / `key-desc`), `model` (Alpine sort variable), `lines` (false: column lines) | Slots: `head` (its attributes, e.g. a page grid class, go on the header row), default (rows), `footer`. `framed=false` inside a flush card. `loading` shows skeleton rows and sets `aria-busy`. |
| `x-ui.table.th` | `align`, `column` (key: sort button and kept width), `type` (`text`, `number`, `date`), `sortable` (true), `resize` (true), `hideable` (true; false: the Columns menu cannot hide it), `sort` (`asc`, `desc`: `aria-sort` for server-side sorting) | `columnheader` / `<th scope="col">`. The first header never hides. |
| `x-ui.table.columns` | `table` (the `persist` key), `size` (`md`) | The Columns menu (see Column visibility). Other attributes (`x-show`, `x-cloak`) go on its wrapper. |
| `x-ui.table.sort` | `label`, `asc`, `desc`, `first`, `model`, `then`, `action`, `current` | For tables paged on the server: Livewire (`action` + `current`, spinner while loading). First click sorts by `first`, the next flips. Tables with all rows on the page use `th column` instead. |
| `x-ui.table.row` | `href`, `link`, `link-label`, `link-title`, `clickable`, `active` | `link`: a link over the row (`wire:navigate`); buttons, links, inputs, labels, tooltips and `[data-row-ignore]` in the cells stay above it, so a click or Enter on them never opens the row (grid only). Rows in a `<template x-for>`: `x-bind:link` + `x-bind:link-label`. `link-title` (or `x-bind:link-title`): the link's hover text, e.g. a full name that a cell can cut. `href` (or `x-bind:href` for rows in a `<template x-for>`): the whole row is a link (grid only; then put no buttons in it). `clickable`: focus, pointer, Enter / Space call the click handler (`wire:click`, `@click`). `active`: selected fill. |
| `x-ui.table.cell` | `label`, `align`, `sort`, `span` | `label` shows before the value when rows stack. `sort`: the value its column sorts by. `span`: the column keys a note cell covers (grid). |
| `x-ui.table.actions` | — | Right-aligned cell for icon buttons or `x-table.row-actions`. |
| `x-ui.table.empty` | `text` | Or a slot (e.g. `<x-empty size="sm">`). |
| `x-ui.table.loading` | `rows`, `cols` | Skeleton rows; `x-ui.table loading` renders them for you. |

States: rows, hover band, active row, focus ring on link and clickable rows,
sorted header, resize edge (hover, focus, drag), empty, loading, stacked rows
below 640px (`collapse`), sideways scroll under `min-width`.

Old → new:

| Old | New |
|---|---|
| `<div class="table-shell">` / `.data-table` wrapper | `<x-ui.table>` |
| `.data-table-header grid-cols-[…]` | `<x-slot:head>` + `columns="…"` |
| `.data-table-row grid-cols-[…] border-b …` | `<x-ui.table.row>` (row lines come from the table) |
| `<x-table.sort-header>` | `<x-ui.table.th column="…">` (all rows on the page), or `<x-ui.table.sort>` (paged on the server; `x-table.sort-header` renders it, same props) |
| `<a class="absolute inset-0">` in a row + `relative z-10` on cells | `<x-ui.table.row link="…" link-label="…">` |
| `<x-table.loading target="…">` (wire:loading overlay) | stays for reloads; `loading` for the first load |

Ported from Gitbay: column resize (drag, ← →, kept widths), client sort
(click, number / date / text, stable, empty last, kept sort), the server-sort
mode, the row link with controls above it, and ↑ ↓ Home End between rows.
Added here (not in Gitbay): column visibility (`x-ui.table.columns`).
Expandable rows: `<x-slot:details>` on `x-ui.table.row` (grid tables) opens a panel below the row; Alpine
`open` in the row tells the state. The panel has the row's columns (and follows a resize): start its content
at a column with `col-start-3 col-end-[-1]`. Not ported: row selection (`bind:selected`), virtual rows,
row animation, the totals footer row, right-click row menus, and the built-in
pager (Coolify has `x-table-pagination` and `x-client-pagination`).

## Stat

`<x-ui.stat>`: one number with a label, as a `<dl>`. `variant="stat"`: the big
number on the collection card frame. `variant="info"`: a fact tile (server page
details).

| Prop | Notes |
|---|---|
| `label` | Required. |
| `value` | Text or number; `—` when null. The slot replaces it (rich value, e.g. a badge). |
| `variant` | `stat` (default), `info`. |
| `delta` | e.g. `+12%`, `-4.2%`. |
| `trend` | `up`, `down`, `flat`. Default: from the sign of `delta`. |
| `good` | Default: up is good. `false` for errors and latency (red when up). |
| `hint` | Small line under the value ("Last 30 days"). |
| `loading` | Skeleton value, `aria-busy`. |
| `href` | The whole tile is a link (`<a class="ui-stat">` around the `<dl>`, `wire:navigate`), a stronger frame on hover. |

Slots: `icon` (an 18px stroke SVG), `chart` (e.g. `x-ui.chart.sparkline`),
`hint` (replaces the prop for a rich hint, e.g. a red "1 unreachable").
`<x-ui.stat.group variant="…">` lays out a wrapping row.

Old → new: `.system-tiles` / `.system-tile` (server details) →
`<x-ui.stat.group variant="info">` + `<x-ui.stat variant="info">` (done).

## Gauge

`<x-ui.gauge>`: a 270° arc in the brand color, amber from 70 %, red from 90 % of
full scale, a knob at the value, the label above, the readout in the middle,
the caption and the 0 / max ends below. No value: an empty arc and `—`.
`role="meter"` with `aria-valuenow`.

| Prop | Notes |
|---|---|
| `label` | Shown upper case; also the accessible name. |
| `value` | Static value (null: no data). |
| `max` | Full scale (100). |
| `unit` | `percent` (default), `mbit` (kbit/s, Mbit/s, Gbit/s), or a unit text (`GB`). |
| `caption`, `caption-bind` | Static text, or an Alpine expression. |
| `max-text` | Text at the max end. Default: `max`. |
| `bind` | Alpine expression of the value: the gauge follows it (live). |

`<x-ui.gauge.group :off="…">` is the row (4 columns, 2 below 900px; `off` or
`data-off` fades it); `<x-ui.gauge.note>` is the note under it.

Old → new: the `.resource-gauge` markup in `x-server-resource-gauges` →
`x-ui.gauge` (done; the old CSS is removed).

## Meter

`<x-ui.meter>`: one percent as a thin bar (48 × 4px, rounded, on a faint
track) and the value after it ("21.5 %", one decimal, tabular figures). The
ring tones: green (`--ui-success`), amber from 70 %, red from 90 %. No value:
an empty track and "—". Props: `label`, `value`, `bind` (Alpine expression;
uses `window.uiMeter`, with no `x-data` of its own, so a row link under it
stays clickable). For table cells; a card uses `x-ui.ring`. For a value that is not a usage
(more is better, as the days a certificate has left), set `tone` (`''`, `warn`,
`bad`) and `text` ("54 d") yourself.

## Ring

`<x-ui.ring>`: a 28px usage ring, green, amber from 70 %, red from 90 %, with
the percent and the label beside it. Props: `label`, `value`, `bind` (Alpine).
`<x-ui.ring.group>` is the row; `<x-ui.ring.note>` the short note ("Metrics
off"). Tones are `data-tone` (`warn`, `bad`, `none`; for a value that is not a usage also `info`, blue, and `neutral`, grey). `data-usage="loading"` on
the row (or on a cell with `x-ui.meter`) shows each value as a faint pulsing
bar instead of "—", so loading never looks like a missing value. In
`.ui-rings-inline` the labels always show; a narrow row wraps.

Old → new: the `.usage-ring` markup in `x-server-usage-rings` → `x-ui.ring`
(done; the old CSS is removed).

## Charts

`<x-ui.chart.sparkline :values="[…]" label="…">`: a pure SVG trend line (no
axes) for stat tiles and table cells. Props: `values`, `label`, `height` (32),
`area` (true).

`live` with `x-data="uiSparkline({ initial, categories, event, key, format, label })"`
(`resources/js/metric-charts.js`): the line follows a Livewire event, and the pointer shows a value and its time. Line
color: `--ui-spark`.

Every chart over time is the area chart below.

## Area chart

`<x-ui.area-chart>` with `uiAreaChart()` (`resources/js/ui/area-chart.js`): lines
over time on one value axis, drawn as SVG by the page, without a chart library.
First used by Resource usage on the server Overview
(`components/server-resource-gauges`, `serverUsageChart()` in
`resources/js/server-usage.js`).

What it does:

- **Layout fits the card.** The values start at the edge of the title, the plot
  runs to the edge of the legend, the first time label starts at the plot and
  "now" ends at its right edge. The time axis steps evenly ("5m ago" … "now";
  the step is the smallest of 1, 2, 5, 10, 15, 30 minutes, 1, 2, 3, 6, 12 hours or
  1 day that gives at most 6 steps). When the samples are shorter than the range,
  the axis starts where they start, back to a whole step.
- **Fills keep their color.** Each line has an opaque tint of its color on the
  card background (40 % at the top, 6 % at the bottom); the highest line is
  drawn first, so each band shows its own color and overlaps do not turn muddy.
  The tints follow a theme change.
- **Lines never lie.** Curves are monotone (they never overshoot a sample).
  Missing data is a gap, not a joining line: a part ends where two samples are
  further apart than three times the usual interval of that line (at least 30 s),
  measured on the samples only, so a line sampled every few minutes stays one line.
  A line that starts before the range starts at the left edge with its value then.
  Each line ends at "now": its live value at the time it was read, then flat.
- **Hover anywhere.** The crosshair snaps to a sample of the densest line (or
  stays at the pointer inside a gap); every line shows its value at that time,
  between its own samples, so sparse lines have a marker on the crosshair too.
  The hover follows the pointer once per frame with a short glide (none with
  reduced motion). The tooltip shows the time, each value and an optional amount
  ("1.4 GB of 3.8 GB").

Blade (the card, the legend, the SVG, the hover and the states):

| Prop | Notes |
|---|---|
| `title`, `unit` | Header title and the small text after it ("Usage", "%"). |
| `label` | What the chart shows, for screen readers. |
| `height` | Minimum height of the plot (`13rem`). |
| `empty-text`, `failed-text` | Text when there is no data, or when it could not load. |

While it loads, the card shows a skeleton in the shape of a chart (value labels, a dashed grid, a soft line with its
fill, time labels) with a shimmer, and the legend values are placeholders.

Slots: `legend` (replaces the default legend: each line's swatch, name and
newest value, its caption on hover), `actions` (header controls). Put the chart's
Alpine data in `x-data` (pass PHP values with `{{ Js::from($value) }}`: Blade
does not run `@js()` inside a component tag), and the line colors as CSS variables
`--area-line-<key>` on the card (a class, with light and dark steps). Check the
colors with the dataviz skill.

JS: `uiAreaChart(source, options)`. The page gives the data through hooks, each
called with the chart as `this`:

| Hook | Returns |
|---|---|
| `lines()` | The lines to draw, in fixed order: `[{ key, name }]`. A hidden line is left out; the others keep their colors. |
| `samples(key)` | `[[timestampMs, value], …]`, sorted by time. |
| `live(key)` | `{ at, value }` newer than the samples, or null. |
| `range()` | The time range in ms. |
| `ready()`, `failed()` | Loading and load error (defaults: true, false). |
| `amount(key, value)` | Text after a value in the hover (default `''`). |
| `caption(key)` | Hover text of a legend item (default `''`). |
| `init()`, `destroy()` | The page's own setup (timers, fetches) and cleanup. |

Options: `fullRange` (false: the axis starts where the samples start; true: always the
whole range, for a time range picker), `yMax` (100), `yTicks` (`[0, 25, 50, 75, 100]`), `yLabel(v)` (`"50%"`),
`valueLabel(v)` (`"37%"`), `labelWidth` (34 px, the width of the widest value
label). Page state next to the chart: `withChartData(uiAreaChart(source), {
history: null, async fetch() {…} })` copies it onto the chart (getters stay
getters), so the hooks read it through `this`.

```js
import { uiAreaChart, withChartData } from './ui/area-chart.js';

export function diskChart() {
    return withChartData(uiAreaChart({
        lines: () => [{ key: 'disk', name: 'Disk' }],
        samples(key) { return this.history?.[key] ?? []; },
        range: () => 60 * 60000,
        ready() { return this.history !== null; },
        async init() { this.history = await this.$wire.diskHistory(); },
    }), { history: null });
}
```

```blade
<x-ui.area-chart title="Disk" unit="%" label="Disk usage over the last hour"
    x-data="diskChart()" class="disk-chart" />
```

Tests: the math (axis step, gaps, clipping, smoothing, tints) is in
`resources/js/ui/area-chart.test.js` (`node --test`).

Charts fed by a Livewire event (`refreshChartData-…`): `metricChart({ event, lines, kind, range, initial })` in
`resources/js/metric-charts.js`, with the class `metric-chart` for the colors. A line: `{ key, name, field, times?, scale? }`.
`range` names the Livewire property of the time range.


Scale: `yMax` may be a function of the chart (called with the chart as `this`) for a scale that follows the data;
the value labels are then its quarters (Proxy › Overview: the next round step over the highest value, at least 5 %).

## Heatmap

`<x-ui.heatmap>`: an activity calendar, one cell per day, 7 rows (Sun–Sat) by
`weeks` columns, five levels of the accent.

| Prop | Notes |
|---|---|
| `data` | `['2026-10-06' => 3]` or `[['date' => …, 'count' => …]]`. |
| `weeks` | 53. |
| `end` | Last day. Default: the latest date in `data`, else today. |
| `unit`, `label` | "3 deployments on Nov 2, 2026"; the grid's accessible name. |
| `months`, `weekdays`, `legend`, `summary` | Parts on / off (all true). |
| `compact` | Smaller cells (e.g. in a table row). |

Keyboard: the grid is one tab stop (ARIA grid); arrows, Home and End move the
active day (`aria-activedescendant`). The summary line shows the day under the
pointer. It scrolls to the newest week on narrow screens.

Not ported: the pop-in animation and the floating tooltip (the summary line
shows the day instead).

## Logs

`<x-ui.logs>` is the one log viewer of the app. Container logs use it through
`livewire:project.shared.get-logs` (proxy, Sentinel, databases, services and the
Logs page); other pages pass `lines`. The deployment log keeps its own view.

| Prop | Notes |
|---|---|
| `lines` | `[['time' => …, 'level' => debug/info/warn/error, 'text' => …]]` or strings. A missing level is read from the text. Changed lines from Livewire are picked up. |
| `label` | Toolbar title and the name of the table. |
| `wrap` | Long lines wrap at first, in Plain text and JSON. Live logs remember the user's choice. |
| `actions-target` | Selector of an empty `wire:ignore` element in a section header: all controls go there (`x-teleport`), so the table starts under the header. In full screen they show in the viewer. |
| `empty-text`, `empty-hint` | Text when there are no lines. |
| `live`, `ranges`, `collapsible`, `expanded`, `timezone`, `file-name` | Set by `get-logs`. |

Slots: `toolbar` (more buttons; they can call `appendLine({ time, level, text })`)
and `header` (above the viewer, the collapsible title of `get-logs`).

Views, remembered in `localStorage` (`coolify-log-format`):

- **Coolify**: an `x-ui.table` with When, Level and Message, one line per row. A
  click, Enter or Space opens the row: the message, every field and the raw line,
  in the details box of Recent activity.
- **Plain text**: the lines exactly as the container wrote them, without the
  Docker time. Colours are spans around the same text.
- **JSON**: JSON lines pretty printed and coloured. Other lines become an object
  with `time`, `level` and `message` (and `fields`, `container` when known).

`resources/js/log-format.js` reads the lines: Traefik text and JSON (also access
logs, where the HTTP status sets the level), Caddy, pino, MongoDB, logfmt
(`level=…`), `ERR` / `WRN` / `INFO`, `[error]`, `<Error>`, `LOG:`, Redis and
timestamps at the start of a line. Any other text is an info message. The time on
a row is the line's own time when it names an exact moment, else the Docker time.

`tokenizeLogText` colours the message, the details and Plain text: times, addresses
and ports, URLs, file paths, HTTP methods and status codes, numbers, durations, quoted
strings, `key=value` and level words, with the `.ui-code-*` colours. The tokens join back
to the exact text, lines over 4,000 characters stay plain, and results are cached. Level
colours: Error red, Warning amber, Info `tone="blue"`, Debug `tone="accent"`.

Rows are built with DOM text nodes only: log text is untrusted, so never use
`x-html` or `innerHTML` here. The table has its natural height and the shared pager
in its footer (25, 50 or 100 rows, kept in `coolify.page-size.logs`), so only the rows of
one page exist. When, Level and Message sort with the normal table headers, When newest
first by default; sort and filters run over all loaded lines, in all three views. New
lines come in on page 1 and do not move a reader on a later page. Next and previous match
go to the page of the match. The browser keeps at most 50,000 lines.

All controls are small and sit in one row, in this order: search (with count, next and
previous; Enter, Shift+Enter), Refresh, Level, containers (when a log has several), time
range, Live / Paused (as Proxy > Metrics), Display options (view, timestamps, wrap, color,
"Show only matching lines", lines to load) and Actions (copy, download, download all,
full screen). Live re-reads the chosen range every 2 seconds and drops
lines that fall out of it; Paused stops that and keeps the lines. The default range is
15 minutes. `GetLogs::LOG_RANGES` is the allow-list: the browser sends only its key, and
`--since` gets a fixed value. Copies and downloads of a live log come from the server,
which hides secrets, keep the log order, and "Copy" and "Download" follow the range.
Test hooks: `data-log-range`, `data-log-live`, `data-log-refresh`,
`data-log-display-options`, `data-log-actions`, `data-log-format`, `data-log-option`,
`data-log-level-menu`, `data-log-level-filter`, `data-log-search`, `data-log-match`,
`data-log-pager`, `data-log-rows`, `data-log-line`, `data-log-details`.

## Code

`<x-ui.code>`: inline code, 12px mono on the control fill.

`<x-ui.code.block>`: a header (title or language, copy button) and a scroll
area.

| Prop | Notes |
|---|---|
| `code` | The text. Or the slot (escaped HTML). |
| `language`, `title` | Header text (`title` wins). `language` `yaml` or `env` (with `code`) also gives syntax colors. |
| `copy` | Copy button (`x-copy-button`), true. |
| `lines` | Line numbers (with `code`). |
| `wrap` | Wrap long lines. |
| `max-height` | Height limit of the scroll area. |

Syntax colors: `App\Support\CodeHighlight` (keys, values, numbers, comments, punctuation; classes `ui-code-key`,
`-string`, `-number`, `-punct`, `-comment`), for yaml and env only. Not ported: the other languages of the library's
highlighter and the code editor.

## Files

`<x-ui.files>`: FileEditor of the web library (as n4-supervisor's running config). Left the
TreePane: a header band (the root with its open-folder icon, the file count) over the FileTree: 28px rows, 12px indent
per level, a small chevron on folders, material-icon-theme icons (`App\Support\FileIcons`, a subset in
`public/vendor/material-icon-theme`), folders first, A–Z. A closed folder opens and is chosen; the open, chosen folder
closes; → and ← open and close. Right-click: Open (a file) and Copy path (the root + the path). Right: the open files as
tabs (icon, name, ×; a file opens a tab, closing the shown tab shows the next one or the folder), then the chosen file
(FileView: a header band with icon, name, "N lines · size" and Copy file; CodeLines: a line-number gutter that stays put
while the code scrolls sideways, indent guides per 2 spaces, yaml, env, Caddyfile and HTML colors) or the chosen folder
(FolderView: its entries in `x-ui.table`, then its README). Side by side from a 48rem wide component (a container
query), else the tree (at most 12rem) over the file. Props: `files` (path → content), `root`, `open`, `file-actions`
(path → a list of icon buttons for the file header, `[['key', 'label', 'icon', 'danger']]`, whose click sends the window
event `ui-files-action` with `{ action, path }`; or path → a tag text), `:tree="false"` (one file as in
the browser: its file view only, its header with the full path, no TreePane, no tabs, no folder views, so nothing
else opens), `lines`, `editable` and `model`.

**Height.** `lines` (20) is how many lines of a file show at once and the code scrolls inside. With the tree the file area
has one fixed height (as FileEditor of n4), so opening another file does not move the page: a short file's frame fills it.
With `:tree="false"` the file is only as tall as its lines. The "Lines" field in the file header (`data-files-lines`, 5
to 200) changes it for every `x-ui.files`, and the browser keeps it (`coolify.ui-files.lines` in localStorage).
`:lines="false"` turns this off: no field, and the component fills the height that you give it (a class).

**Editing.** `editable model="prop"` (the open file), or `editable :models="[path => 'prop.key']"` (those files, also with
the tree): the same file view, with a transparent textarea
(`data-files-editor`, `wire:model`) exactly over the lines. It is as large as the code and only the frame scrolls, so
caret, selection and long lines stay aligned. The lines are colored in the browser by
`resources/js/ui/code-highlight.js`, with the same rules and HTML as `App\Support\CodeHighlight`: change both. Tab and
Shift+Tab indent (Escape and then Tab leaves the field), Enter keeps the indent. There is no save button: put
`<x-unsaved-bar targets="prop">` beside it, or use it in a dialog with its own Save (the Pages features of Proxy ›
Configuration: `model="form.html"`). HTML keeps its state across lines (comments, tags, CSS in `<style>` and
JavaScript in `<script>`): `CodeHighlight::lines` and `highlightLines` give the same output.

**File header.** `file-actions` path → a text shows it as an accent tag after "N lines · size" ("Read only · Managed by
Coolify"); icons in the header are duotone.

Not ported: CodeEditor, SaveBar, tree edits, Markdown and SVG preview, lazy folders, uploads, the grid view.

## Waterfall

`<x-ui.waterfall>`: the web library's Waterfall: one row per span on a shared time axis (ms), each bar where it starts
and as long as it takes (a request's timing). Labels indented by `depth`, the length at the right, a `detail` beside
the bar (below it when there is no room), ticks and grid lines; hover or focus a row and the others fade. Props:
`spans` (`label`, `duration`, `start`?, `depth`?, `tone`? or `color`?, `detail`?), `total`, `label`, `ticks` (4).

## Diff

`<x-ui.diff :patch="$patch">`: DiffView of the web library. A unified patch
(`git diff`, parsed by `App\Support\DiffPatch`, a port of `patch.ts`) as one
frame per file: a header band (collapse chevron, file icon, path or old → new,
status tag, `+N −M`, copy path), then the hunks with old and new line numbers.
Above the files: "N files changed", `+N −M` and a Unified / Split switch
(`view`: the first layout; `:controls="false"` hides the row). Syntax colors per
line (yaml, env, Caddyfile, HTML: `App\Support\CodeHighlight`), changed words marked in paired
removed / added lines, long lines wrap. Files over `large-lines` (400) wait for
"Load diff". A file without hunks says why (binary, mode change, rename, empty).
Used by Proxy › Configuration (a version's changes).

Not ported: the build-on-scroll of files (rendered on the server), the
`fileActions` snippet, highlight state across lines (multi-line comments).

## Markdown

`<x-ui.markdown>`: prose for release notes, help and descriptions: headings,
paragraphs, lists, links, inline code, code blocks, quotes, rules and tables.
`source`: Markdown, rendered with `Str::markdown` (raw HTML stripped, unsafe
links dropped). Or put trusted HTML in the slot.

Not ported: heading anchors, a table of contents, GitHub alerts and task lists.
