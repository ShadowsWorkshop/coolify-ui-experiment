# Forms

Form components: field, input, textarea, select, checkbox, radio group, switch,
segmented, number, slider, tag input, date picker, color, file upload, form.

- Files: `resources/views/components/ui/<name>.blade.php`, styles in
  `resources/css/ui/forms.css`, Alpine data in `resources/js/ui/forms.js`
  (tests: `forms.test.js`), demos in `resources/views/ui-catalog/forms.blade.php`.
- Ported from the web library (`components/<name>/*.svelte`): structure, states,
  keyboard and ARIA. Colors are the Coolify tokens: `--input-bg`, `--input-line`,
  `--input-locked-*`, `--color-accent`, `--color-error`, `--coollabs-*`.
- Text fields keep the Coolify `.input` utility (and `.listbox-trigger`,
  `.chip-input`) for their box, so the page rules in `app.css` (settings forms,
  tables) still apply.
- Livewire: put `wire:model` on the component. Text controls pass it to the
  `<input>`; composite controls (segmented, slider, tag input, date picker,
  color) bind it with `x-modelable`.
- Control height: `--ui-h-md` (30px) for inputs, selects, the chip input and
  segmented controls; `--ui-h-sm` (26px) for small ones. Textareas keep a 5rem
  minimum.
- Shared tokens used, with fallbacks:
  `--ui-radius-control` (0.375rem), `--ui-radius-panel` (10px),
  `--ui-radius-item` (6px), `--ui-focus-ring`, `--ui-shadow-dropdown`
  (`--shadow-dropdown`), `--ui-duration` (120ms). Group-private tokens:
  `--forms-fg`, `--forms-muted`, `--forms-line-strong`.

## Adopted components

The old components keep all their props and behaviour and render the new ones.
Pages do not change.

| Old | Renders | Notes |
|---|---|---|
| `x-forms.input` | `x-ui.field` + `x-ui.input` | id/name derivation, `wire:model` + dirty mark, `canGate`/`canResource`, `requiredWhen`, `labelSuffix` slot, `copyable`, `allowToPeak`, `loading`, error links. No lock icon (`lock` false). |
| `x-forms.textarea` | `x-ui.field` + `x-ui.textarea` | `useMonacoEditor` still renders `x-forms.monaco-editor`. `realtimeValidation`, `allowTab`, `monospace`, password mode. |
| `x-forms.checkbox` | `x-ui.checkbox variant="row"` | `instantSave`, `live`, `domValue`, `value` as the model name, `fullWidth`, gates. The label is trusted HTML (as before). |
| `x-forms.listbox` | `x-ui.select` | Every prop and attribute passes through. |
| `x-forms.inherited-listbox` | `x-forms.listbox` | Unchanged. |
| `x-forms.copy-input` | `x-ui.field` + `x-ui.input copy readonly` | |
| `x-forms.domain-input` | `x-ui.field` + `x-ui.input`, `x-forms.listbox` | |
| `x-forms.env-var-input` | `x-ui.field` | The input with the `{{ scope.VAR }}` suggestions stays in the component. |
| `x-forms.repository-paths` | `x-forms.input` | Unchanged. |
| `.chip-input` (CSS) | `x-ui.tag-input` | The box class is shared; the backup page still has its own markup. |

Not adopted: `x-forms.collapsible` (a disclosure: overlays group),
`x-forms.button` (foundations), `x-forms.monaco-editor`.

## field

`<x-ui.field>`: label, required mark, helper, description and error around one
control.

| Prop | Default | |
|---|---|---|
| `label` | null | Label text. |
| `for` | null | Id of the control. Also the base of `{for}-error` and `{for}-description`. |
| `required` | false | Shows `*`. |
| `requiredWhen` | null | Alpine expression: shows `*` while it is true. |
| `helper` | null | Info icon next to the label (`x-helper`). Without a label it shows after the control. |
| `description` | null | Muted text under the control. |
| `error` | null | Error text under the control (`role="alert"`). Replaces the description. A trailing URL becomes "Set them here.". |
| `errorKey` | null | Reads the error from Livewire `$errors`. |
| `group` | false | The label names a group: `role="group"` + `aria-labelledby`, a `<span>` label. |
| `disabled`, `readonly` | false | Data attributes for the look. |

Slots: default (the control), `labelSuffix` (after the label text).
The label row is 16px high, so fields side by side align. Give the control
`aria-describedby="{for}-error"` and `invalid` when there is an error.

## input

`<x-ui.input>`. Attributes (`id`, `name`, `wire:model`, `placeholder`, `x-*`)
go on the `<input>`.

| Prop | Default | |
|---|---|---|
| `type` | text | Any input type. `password`: show/hide button. `number`: −/+ stepper. |
| `value` | null | |
| `prefix`, `suffix` | null | Text in the box ("https://", "MB"). The wrapper becomes the box. |
| `icon` | null | Leading `x-reicon` name. |
| `reveal` | true | Password show/hide button (`aria-pressed`). Resets on `success` window event. |
| `copy` | false | `true` copies the field value; a string is a JS expression for the text. |
| `stepper` | true | Number: the −/+ buttons (`numberStepper`). |
| `lock` | true | Read-only: lock icon at the right. |
| `invalid`, `readonly`, `disabled`, `required`, `autofocus` | false | |
| `loading`, `loadingText` | false, "Loading..." | A loading box instead of the input. |
| `controlClass` | input | Box class (legacy `defaultClass`). |

States: default, focus (accent border), invalid, read-only and disabled (the
locked look: dashed `--input-locked-line`), loading.
A password field renders a static `type="password"` next to the Alpine
binding, so password managers find it before Alpine starts.
Old: `x-forms.input`.

## textarea

`<x-ui.textarea>`. Attributes go on the `<textarea>`.

Props: `value`, `invalid`, `readonly`, `disabled`, `required`, `autofocus`,
`allowTab` (Tab inserts two spaces), `spellcheck` (false), `monospace`,
`autosize` (grows with the text), `counter` (with `maxlength`: "12 / 200"),
`type="password"` (masked one-line field until revealed, with `reveal`),
`controlClass`, `maskClass`.
Old: `x-forms.textarea`.

## select

`<x-ui.select>` (old name `x-forms.listbox`). A button that opens a listbox.

Props: `id` (Livewire property), `htmlId`, `label`, `helper`, `required`,
`options` (`value`, `label`, `description`, `disabled`, `dot`
success|warning|error|neutral, `state`, `header`), `placeholder`, `emptyText`,
`live`, `onChange`, `onChangeArgs`, `wire` (false: client value), `value`,
`disabled`, `tooltip`, `portal`, `preserveValue`, `canGate`, `canResource`,
`autoDisable`, `multiple`, `searchable`, `searchPlaceholder`,
`searchEmptyText`, `allowCustom`, `countLabel`.

Keyboard (new): ↑ ↓ open and move (skip headers and disabled options),
Home / End, Enter or Space choose, typing jumps to a label, Esc closes and
focuses the trigger, Tab closes. Searchable: the keys work in the search field;
Enter chooses the active option, else the only match or the custom value.
ARIA: trigger `role="combobox"`, `aria-controls`, `aria-activedescendant`;
options `role="option"`, `aria-selected`, `aria-disabled`.
Errors: the `id` error, and `id.*` for `multiple`.
Not ported: the library's `look="button"` and the chip box of the multiple
select (Coolify shows the labels or a count in the trigger).

## checkbox

`<x-ui.checkbox>`. Attributes go on the `<input type="checkbox">`.

Props: `label`, `description`, `helper`, `checked`, `indeterminate`,
`disabled`, `invalid`, `variant` (`inline`: box then text; `row`: Coolify
settings row, text left, box right, the row hovers), `fullWidth`, `html` (the
label is trusted HTML). Slot: extra content under the label.
The 18px box is the Coolify anatomy (DESIGN.md): accent fill and a white check.
Old: `x-forms.checkbox` (`row`).

## radio-group

`<x-ui.radio-group>`: `role="radiogroup"`. Attributes (`wire:model`, …) go on
every radio; `class` and `aria-*` on the group.

Props: `options` (`value`, `label`, `description`, `disabled`), `name`,
`value`, `inline`, `variant` (`default` | `card`: outlined cards with an accent
border when chosen), `disabled`. Keyboard: the browser's radio keys.
Use it in `<x-ui.field group>` for a label.

## type-switch

`<x-ui.type-switch>`: a choice between a few types whose settings differ, as Connection type (server Connection
page): the chosen type in a spotlight card (icon tile, name, one line), the others on the "Switch to" board at its
right, with arrows to flip through them. Put the settings of the chosen type in the next section ("<type>
configuration"). Props: `options` (key → `label`, `line`, `icon`), `value` (first paint), `model` (Alpine expression
of the chosen key), `choose` (Alpine statement for a click on the board; `type` is the key), `locked` (Alpine
expression), `noun`. Used by Proxy › Configuration (Proxy type).

## switch

`<x-ui.switch>`: `<input type="checkbox" role="switch">` with an 18px track.
Attributes go on the input.

Props: `label`, `description`, `helper`, `checked`, `disabled`, `variant`
(`inline` | `row`). Use it for a setting that applies at once; use a checkbox
in forms with a Save button.

## segmented

`<x-ui.segmented>`: 2–5 short choices that switch a view (DESIGN.md
"Fix-state switch"). `role="radiogroup"`, buttons with `role="radio"`,
`aria-checked` and a roving `tabindex`. ← → (and ↑ ↓) move the choice.

Props: `options` (`value`, `label`, `icon`, `iconOnly`, `count`, `disabled`),
`value`, `size` (`md` 30px | `sm` 26px, with 26px / 22px options), `name` (hidden input).
Attributes (`wire:model`, `aria-label`) go on the group.

## number

`<x-ui.number>`: `x-ui.input type="number"` with the −/+ stepper
(`resources/js/number-stepper.js`: steps by `step`, keeps `min`/`max`).
Props: `value`, `suffix`, `invalid`, `readonly`, `disabled`, `required`.
Attributes (`min`, `max`, `step`, `wire:model`) go on the input.
Not ported: the library's `currency` format and the clamp on blur.

## slider

`<x-ui.slider>`: a native range input over a drawn track (keys, touch and
screen readers work as usual). Props: `value`, `min`, `max`, `step`, `label`,
`suffix` (value text and `aria-valuetext`), `hideValue`, `marks` (numbers or
`value`/`label`; labelled marks are buttons), `disabled`, `name`, `id`.

## tag-input

`<x-ui.tag-input>`: values as chips in the `.chip-input` box. Enter, comma or
semicolon adds; Backspace in the empty field removes the last chip; a pasted
list adds each item; blur adds the typed text. `suggest` (`value`, `label`,
`detail`) lists matches: ↑ ↓, Enter or Tab add, Esc clears (combobox ARIA).
Props: `value` (array), `suggest`, `placeholder`, `name` (hidden `name[]`),
`id`, `max`, `disabled`, `invalid`.
Not ported: `validate` / `check` callbacks (validate on the server).

## date-picker

`<x-ui.date-picker>`: an `.input` trigger and a month calendar. The value is an
ISO date (`2026-11-10`). Monday first. Keyboard in the calendar
(`role="grid"`, `aria-activedescendant`): arrows (day, week), Home / End
(week), Page Up / Down (month; with Shift: year), Enter or Space pick, Esc
closes. Footer: Today, Clear.
Props: `value`, `min`, `max`, `placeholder`, `name`, `id`, `clearable`,
`disabled`, `invalid`, `align` (`start` | `end`).
Not ported: `time` and `range` (no use in Coolify yet).

## color

`<x-ui.color>`: swatch and hex code; the panel has presets (arrows move, Enter
picks, Esc closes), a hex field and the browser's color picker. The value is a
lowercase hex string. Props: `value`, `presets`, `placeholder`, `name`, `id`,
`disabled`, `invalid`.

## file-upload

`<x-ui.file-upload>`: drop zone and file list. Attributes (`wire:model`,
`name`, `id`) go on the `<input type="file">`, so Livewire uploads work.
Files that do not match `accept` or are larger than `maxSize` (bytes) are
removed before the upload, with a message; the server still validates.
Props: `accept`, `multiple`, `maxSize`, `hint`, `disabled`, `invalid`.

## form

Layout only (Coolify keeps Save buttons; the library's SaveBar and draft are
not ported).

| Component | Props | |
|---|---|---|
| `x-ui.form` | — | `<form class="ui-form">`; attributes (`wire:submit`) on the form. 16px gaps. |
| `x-ui.form.section` | `title`, `description`, `info` | A titled group; a divider between sections. `info`: help in an info icon next to the title. |
| `x-ui.form.row` | `columns` (2) | Grid with 1–4 columns from 640px; one column below. A child with `data-span="full"` takes the row. |
| `x-ui.form.actions` | `align` (`end` \| `start` \| `between`) | The buttons. |
