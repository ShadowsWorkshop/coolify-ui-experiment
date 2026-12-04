# Coolify component system

One set of Blade components, `<x-ui.*>`, for the whole UI. They are ported
from the private web library (Svelte 5) and Gitbay to Blade + Alpine +
Livewire + Tailwind v4. Change a look in one component, and every page follows.

## Rules

- A component is `resources/views/components/ui/<name>.blade.php`
  (`<x-ui.name>`), or a folder for parts (`ui/dialog/footer.blade.php` is
  `<x-ui.dialog.footer>`).
- Its CSS is a class set in the group file `resources/css/ui/<group>.css`
  (`.ui-<name>`, `.ui-<name>-<part>`, state as `data-*` or `aria-*`). Pages do
  not restyle a component; they pass props.
- Use the existing Coolify tokens (`--color-*`, `--coollabs-*`, `--island-*`,
  `--input-*`, `--card-*`, `--table-*`, `--tile-*`). Shared new tokens are
  `--ui-*` in `ui/foundations.css`.
- Behaviour is Alpine (inline or `Alpine.data` in `resources/js`). Livewire
  works through `wire:model`, `wire:click` and other attributes passed with
  `$attributes`.
- Dark, light and the custom theme must work; keyboard and ARIA as in the
  library.
- Existing components (`x-forms.*`, `x-modal-confirmation`, `x-callout`, ...)
  render the new `x-ui.*` component inside and keep their props, so every
  existing page moves to the system without edits.
- Every component has a demo in the catalog (`/ui`, local only), in
  `resources/views/ui-catalog/<group>.blade.php`.
- Document each component (props, slots, states, which old component maps to
  it) in `docs/ui/<group>.md`.

## Components

| Component | Purpose | Old component or markup | Docs |
|---|---|---|---|
| `x-ui.button` | Button or link button: default, primary, danger, ghost, square icon | `x-forms.button`, `<button class="button">` | foundations |
| `x-ui.icon` | Reicon at a size, decorative or labelled | `x-reicon` with size classes | foundations |
| `x-ui.badge`, `x-ui.badge.dot` | Status pill, tag, label; status dot | `x-beta-badge`, `x-deprecated-badge`, hand-written pills | foundations |
| `x-ui.avatar` | Picture or initials | hand-written initials | foundations |
| `x-ui.kbd` | Key cap | `<kbd>` | foundations |
| `x-ui.tooltip`, `x-ui.tooltip.layer` | Text and rich tooltip | `x-icon-tooltip`, `x-helper` | foundations |
| `x-ui.skeleton` | Loading placeholder | `x-skeleton` | foundations |
| `x-ui.progress` | Bar, ring, spinner | `x-loading`, `x-loading-on-button`, hand-written spinners | foundations |
| `x-ui.empty` | Empty state | `x-empty` | foundations |
| `x-ui.notice` | Callout, row notice, verdict, top bar | `x-callout`, `x-banner`, `auth.alert` | foundations |
| `x-ui.clipboard` | Copy button or copy pill | `x-copy-button` | foundations |
| `x-ui.time` | Relative time | hand-written `diffForHumans` | foundations |
| `x-ui.field` | Label, helper, description, error around a control | `x-forms.*` label markup | forms |
| `x-ui.input` | Text, password, number field | `x-forms.input`, `x-forms.copy-input`, `<input class="input">` | forms |
| `x-ui.textarea` | Multi-line field | `x-forms.textarea` | forms |
| `x-ui.select` | Listbox select (single, multiple, searchable) | `x-forms.listbox` | forms |
| `x-ui.checkbox` | Checkbox, inline or settings row | `x-forms.checkbox`, raw checkboxes | forms |
| `x-ui.radio-group` | Radio group, plain or cards | raw radios | forms |
| `x-ui.switch` | Setting that applies at once | — | forms |
| `x-ui.segmented` | 2–5 view choices | hand-written fix-state switches | forms |
| `x-ui.number` | Number field with stepper | `<input type="number">` | forms |
| `x-ui.slider` | Range | — | forms |
| `x-ui.tag-input` | Values as chips | `.chip-input` markup | forms |
| `x-ui.date-picker` | Date | — | forms |
| `x-ui.color` | Hex color | `<input type="color">` | forms |
| `x-ui.file-upload` | Drop zone and file list | `<input type="file">` | forms |
| `x-ui.form` (`.section`, `.row`, `.actions`) | Form layout | hand-written grids | forms |
| `x-ui.dialog`, `x-ui.dialog.panel` | Modal and side sheet | `x-modal-input`, `x-modal-confirmation`, `x-process-dialog`, `x-domain-conflict-modal` | overlays |
| `x-ui.confirm` | "Are you sure?" | — (simple confirms) | overlays |
| `x-ui.popover` | Anchored panel | hand-written dropdown panels | overlays |
| `x-ui.menu` (`.item`, `.heading`, `.separator`) | Action menu | `x-table.row-actions`, `role="menu"` panels | overlays |
| `x-ui.command` (`.group`, `.item`) | Command palette look | `.command-palette*` markup | overlays |
| `x-ui.tabs` (`.tab`, `.panel`) | Link or in-page tabs | `x-resource-heading-tabs`, `x-backup-tabs` | overlays |
| `x-ui.disclosure` | Collapsible | `x-forms.collapsible` | overlays |
| `x-ui.pager`, `x-ui.pager.size` | Pager bar, page size | `x-client-pagination`, `x-page-size-select` | overlays |
| `x-ui.section` (`.heading`, `.link`) | Section island, page heading | `x-application.settings-section`, `x-section-heading` | overlays |
| `x-ui.card` | Collection tile | `.card-tile` markup | overlays |
| `x-ui.rows` (`.row`) | Key-value or list rows | hand-written `<dl>` / divided lists | overlays |
| `x-ui.table` (`.th`, `.sort`, `.row`, `.cell`, `.actions`, `.empty`, `.loading`) | Grid or `<table>` table | `.table-shell` / `.data-table*` markup, `x-table.sort-header` | data |
| `x-ui.stat` (`.group`) | Number or fact tile | `.system-tiles` / `.system-tile` | data |
| `x-ui.gauge` (`.group`, `.note`) | 270° gauge | `.resource-gauge` markup | data |
| `x-ui.ring` (`.group`, `.note`) | Usage ring | `.usage-ring` markup | data |
| `x-ui.area-chart`, `x-ui.chart.sparkline` | Lines over time, SVG trend line | Every chart |
| `x-ui.heatmap` | Activity calendar | — | data |
| `x-ui.logs` | Log viewer: Coolify, plain text and JSON formats | `get-logs` markup, `.logs-viewer*` lines | data |
| `x-ui.code`, `x-ui.code.block` | Inline code, code block | hand-written `<code>` / `<pre>` | data |
| `x-ui.diff` | Unified diff | — | data |
| `x-ui.markdown` | Prose | hand-written prose | data |

## Groups

| Group | Files |
|---|---|
| foundations | `ui/foundations.css`, `ui-catalog/foundations`, `docs/ui/foundations.md` |
| forms | `ui/forms.css`, `ui-catalog/forms`, `docs/ui/forms.md` |
| overlays | `ui/overlays.css`, `ui-catalog/overlays`, `docs/ui/overlays.md` |
| data | `ui/data.css`, `ui-catalog/data`, `docs/ui/data.md` |
