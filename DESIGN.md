# Coolify UI design system

This file has two parts:

- **Part 1, Portable design language:** the look and feel of the Coolify UI,
  with no dependency on Coolify code. It has the principles, a copy-paste token
  sheet in plain CSS, and the anatomy of each component with exact values. Use
  it to give another app the same feel. It works with any stack (plain CSS,
  Tailwind, React, Vue, Blade).
- **Part 2, Coolify implementation:** how Coolify applies the language with its
  Livewire + Blade + Alpine + Tailwind v4 frontend: the components, routes, page
  shells, and the rules for this repository.

When you change a shared value in Coolify, update Part 1 and Part 2 in the same
change.

---

# Part 1. Portable design language

## P1. The feel

- **Compact and calm.** 13–14px UI text, 30px controls, small radii, short
  labels. The data is the hero, not the chrome.
- **Islands, not boxes.** Depth comes from a few surface steps (backdrop,
  island, control), faint 1px lines, and very soft shadows. Never put a box in
  a box (no card-and-well), and never use thick borders or heavy floating
  shadows.
- **Sections are islands.** Each top-level section, standalone empty state, or
  standalone list is one rounded island, like the sidebar and the top bar: a
  bold title, the description as a line under it, a faint divider, then the
  fields. There is no inner box. On desktop the islands sit on the backdrop
  with no border; below 1024px (and on canvas pages) the island has a faint
  hairline because the page has the island color. Inside an island or a
  dialog, a sub-section is flat content, and content that needs grouping
  (an empty state, a drop zone, a list) gets one faint frame at most.
- **Flat buttons.** Buttons have a 1px edge all round and no bottom edge.
  Hover changes only the fill; a press scales the button to 0.96 (Gitbay). Sidebar items
  are plain rows with no icon tiles.
- **Dark gray, not black.** Dark mode page canvas and the top bar are neutral
  `#141414`. Cards, inputs, and menus step up from it in small neutral steps
  (`#181818`, `#1a1a1a`, `#1d1d1d`); tiles and table rows are `#121212`. The brightest
  text is a soft white (`#d9d9d9`), not pure white. Light mode is pure neutral
  gray.
- **One accent.** Coolify purple in both themes (`#6b16ed`, hover `#7317ff`,
  pressed `#5a12c7`, light text and icons `#a391ff`). Yellow
  is only for real warnings. In the default dark theme the sidebar, including
  the logo cell, has the canvas color (`#141414`), so all islands share one
  neutral color. Users who want a colored sidebar can pick a custom theme. The dark command palette
  has a light purple tint. The page canvas stays neutral.
- **Quiet text.** Sentence case. A clear text ladder: primary, dim, faint.
  No em dashes in UI copy.

## P2. Token sheet

Copy this sheet into the app's global CSS. Put the dark values on the selector
the app uses for dark mode (here `.dark` on `<html>`). Use the tokens in every
component; do not hard-code a gray in a component, because then it does not
follow the theme.

```css
:root {
    /* Type */
    --ui-font-sans: 'Geist Sans', Inter, system-ui, sans-serif;
    --ui-font-mono: 'Geist Mono', ui-monospace, SFMono-Regular, Menlo, monospace;

    /* Surfaces (light: pure neutral) */
    --ui-canvas: oklch(98.5% 0 0);          /* page background and sidebar */
    --ui-panel: #ffffff;                    /* top header bar */
    --ui-island: #ffffff;                   /* sections, standalone empty states, dialogs */
    --ui-backdrop: #fafafa;                 /* behind the islands (desktop) */
    --ui-frame-line: rgb(0 0 0 / 4.5%);     /* one faint frame; island hairline below lg */
    --ui-control-bg: #f8f8f8;               /* inputs, select triggers */
    --ui-control-border: rgb(0 0 0 / 7%);
    --ui-menu-bg: oklch(96% 0 0);           /* dropdown, listbox, popover (opaque) */
    --ui-menu-border: oklch(14.5% 0 0 / 0.1);
    --ui-hover: oklch(92.2% 0 0);           /* menu option and row hover */
    --ui-divider: oklch(92.2% 0 0);
    --ui-chrome-border: rgb(0 0 0 / 6%);    /* sidebar and header edges */

    /* Text */
    --ui-fg: oklch(14.5% 0 0);
    --ui-fg-dim: oklch(40% 0 0);            /* card titles */
    --ui-fg-faint: oklch(50% 0 0);          /* labels, descriptions, meta */

    /* Accent and status */
    --ui-accent: oklch(49.65% 0.2709 289.33);     /* purple */
    --ui-accent-top: oklch(52.34% 0.287 289.16);  /* primary button gradient */
    --ui-accent-bottom: oklch(43.76% 0.2369 289.82);
    --ui-accent-fg: #ffffff;
    --ui-success: oklch(48% 0.135 149.58);
    --ui-warning: oklch(50% 0.105 80);
    --ui-error: oklch(52% 0.2 27.33);

    /* Depth */
    --ui-card-shadow: 0 1px 2px rgb(0 0 0 / 5%);
    --ui-menu-shadow: 0 4px 12px rgb(0 0 0 / 0.12), 0 2px 4px rgb(0 0 0 / 0.08);
    --ui-modal-shadow: 0 24px 64px rgb(0 0 0 / 0.55), 0 4px 16px rgb(0 0 0 / 0.4);

    /* Motion */
    --ui-ease-out: cubic-bezier(0.23, 1, 0.32, 1);
    --ui-ease-drawer: cubic-bezier(0.32, 0.72, 0, 1);
}

.dark {
    /* Surfaces (dark: pure neutral dark gray) */
    --ui-canvas: #141414;              /* page and top bar */
    --ui-panel: #121212;               /* cards and table headers, not the top bar */
    --ui-island: #141414;
    --ui-backdrop: #0c0c0c;
    --ui-frame-line: rgb(255 255 255 / 4.5%);
    --ui-control-bg: #191919;
    --ui-control-border: rgb(255 255 255 / 5.5%);
    --ui-menu-bg: #1d1d1d;
    --ui-menu-border: #1f1f1f;
    --ui-hover: #262626;
    --ui-divider: rgb(255 255 255 / 7%);
    --ui-chrome-border: rgb(255 255 255 / 4%);

    /* Text */
    --ui-fg: #d9d9d9;                  /* soft white: text, titles, active items */
    --ui-fg-dim: oklch(76.99% 0 0);
    --ui-fg-faint: oklch(65% 0 0);

    /* Accent stays purple. Yellow is the warning color, not the accent. */
    --ui-accent: #6b16ed;
    --ui-accent-top: #7317ff;
    --ui-accent-bottom: #5a12c7;
    --ui-accent-fg: #ffffff;
    --ui-accent-light: #a391ff;
    --ui-sidebar: #141414;
    --ui-card: #121212;
    --ui-success: oklch(72.27% 0.192 149.58);
    --ui-warning: oklch(88.13% 0.1507 91.7);
    --ui-error: oklch(66% 0.2 27.33);

}
```

Rules for the tokens:

- Dark translucent white fills are half strength (a card is 2.5% white, a row
  hover 1.25%), so stacked fills stay dark instead of washing out to grey.
  Selection indicators keep full strength so they stay readable: the active
  segmented-control pill, the current option in a switcher menu, a
  keyboard-selected row, and the current step. Separators drawn as fills,
  skeleton loaders, and data bars are not surfaces and keep their values too.
- Islands are opaque (`--ui-island`). A faint frame (`--ui-frame-line`) has no
  fill of its own, so it takes the island color. Input fields are opaque
  (`--ui-control-bg`) with a soft border, so they read the same everywhere.
- Floating surfaces (menus, popovers, tooltips, modals) must be opaque. Use
  `--ui-menu-bg`, never a translucent value, or the content behind shows
  through.
- Keep the page canvas, cards, menus, and logs pure neutral (chroma 0). The
  default dark sidebar, the logo cell above it, and the dark command palette
  are the tinted surfaces.
- **Dark lightness level.** The canvas and the header panel are `#141414`. To
  change the level, move every dark surface and border token by the same
  amount (canvas, panel, menu, hover, borders, and the Coolify surface ladder),
  so the steps between layers stay the same. If you move only some of them, a
  hover fill can become darker than its menu.
- Primary buttons, focus rings, and active navigation use purple in both
  themes. Secondary (default) buttons never use purple. Warning yellow is not an accent.
- Do not hard-code the brand purple (`#6b16ed`, `rgb(107 22 237 / …)`,
  `rgb(163 145 255 / …)`, `#8a4dff`), the dark canvas (`#141414`), or the
  card color (`#121212`) in component CSS. Use the tokens: `--color-brand`,
  `-hover`, `-press`, `-light`, `-ring`, `-foreground`,
  `--color-sidebar`, `--color-app`, and `--color-card`. For a translucent tint, use
  `color-mix(in srgb, var(--color-brand) 14%, transparent)`. A custom theme
  (`html[data-theme="custom"]`) overrides only these tokens, so a hard-coded
  value stays purple when the user picks another color.
- The custom theme has four colors: Sidebar, Selected (the current page in
  the sidebar), Accent, and Background. The accent gives the brand fill and its
  hover, press, and ring shades, and `--color-brand-foreground` (the
  computed `--theme-accent-foreground`, so text stays readable on a light color
  such as yellow). The surface, border, and text tokens come from one ladder
  in `app.css` that mixes the readable text color into the background. The
  sidebar uses the same ladder with the sidebar color, and it can have the
  other light/dark scheme than the page (`data-sidebar-scheme`; `dark:`
  utilities follow it). When you add a color token, give it a value in that
  ladder.
- A translucent fill on a control that sits directly on the page (not in a
  card or table) shows the page backdrop through it. Mix the tint
  with the canvas instead:
  `color-mix(in srgb, var(--color-brand) 6%, var(--color-app))`. Controls in
  cards keep the translucent tint, so they blend with the card.

## P3. Scales

| Scale | Values | Use |
|---|---|---|
| Text | 11px | meta, section labels, card descriptions, header links |
| | 12px | badges, small descriptions, code snippets |
| | 13px | navigation, buttons, table cells, card titles (semibold) |
| | 14px | inputs, menu options, empty-state titles |
| | 24px | page titles (with a 13px faint summary below) |
| Weight | 500 / 600 | 500 for labels and buttons, 600 for titles |
| Height | 24px | badges |
| | 30px | buttons, inputs, select triggers, segmented controls (token `--ui-h-md`) |
| | 32px | menu options, navigation rows |
| | 40px / 48px | table header / table rows |
| Radius | 6px | menu options, navigation rows |
| | 8px | buttons, inputs |
| | 10px | menus and popovers (6px options + 4px inset), faint frames |
| | 12px | islands (sections, standalone empty states, dialogs) |
| | full | badges, pills |
| Spacing | 16px / 24px | island padding: 16px top, 24px sides and bottom (20px below lg) |
| | 16px | page gutters on small screens |
| | 8px | gap between islands (use a flex or grid gap, not margins) |
| Motion | 120ms | color, border, and focus changes |
| | 150ms | menu swaps, row hover |

Nested boxes follow `outer radius = inner radius + inset`. There is no card
and well: an island holds content or one faint frame, never a second box.

## P4. Components

Class names below are examples. Keep the values and structure.

### App shell

- Desktop (1024px and up) is a set of **islands** on a backdrop: the sidebar
  (with the logo cell as its top), the top bar (breadcrumb bar), the settings
  rail on settings pages (1280px and up), and the content. Each island has a
  12px radius and sits 8px from its neighbours and the window edges. There are
  no dividers between them; the gaps separate them. Island and backdrop:
  `#ffffff` on `#fafafa` in light mode, `#141414` (`--ui-canvas`) on `#0c0c0c`
  in dark mode. Content scrolls inside its island and never shows in a gap.
- On a page with settings sections (and on the dashboard), the content island
  dissolves: the content column shows the backdrop, and each top-level section
  is an island, 8px
  apart and flush with the top bar and the sidebar. Pages without sections
  (lists, the dashboard) keep the content island with cards inside it.
- Below 1024px there are no islands: a sticky mobile top bar and a drawer.
- In dark mode, an island is `--ui-canvas` (`#141414`). Tables use
  `--ui-panel` (`#121212`) for the rows and a darker mix for the header row.
- In light mode the sidebar island is the island color. In the default dark
  theme the sidebar island, including the logo cell, is `#141414`, the same
  color as the top bar and content islands, with no tint. A custom theme sets
  its own sidebar color.
- The top bar is a 40px island (8px from the top) that starts one gap after
  the sidebar island. It is opaque and does not change when the page scrolls.
- Keep the chrome borders faint. A strong border on near-black looks like a
  line drawn on the page.

### App header (logo cell)

- The logo cell is the top of the sidebar island, in the 48px top bar row. It
  is as wide as the sidebar island: 216px expanded, 56px collapsed (the
  sidebar column minus the 8px gap).
- Expanded: the wordmark (15px semibold, tight tracking, `--ui-fg`), then the
  version on the same baseline (10.5px medium, `--ui-fg-faint`), with 6px
  between them. The wordmark lines up with the nav icons below it (22px from
  the island edge). An update badge sits at the right end.
- Collapsed: only the 20px logo mark, centered.
- The update badge is a small pill: 18px high, 6px side padding, 9.5px
  semibold text, fully rounded, a 10% fill, and a 25% inset ring of the same
  color. It is purple in light mode and warning yellow in dark mode. While an
  update runs, the same pill says "Updating". It hides when the sidebar is
  collapsed.
- The mobile drawer starts with the same wordmark and version in a 48px row
  with a bottom border, and a 32px close button on the right. It has no update
  badge.

### Mobile header

- Below the desktop breakpoint (1024px) a sticky top bar replaces the desktop
  top bar and sidebar. It is about 56px high (12px vertical padding, 16px side
  padding, 24px from 640px), translucent (95% of `--ui-panel`) with a small
  blur, and has a faint bottom border.
- Left: the logo mark (18px) in a 32px tile with an 8px radius and a neutral
  fill (`rgb(255 255 255 / 6%)` in dark mode), then the team switcher. The
  team name truncates.
- Right, with 4px gaps: status indicators (configuration warnings, active
  deployments), the update badge, the user menu, and a 36px sidebar button
  (the same sidebar glyph as the desktop collapse toggle). The sidebar button
  opens the drawer from the right.

### Sidebar navigation

```css
.nav-section { padding: 4px 10px; font-size: 11px; font-weight: 500; color: var(--ui-fg-faint); }
.nav-item {
    display: flex; align-items: center; gap: 10px;
    height: 32px; padding: 0 10px; border-radius: 6px;
    font-size: 13px; font-weight: 500; color: var(--ui-fg-dim);
    transition: color 120ms, background-color 120ms;
}
.nav-item:hover { background: rgb(0 0 0 / 4%); color: var(--ui-fg); }
.dark .nav-item:hover { background: rgb(255 255 255 / 5%); }
.nav-item.is-active { background: rgb(0 0 0 / 5%); color: var(--ui-fg); }  /* solid pill, no accent rail */
.dark .nav-item.is-active { background: rgb(255 255 255 / 6%); }
.nav-item svg { width: 18px; height: 18px; flex-shrink: 0; }  /* no tile around the icon */
```

- Use outline icons (1.5px stroke) at 16px. A brand item can use a one-color
  brand mark when it is clearer than an outline icon.
- Icon style is a user setting (Appearance > Icons): Outline (default) or
  Duotone. Duotone uses the web library's duotone glyphs (a 0.5 opacity layer
  under a solid layer, `currentColor`). Small marks (chevron, arrows, check,
  x, plus, minus, dots, grip, sort), icons at 14px and smaller, and names with
  no duotone glyph stay outline in both styles.
- Rows with a submenu end in a 12px chevron. In dark mode the chevron is
  hidden until the row is hovered, focused, or current.
- Group rows under section labels (11px in light mode; 10.5px uppercase muted
  gray in dark mode), and separate groups with a 1px divider.
- Do not use accent-tinted gradients or a glow on navigation rows.
- In the collapsed sidebar, Search is an icon like the other items: no row fill
  and no frame around it. Only the expanded sidebar shows Search as an input.
- A menu that replaces another menu in place starts with a back row: a
  centered label and a 12px left chevron (`‹ Dashboard`).
- On a resource page, the main menu starts with a row that opens the resource
  menu again. It points right and shows the name of the deepest menu (`adonisjs ›`,
  `Backup ›`). On
  other pages the main menu has no row above its items, and Dashboard is the
  first item, right under Search.

### Section island (every top-level section; a hairline below 1024px)

```css
.section {
    padding: 16px 24px 24px; border-radius: 12px;      /* the island radius */
    border: 0;                                         /* no border: the gap separates islands */
    background: var(--ui-island);                      /* #fff light, #141414 dark */
}
.section-header {
    margin: 0 -24px 16px; padding: 0 24px 12px;        /* divider runs edge to edge */
    border-bottom: 1px solid rgb(0 0 0 / 4%);          /* dark: rgb(255 255 255 / 4.5%) */
}
.section-title { font-size: 16px; font-weight: 600; line-height: 22px; letter-spacing: -0.01em; color: var(--ui-fg); }
.section-description { margin-top: 1px; font-size: 13px; line-height: 18px; color: var(--ui-fg-dim); }
.section-body { padding: 0; border: 0; background: none; }          /* no inner box */
.section-body.is-flush { margin: 0 -24px -24px; border-radius: 0 0 12px 12px; }  /* tables, lists */
```

- Stack section islands with the 8px island gap.
- Header actions sit on the right of the title row.

### Nested content (in an island or a dialog)

```css
.section .section { border: 0; padding: 0; background: none; }   /* flat: no second box */
.section .section-header { margin: 0 0 12px; padding: 0; border: 0; }
.section .section-title { font-size: 13px; line-height: 20px; }
.section .section + .section { border-top: 1px solid var(--ui-divider); padding-top: 20px; }
.frame {                                   /* empty state, drop zone, list: one frame at most */
    border: 1px solid var(--ui-frame-line); border-radius: 10px; background: none;
}
.frame[data-dashed] { border-style: dashed; }
```

- Section actions (buttons, badges, a filter) go in the title row on the right.
- Show the description as a line of text under the title. Do not hide it in a
  tooltip on the title.
- Keep one collection in one island: its toolbar at the top of a flush body,
  its table below, and its pagination in the same body.

### Inputs and select triggers

```css
.input {
    display: block; width: 100%; height: 30px; padding: 0 12px;
    border: 1px solid var(--ui-control-border); border-radius: 8px;
    background: var(--ui-control-bg); color: var(--ui-fg); font-size: 14px;
    transition: border-color 120ms var(--ui-ease-out), box-shadow 120ms var(--ui-ease-out);
}
.input::placeholder { color: var(--ui-fg-faint); }
.input:focus-visible { outline: none; border-color: var(--ui-accent); }
.label { display: block; margin-bottom: 6px; font-size: 13px; font-weight: 500; color: var(--ui-fg-dim); }
```

- Use a custom listbox, not the native `<select>`.
- Show a text input and a select trigger with the same height, fill, border,
  and radius. Focus changes only the border, to the accent.
- Read-only and disabled fields read as "set elsewhere": a see-through grey
  tint a little darker than the card (`rgb(0 0 0 / 3.5%)` light, `22%` dark),
  a dashed border (`rgb(0 0 0 / 13%)`, `rgb(255 255 255 / 10%)`), and readable
  text (`#525252`, `#a3a3a3`), not a flat grey block. Buttons inside the field
  (copy, reveal) keep working. Disabled buttons do not use this look.

### Buttons

Buttons follow Gitbay (web library `Button` and `dashboard.css`) exactly.
Source: `.button` and `.button-highlighted` in `resources/css/utilities.css`,
`.button-error`, the focus ring and the press in `resources/css/app.css`.

| | Light | Dark |
|---|---|---|
| Neutral fill / hover | `#f6f6f6` / `#f6f6f6` | white 6% / 10% |
| Neutral gradient (over the fill) | white 70% to black 4% | white 6% to black 10% |
| Neutral hover | + white 40% over the gradient | the fill + white 4% |
| Neutral edge (1px) | `#d9d9d9` | white 14% |
| Neutral text | `#171717` | `#d9d9d9` |
| Drop shadow | `0 1px 2px rgb(0 0 0 / 7%)` | none |
| Primary fill | gradient: accent + 12% white to accent + 12% black | same |
| Primary hover | both stops 8% lighter | same |
| Primary edge / text | accent + 28% black / `--color-accent-foreground` (white) | same |
| Danger fill | gradient: `#ef4444` + 8% white to `#ef4444` + 16% black (Gitbay `--color-error-hi` / `-lo`) | same |
| Danger hover | both stops 8% lighter | same |
| Danger edge / text | `#dc2626` / white | `#b91c1c` / white |
| Focus | ring 2px, accent at 60%, no offset (all variants) | same |
| Press | scale 0.96 (100ms in, 280ms back) | same |
| Disabled | the variant look at 50% opacity, `not-allowed` | same |
| Loading | spinner in the button text color, content hidden, width kept | same |

Size: 30px high (`--ui-h-md`, as Gitbay; `sm` 26px, `lg` 34px), 12px side
padding, 8px radius, 13px text, weight 500, 6px gap, 14px icons (square
buttons keep the icon size). Labels use `capitalize`.

- Use one primary button per area. Other actions are neutral buttons. Only
  the primary button uses the accent; a custom theme replaces the purple there.
- Destructive actions are the red danger button.
- Neutral, primary and danger buttons share one gradient structure: the top
  lighter, the bottom darker, a 1px edge, the whole gradient lighter on hover.
  Only primary uses the accent. Ghost buttons stay flat.
- All buttons, including split buttons, have an 8px radius. The split action
  halves (`.split-action-main` / `.split-action-caret`) are primary buttons.
- Buttons in the sidebar (the account button) are quieter in dark mode: a 4%
  white fill and an 8% white hairline (7% and 12% on hover).

### Menus, listboxes, and popovers

```css
.menu {
    min-width: max(100%, 13rem); max-height: 16rem; overflow-y: auto;
    display: flex; flex-direction: column; gap: 1px; padding: 4px;
    border: 1px solid var(--ui-menu-border); border-radius: 10px;
    background: var(--ui-menu-bg); box-shadow: var(--ui-menu-shadow);
}
.menu-option {
    display: flex; align-items: center; justify-content: space-between; gap: 8px;
    min-height: 32px; padding: 6px 8px; border-radius: 6px;
    font-size: 14px; color: var(--ui-fg); white-space: nowrap; cursor: pointer;
}
.menu-option:hover { background: var(--ui-hover); }
```

- Mark the selected option with a check mark at the right end, not with a fill. In a multi-select list, every
  option has a checkbox at the right end instead (`<x-ui.option-check />`).
- Keep trigger labels static (`Filter`, `Sort`); show the selection in the menu.
- Render menus above everything; never clip them at a card or modal edge.

### Tables

- One rounded frame (10px radius, a 1px line), no fill of its own: the table
  sits on its island. The line is very faint: `rgb(0 0 0 / 3.5%)` in light
  mode, `rgb(255 255 255 / 3.5%)` in dark mode (`--table-line`).
- Header row: 40px, 13px medium, `--ui-fg-faint`, a band of
  `rgb(0 0 0 / 2%)` / `rgb(255 255 255 / 2%)` (`--table-band`), and the same
  line below it.
- Data rows: about 48px, 10px 16px padding, the same line between rows, and
  the header band as the hover fill. Put the row action at the far right.
- Toolbar on top (search left; filter, sort, and add right), pagination in the
  footer. Hide the footer when there is only one page.
- Use a table, not cards, for a collection that can grow.
- Columns resize: a 1px line on the column edge shows on hover (accent on
  focus and drag). Widths and sort are kept per table in the browser.
- A sortable header is the whole label with an arrow after it (up: ascending).
  Text starts A to Z, numbers and dates high to low; a table is never unsorted.
  Tables whose rows are all on the page sort in the browser, instantly.
- A wide table lets the user hide columns: a "Columns" button in the toolbar
  (a columns icon; "N hidden" after the label when some are hidden) opens a
  menu with a checkbox per column, in header order. The first column (the
  row's name) and the Actions column always show (checked, disabled); one other
  column always stays. A hidden column leaves no gap, and the table needs less
  width before it scrolls sideways. Kept per table in the browser, with the
  widths and the sort. All columns show by default.
- Grid view tiles of a collection are flat cards: a 10px frame in a faint
  line (`rgb(0 0 0 / 4.5%)`, dark `rgb(255 255 255 / 4.5%)`) and a barely
  visible fill (`0.8%` / `1.2%`). No shadow and no lift: hover only makes the
  line (`10%`) and the fill (`1.5%` / `2.5%`) a little stronger.
- A table with many numeric columns (the server tables) has column lines: a
  1px `--table-line` between the columns over the full row height, the cells
  padded 10px 16px. Numbers are right-aligned in tabular figures.
- A server table row is compact like Gitbay: 52px with two text lines (cells
  padded 8px 12px; 12px sides so that eight columns fit). It shows the server (32px icon, 14px name with a status
  badge after it: green "Online", red "Unreachable", red "Disabled", grey
  "Unknown" / "Transferred", amber "Issue" (never "Online"; a short word, so the name keeps its room) when the proxy
  or Sentinel needs work; under it a 12px dim line with the badge note first, in the badge
  tone ("Coolify does not connect: unreachable 7+ days" for a
  disabled server, "Proxy not running", "Proxy update available" or
  "Sentinel out of sync" for Issue), then the description, else "Debian GNU/Linux 12
  (bookworm) · aarch64"; a line with a note wraps to two lines, so the cause is
  readable without hover, and that row is taller). When the name line is too narrow for the name and the full badge, the
  badge shows only its dot (a 22px pill in the same tone; screen readers still
  read the label), and the line under the name starts with the state word in
  the badge tone ("Unreachable · Debian …", "Issue · Proxy not running"), so
  the name keeps its distinguishing part ("UX srv-27 …") and the state is
  always visible text, never color only. The name box (`.server-name-box`,
  cards `.server-card-head`) is a container and each label has its own width
  (Unreachable first, Online last). The badge has no tooltip and a click on it
  opens the server, like the rest of the row.
  A cut name has its full text as the row link title (hover) and wraps to show
  in full while the row link has keyboard focus. Then CPU, memory and disk as thin bars
  (48 × 4px, rounded, green, amber from 70 %, red from 90 %, on a 10 % track)
  with "21.5 %" after each, Inbound ("↓ 7.1 KB/s") and Outbound ("↑ 9.9 KB/s"),
  updates ("2", under it "1 security" in the warning color) and a narrow
  Actions column (labelled) with the star and a settings button (opens the server page, like the row). No data: "—". The table fits a 1280px window
  (932px before it scrolls sideways); the Server column takes the free width.
- A server shows its icon (uploaded on the General page) on a square tile,
  32px in tables and on cards (radius 8px), 64px on the General page; without
  one, the servers glyph on the same tile (`x-server-icon`).
- A server card shows CPU, memory, and disk as small rings (28px, a 4px
  stroke, green, amber from 70 %, red from 90 %) with the percent and a label
  beside each. While the values load they are faint pulsing bars. When no value
  can come, one short note replaces the rings and says why ("Metrics off", "No
  data yet", "No usage: server unreachable", "No usage: Coolify does not
  connect"); a server table row says it in one cell over the usage columns.
  "—" is only for one missing value.
- A star toggle (favorite) sits with the row or card actions: a 28px icon
  button, the outline star in the subtle text color, filled amber
  (`#f5a524`, `#e29112` on hover) when on. On a grid card it appears on hover
  or focus; a starred card always shows it.
- An activity feed (dashboard Recent activity) is a list of simple rows, not a
  table: a 36px round avatar with initials (brand tint), then "**Name** what
  happened" in 13px, and under it a 7px status dot (green, amber, red, or
  neutral) and a short time ("5m ago"). The whole row is the link; hover is a
  faint fill.
- Live usage of one server (server page) is a row of arc gauges: a 270° arc
  (10px stroke, rounded ends) in the brand color, amber from 70 %, red from
  90 % of full scale, a white knob at the value, a small spaced uppercase
  label above, the readout (34px, tabular) with its unit in the middle, a
  caption ("2 cores", "1.7 GB of 3.8 GB", "1 Gbit/s link") and the 0 / max
  ends below. Without data the arc is empty with "—" and the row is faded.
- Facts about a machine (operating system, versions, memory) are tiles: a
  10px tile on a faint fill (`3%` black, `4.5%` white in dark) with an 18px
  grey stroke icon, a 12.5px muted label, and the value in 15px semibold,
  truncated on one line.
- A favorites island with nothing starred shows an empty state with a star
  icon, a one-line hint ("Star a project on the Projects page to pin it
  here.") and a button to the full list.
- Show a short state in a cell as a chip: a 22px pill, 11.5px medium text, a
  faint border. Muted for "None" or a default, warning for a state that needs
  attention, error for a missing value.

### View switcher

- A segmented control (`.view-toggle`) on the right of a collection toolbar.
- Table and grid buttons are icon-only (30px square, 14px icon). The name is in
  `title` and `aria-label`.
- Show only the view that is not current. In table view the control shows the
  grid icon; in grid view, the list icon. Do not show a selected pill for the
  current view.
- Text links stay labelled: the `Canvas` link with its "Try it" badge, and the
  `List view` link that is the only way back from a canvas.

### Status badge

```css
.badge {
    display: inline-flex; align-items: center; gap: 6px; height: 24px;
    font-size: 13px; line-height: 1; color: var(--ui-fg-dim);
}
.dark .badge { color: var(--ui-fg); }
.badge-dot { width: 6px; height: 6px; border-radius: 999px; background: currentColor; }
```

- The badge is bare: a 6px colored dot and plain text, with no border, fill,
  or padding. Only the dot has the status color (success, warning, error,
  neutral). Use a pulsing dot for a state in progress.
- Use the bare form everywhere: table rows, cards, headers, and the top bar.
  Do not wrap a status in a pill.
- A clickable badge (a status menu or a link) gets a ghost hover: a subtle
  rounded background drawn 6px outside the badge, so the dot stays aligned
  with the text around it.

### Empty state

- One surface only. On its own: an island with centered text, at least 160px
  high (128px small, 384px large).
- Inside a section or a dialog: one faint frame (dashed for a drop target).
- Optional 44px icon tile, a 14px medium title (`--ui-fg`), a 13px faint
  description (max width 28rem), and an optional action.

### Modals and toasts

- Modals are one panel (the island look): a title row with a faint divider,
  a plain body (no inset box), and the actions on the right below a faint
  divider. They size to their content on desktop. Use `--ui-modal-shadow`. In
  dark mode the edge is only the shadow, with no hairline ring.
- Toasts are compact cards (max width 26rem) with a status icon tile, a title,
  an optional description, and a dismiss button. They close after 4 seconds
  and pause on hover.
- The toast edge blends into the toast background. In dark mode it is
  `rgb(255 255 255 / 0.05)`, not the control border.
- The status icon tile is flat: a 1px border in the
  status color (`currentColor` at 22%).

### Command palette

Component: `x-ui.command` (look only; the global search keeps its logic).

- In dark mode the palette has a light brand tint: the shell is
  `color-mix(in oklab, #6b16ed 10%, <elevated>)` with a
  `rgb(163 145 255 / 0.22)` ring, and the results body is 6% purple with a
  `rgb(163 145 255 / 0.12)` ring. The search icon is `#a391ff`. The
  placeholder is muted lavender.
- On the selected (focused) row in dark mode, the parts on a purple fill are
  white: the quick-command and type badges, the icon tile glyph (for example
  the plus of a create row), and the chevron. Purple text on a purple fill is
  not readable.

### Logs and code

- A monospace viewport on an opaque surface a little darker than the card
  (dark: `oklch(15.91% 0 0)`), with one compact toolbar on top.
- Code snippets: 12px mono, 8px radius, 1px border, the control fill.

## P5. Traps

- **Translucent fills stack.** A control fill of `rgb(255 255 255 / 3%)` looks
  right on an island but is invisible on a menu. If you change a control token
  for one area, set the opaque value again on the floating panels in it.
- **Global overrides of utility classes.** If the app has a global rule that
  replaces a border or fill utility (for example, to make borders crisper),
  that rule also hits new elements. Check the computed value, not the class.
- **Dark default tokens.** Define every text token for both themes. A token
  that has only a dark value makes light-mode text too pale.
- **`overflow: hidden` on a card** clips menus and tooltips. Keep cards
  visible; clip only an inner scroll area.
- **Near-black hues.** oklch lightness below about 15% compresses toward black,
  and a hue can render bluer than expected. Check the rendered sRGB value.

## P6. Adopting the language in another app

1. Copy the P2 token sheet and load the fonts (Geist Sans, Geist Mono).
2. Set the canvas on the page and the sidebar, and the panel on the header bar.
3. Build the island, input, button, menu, badge, and empty-state components
   from P4 before the pages. Use only the tokens in them.
4. Put every page section in an island. Stack islands with the 8px gap.
5. Use a table for collections, and the status badge for states.
6. Check in light and dark mode, with the sidebar expanded and collapsed, and
   with a menu open inside an island. Measure the computed colors of the
   backdrop, island, input, and menu; they must match the token sheet.

---

# Part 2. Coolify implementation

This part defines how Coolify applies the design language with its Livewire +
Blade + Alpine + Tailwind v4 frontend. It covers the global shell, project and
environment pages, application navigation, settings surfaces, tables, modals,
toasts, terminals, and metrics. In Coolify, the tokens of Part 1 map to the
`--coollabs-*`, `--color-*`, `--island-*`, `--tile-*`, and `--card-fg*` variables in
`resources/css/app.css`.

Use this file as the source of truth for frontend design work. Update it in the
same change whenever a new shared visual pattern or component is introduced.

Onboarding validation and live server validation checkpoints share
`<x-checkpoint-item>` (idle / pending / running / success / error) inside a
compact divided list, not legacy green check SVGs or fixed-width status rows.

> **Maintainer rules**
>
> - Keep the work frontend-focused unless existing data must be exposed to the
>   view.
> - Preserve routes, Livewire bindings, permissions, confirmations, and working
>   interactions while changing layout and presentation.
> - Add or update tests when a UI change affects behavior. Follow the testing
>   requirements in `AGENTS.md`.
> - Validate Blade with `./scripts/dev exec php artisan view:cache`, then clear
>   it with `./scripts/dev exec php artisan view:clear`.
> - Build frontend assets with `npm run build`.
> - Use existing components before adding another styling abstraction.

---

## 1. Visual direction

The interface is compact and product-focused:

- near-neutral layered surfaces instead of large bordered boxes;
- 13–14px UI typography and 30px controls;
- sections are islands with no box inside them (see section 5); nested
  content is flat or in one faint frame; never heavy borders or a strong
  floating shadow;
- full-width data tables for dense collections;
- Reicon glyphs through `<x-reicon>`: outline, or duotone when the user picks
  that icon style;
- the Coolify purple brand accent in both themes (`#6b16ed`); yellow only for
  real warnings, such as "Update available";
- the active sidebar item is a plain row with a solid neutral selected pill
  (no icon tile, no accent rail);
- sentence-case labels and headings;
- never use the em dash (`—`) in UI copy. Prefer a period, colon, comma, or
  ASCII hyphen (`-`) for empty cells and separators.

Avoid oversized titles, generic dashboard cards, strong shadows, thick
dividers, native browser selects, and isolated colored buttons that do not
match the current action styles.

Standard `.button` controls (`rounded-lg`, 8px; the split action halves
`.split-action-main` / `.split-action-caret` too) are flat: a 1px edge all round, no bottom edge.
Hover changes only the fill (150ms); a press scales to 0.96. Focus-visible
buttons show one ring for every variant: 2px of the accent at 60%. See Buttons.
Standard button labels use `capitalize`, giving each word an initial capital.

---

## 2. Development and cascade notes

PHP runs in this branch's Coolify container (`./scripts/dev exec …`). The main
checkout serves the app at `http://localhost:8000` with Vite on `5173`;
worktrees use the port block printed by `./scripts/dev urls`.

`resources/css/app.css` still contains unlayered global element rules for
headings, labels, and tables. Tailwind utilities are layered, so the
unlayered rules can win unexpectedly.

The settings and dense-surface CSS therefore lives as plain unlayered CSS near
the end of `resources/css/app.css`, beginning at:

```css
/* Coollabs layer-card settings surfaces */
```

Important consequences:

- scope settings forms with `.application-settings-form` or
  `.application-settings-workspace`;
- add shared surface overrides to the unlayered block instead of stacking
  `!important` utilities;
- listbox panels require ancestors with `overflow: visible`;
- anchored cards use `scroll-margin-top: 7rem` to clear the fixed topbar and
  the page's top padding;
- modal shells reuse the layer-card classes but keep content-width sizing on
  desktop;
- Alpine code inside quoted Blade attributes must not introduce conflicting
  quote characters.

---

## 3. Tokens and color behavior

The surface ladder is defined in `resources/css/app.css`.

| Token | Light | Dark | Use |
|---|---|---|---|
| `--coollabs-canvas` | 97% off-white | `#141414` (= `--color-app`) | page canvas |
| `--color-panel` | white | `#141414` | topbar, table header row |
| `--coollabs-elevated` | 98% neutral | `#181818` | shells and modal headers |
| `--coollabs-base` | white | `#1a1a1a` | nested modal bodies and legacy panels |
| `--coollabs-recessed` | 96% neutral | `#1d1d1d` | recessed surfaces |
| `--input-bg` | `#f8f8f8` | `#191919` | input fields, select and listbox triggers, chip inputs |
| `--input-line` | `rgb(0 0 0 / 0.07)` | `rgb(255 255 255 / 0.055)` | field borders |
| `--coollabs-fill` | 92.2% neutral | `#262626` | dividers, passive fills, menu hover |
| `--coollabs-line` | translucent dark | `#1f1f1f` | control borders |
| `--coollabs-hairline` | 85.5% neutral | `#1f1f1f` | card and table edges and dividers |

The dark level is fixed: canvas and panel `#141414`. Also `--color-surface`
`#181818`, `--color-raised` `#1a1a1a`, `--color-selected` `#242424`,
`--color-log` `#0e0e0e`, and the legacy `--color-coolgray-100…500`
`#181818`, `#1a1a1a`, `#1d1d1d`, `#212121`, `#2a2a2a`. Dark text: `--color-fg`,
`--color-white` (read by `text-white` titles), and `--color-nav-active` are a
soft white `#d9d9d9`; `--color-fg-dim` stays as is. All dark surfaces are pure neutral (chroma 0). To change the level, move the full ladder
by the same amount.
| `--coollabs-subtle` | 50% neutral | 70.8% neutral | labels and muted titles (light darkened for WCAG AA 4.5:1) |

Accent behavior uses Coolify purple in both themes. Brand tokens live in
`@theme` as `--color-brand` (`#6b16ed`), `--color-brand-hover` (`#7317ff`),
`--color-brand-press` (`#5a12c7`), and
`--color-brand-light` (`#a391ff`). Dark mode sets `--color-accent` to
`--color-brand`. `--color-warning` stays yellow and is only for real warnings.

Do not hard-code blue focus rings, and do not use `dark:text-warning` as a
stand-in for the accent. Selected chips follow:

```html
bg-coollabs/10 text-coollabs ring-coollabs/25
dark:bg-brand/15 dark:text-brand-light dark:ring-brand-light/25
```

The filled top-level action/tab treatment uses the same palette at a restrained
opacity rather than a fully saturated fill.

### Shell layering

The app shell is three distinct surface layers, not one flat color. The
content canvas is the base, the topbar breadcrumb bar lifts off it, and cards
lift off the content:

- **Islands (lg+).** `layouts/app.blade.php` and `components/navbar.blade.php`
  place and round the islands with the tokens `--island-gap` (0.5rem),
  `--island-radius` (0.75rem), `--island-bg` (light `#ffffff`, dark
  `--color-app`, custom `--color-app`), and `--island-backdrop` (light
  `#fafafa`, dark `#0c0c0c`, custom `--color-app` mixed with black: 2% light,
  40% dark). The header is transparent; the logo cell and the breadcrumb bar
  are its islands. The window scrolls the content, so a fixed frame
  (`.app-main::before`, z-30) paints the backdrop around the content island
  with a `0 0 0 100vmax` shadow; the settings rail (z-35), the sidebar (z-40)
  and the top bar (z-50) sit above it. With a settings rail
  (`.app-main:has(...)`, scoped to `<main>`), the content island starts one gap
  after the rail. The islands are the same in every theme. The mobile layout
  has none.
- **Content canvas** is the content island: `--island-bg` on lg+ (`bg-app`
  `#141414` in dark), `bg-neutral-50` below lg.
- **Topbar chrome**: the breadcrumb bar island is `--island-bg`. In dark
  mode, tiles and table rows use `--color-card` (`#121212`), not the top
  bar.
- **Desktop sidebar and the topbar brand block** (Coolify name and version)
  use the canvas color in light mode. In the default dark theme they use
  `--color-sidebar` (`#141414`, the canvas color), neutral like the rest of the
  shell: Search, the account button (`rgb(255 255 255 / 0.04)` fill and
  `0.08` border in every dark theme; a custom theme mixes them from its sidebar
  text), and section labels (10.5px uppercase mono) use the neutral nav text
  colors. A custom theme shows the current page
  in its Selected color. Chevrons are hidden until the row is hovered,
  focused, or current. Do not use `dark:border-white/[0.06]` on these chrome
  edges; a global rule forces that utility to the solid hairline grey.

Dark surface tokens are sRGB hex values (r=g=b). oklch lightness compresses
toward pure black below ~15%, so do not write them as oklch. The dark ladder is
`--color-app` and `--color-panel` 20, `--coollabs-elevated` 24,
`--coollabs-base` 26, `--coollabs-recessed` 29, `--color-selected` 36, and
`--coollabs-fill` 38: small steps on a darker theme.

Temperature: the page canvas, cards, menus, listboxes, modals, and logs stay
**pure neutral gray** (r=g=b). Do not tint those. The exception is the
dark command palette (a faint brand-purple wash). The default dark sidebar is
neutral (`--color-sidebar`, `#141414`). A custom theme derives all
of these surfaces from its background and sidebar colors (see the token rules in P2). The light page canvas uses `bg-neutral-50` (not
`bg-gray-50`, which is faintly cool) so it matches the neutral cards and chrome.
The only intentional color is the purple brand accent. Yellow is for warnings.
- **Sections** are islands from section 5. There is no card-and-well.
- **Top-level pages** (Projects, Servers, and the other section roots) do not
  repeat the page title in the breadcrumb when that title is the visible `h1`.
  Nested pages keep the full trail (project, environment, resource).
- **Pagination** is hidden when there is only one page (both arrows disabled).
- **Project cards** spell out their counts: "1 environment · 35 resources".
- **The view switcher** (`x-canvas-view-toggle`,
  `x-shared-variables.view-controls`) shows only the other view, as an icon
  button: the grid icon in table view, the list icon in grid view. The labelled
  `Canvas` link and the `List view` link on canvas pages keep their text.
- **List tables** (dashboard projects, servers and deployments, the
  environment resource list, projects, servers, destinations, storages,
  sources, tags, shared variables, registries, …) use the `table-shell` class
  on their frame: a `--table-line` border, 10px radius, no fill, the first
  `border-b` child as the header band (`--table-band`, 13px subtle text), and
  `--table-line` row lines. The shared grid tables (`.data-table`,
  `.data-table-header`, `.data-table-row`) use the same tokens. `table-shell`
  is excluded from the dark opaque-mix block, so its rows keep the band.
- **Collection cards** (dashboard project and server tiles, starred
  resources, the project, environment resource, server, destination, storage,
  source, shared-variable, and tag grids, the server creation and onboarding
  choices) use the `card-tile` class (rendered by `<x-ui.card>`): `--tile-line` border, 10px radius,
  `--tile-fill`, and `--tile-line-hover` / `--tile-fill-hover` on hover and
  focus. They have no shadow and do not move (`hover:-translate-y-px` is
  gone). `card-tile` is excluded from the dark opaque-mix block, so icon
  tints inside a card stay translucent. Other boxes that still use the
  `rounded-xl border … dark:bg-white/[0.025]` classes (empty states, pickers)
  are `--color-card` in dark mode.

Do not paint the content area with the same `bg-panel` as the topbar, and do
not drop card fills below `dark:bg-white/[0.025]`; both make surfaces read as one
color. Row-hover states keep the lighter `dark:hover:bg-white/[0.0125]`.

Dark `dark:bg-white/[x]` fills (and their `hover:`, `!` and other state
variants) in the views use half the alpha of the old scale: `[0.05]` →
`[0.025]`, `[0.06]` → `[0.03]`, `/10` → `[0.05]`, and so on. Write new ones the
same way, as arbitrary values. The exceptions above (selection indicators,
`h-px`/`w-px` separators, `x-ui.skeleton`, `dark:bg-white/30` data colors) keep
their values. The rules in `app.css` that match these classes by name (the
dark opaque-mix block, the collection shell rule, the custom-theme surface
rule) use the halved class names and mix percentages; update them when you add
a new fill value. The component utilities in `utilities.css` (`.button`,
`.menu-item`, …) are not scaled.

---

## 4. Page shells and navigation

### Global shell

- Main sidebar groups are compact and use outline Reicons. Rows are plain
  32px rows with no icon tiles. In the collapsed desktop sidebar each row is a
  2rem square with the icon centered.
- In the collapsed desktop sidebar, Search is an icon like the other items. The
  row fill is removed in `@layer utilities` (the button has a layered
  `!important` fill utility that an unlayered rule cannot beat).
- Active rows are rounded pills (`rounded-md`) with a solid
  neutral selected fill (`bg-black/5` light, `bg-white/6` dark) and no accent
  rail. Hover rows use the same radius. Do not use accent-tinted gradients on nav
  rows; yellow washes look muddy on dark UI.
- Nested items sit behind a thin 1px guide line (`.nav-children`) and use the
  same selected pill, not a thick box border.
- The logo cell (`.app-topbar-brand` in `layouts/app.blade.php`) is
  `calc(var(--sidebar-w) - var(--island-gap))` wide, with `pl-[1.375rem]`
  expanded. Expanded, it shows the `Coolify` wordmark
  (`text-[15px] font-semibold tracking-tight`), `<x-version>`
  (`text-[10.5px]`, `text-fg-faint` in dark), and the update badge
  (`livewire:upgrade`, instance admins on self-hosted only) at `ml-auto`.
  Collapsed, it shows only `/coolify-logo.svg` at `size-5`.
- The update badge sits on the version row: an 18px fully rounded pill with
  9.5px semibold text. It is `bg-coollabs/10 text-coollabs ring-coollabs/25` in
  light mode and the warning pill (`dark:bg-warning/15 dark:text-warning
  dark:ring-warning/25`) in dark mode, because an update is a real warning.
  While an upgrade runs it says "Updating". Both open the upgrade modal.
- The mobile drawer header (`data-mobile-sidebar-brand`) repeats the wordmark
  and version in an `h-12` row with a bottom border and a close button. It
  does not show the update badge.
- The mobile top bar (`MOBILE TOP BAR` in `layouts/app.blade.php`, `lg:hidden`)
  is `sticky top-0 z-40`, `px-4 py-3 sm:px-6`, `bg-white/95 dark:bg-panel/95
  backdrop-blur-sm` with `border-neutral-200/60 dark:border-white/[0.06]`.
  Left: `/coolify-logo.svg` (18px) in a `size-8 rounded-lg bg-neutral-100
  dark:bg-white/[0.03]` tile, then `livewire:switch-team`. Right (`gap-1`):
  `#configuration-warning-hud-slot-mobile`, `deployments-indicator
  variant="mobile"`, the update badge (`livewire:upgrade key="mobile-upgrade"`,
  instance admins on self-hosted only), `x-top-user-menu`, and a `size-9`
  button that toggles the drawer. Keep these in the same order as the desktop
  top bar.
- Submenu chevrons (the right chevron on rows that open a submenu and the back
  chevron) are `text-coollabs` in light mode and grey in dark mode
  (`dark:text-fg-faint` right, `dark:text-fg-dim` back).
- Brand items use a one-color brand glyph in `<x-reicon>` instead of an outline
  icon when the brand mark is clearer (for example `cloudflare` for Cloudflare
  Tunnel, drawn from `public/svgs/cloudflared.svg`).

### Resource navigation

Application, service, database, and server pages have no second navigation
bar; content starts directly below the 48px global topbar. Every route in a
resource family (settings pages, backups, logs, terminal, metrics, danger zone)
is an entry in its grouped settings sidebar. Do not add a tab row, a large
in-flow resource heading, or legacy `.navbar-main` tabs to one resource type.

Keep route-derived active state in Blade/Livewire. Do not rely only on Alpine
state because it can disappear after polling or a Livewire morph.

From `xl`, the resource menu replaces the main menu in the main sidebar
(`x-main-nav-menu`, `registerMainNavContext()`, `components/navbar.blade.php`).
Its back row (`‹ Dashboard`, `‹ Servers`, `‹ Service`) shows the menu one depth
lower, without a page load. On a resource page the main menu starts with a row
(`adonisjs ›`) that opens the deepest resource menu again, also without a page
load.

The global topbar owns the current resource identity, its compact status
badges, configuration warnings (`#configuration-warning-hud-slot`), and the
resource actions (`#resource-action-hud-slot`). If a resource is missing from
`x-top-breadcrumb`, extend the global topbar instead of repeating its name or
status summary in the page. Below `xl` the resource heading repeats the name,
status, and links in-flow because the desktop HUD is hidden there.

Desktop resource actions dock in `#resource-action-hud-slot` (visible from
`xl`) as one `<x-split-action>`. The main button is the primary action for the
current state (Deploy, Restart, Start, Restart Proxy); the caret opens a menu
with the secondary actions: Deploy (without cache) and Restart on applications,
Pull latest and restart / Force Restart / Force Deploy / Force Cleanup
Containers on services, Refresh Proxy Status on servers. Stop is the last menu
item in the error color. Stop, restart, and removal items open the existing
confirmation modals. Do not add a separate Advanced dropdown or collapse actions
into an overflow menu. Place Links (`x-applications.links`, `x-services.links`)
or the server Traefik Dashboard link immediately before the split action; Links
stay a separate dropdown because the URL list is unbounded. Below `xl` the same
split action renders full width under the in-flow resource name. A resource
that cannot deploy yet shows a single Actions dropdown that explains why.

The only fixed tab strip left is `x-dashboard.navbar`, and it renders only when
a page has at least two real sibling routes or header actions. Never repeat
main-sidebar destinations such as Dashboard, Projects, Terminal, Servers,
Sources, Destinations, or Storage as a tab row. A single collection page does
not need a tab just to fill the bar; keep its primary action in the page header.

A tab must be active on the page that renders it. A bar whose only tab
points at a different route reads as broken navigation, so project and
environment pages (`project.show`, `project.edit`, `project.environment.edit`,
`project.clone-me`) carry a plain page header with a 24px title and a 13px
muted summary instead of a bar. The environment identity and the way back to
its resources already live in `x-top-breadcrumb`; do not restate them in a
sub-header.

The dashboard is a compact overview, not a metrics wall. It has no page header.
Coolify's notices (pending invitations, the security update callout) come
first, then **Starred resources** (starred applications, services, and
databases, drag to reorder). Wide screens then have two columns: the islands
on the left and **Recent activity** (22rem / 26rem) on the right (hidden on
the home page for now; only Traffic analytics fills that column); one column
below xl. The left column has **Favorites** (the starred projects: "Your
pinned projects, always one click away.") and **Servers** (the starred
servers with usage rings: "Your pinned servers, all ready." or "…: 1
unreachable, 2 with issues.", a count per problem badge, from
`ReadsServerUsage::serverStatusSummary()`). Each uses `x-ui.section.heading` (old `x-section-heading`) with an "All projects" / "All
servers" link and a table / grid `x-canvas-view-toggle`; the Favorites heading
also holds the Canvas link. A card's star unstars it at once
(`Dashboard::toggleStar`). With nothing starred the island shows "No
favorites yet" / "No favorite servers yet" with a hint and a button to the
list; with no projects or servers at all, the old empty states (create a
project, add a private key, new server) stay. Recent activity
(`Dashboard\ActiveDeployments`, polled every 3 seconds) merges the team's
active and recent deployments with, for team admins with team-wide access, the
newest audit events (read at most once a minute), newest first, 8 rows. A
deployment row reads "**App** deployed / is deploying / is queued to deploy /
failed to deploy / was blocked by the image scan" and opens the deployment; an
audit row reads "**Actor** updated Resource" and opens the audit log. Table is
the default; each section remembers its own choice. A page-level
List / Canvas switch at the top opens `/dashboard/canvas`: the servers canvas
with a "Deploying" / "Queued" pill on each application card that has an active
deployment, and a foldable Recent deployments panel at the bottom left (active, then
recent; a row shows its card, the status opens the deployment). Communicate server health with
the shared status badge.

### Top-level dashboard destinations

Every page opened directly from the main sidebar uses the same compact content
shell:

- 24px page title and a 13px muted summary;
- the primary action at the top right using the restrained brand fill;
- no legacy `coolbox`, `.navbar-main`, or oversized subtitle block;
- four-column compact cards for small browsable collections;
- a dense table instead of cards when the collection is expected to grow;
- `x-ui.empty` anatomy for empty states;
- `x-status-badge` for state, `x-ui.badge` for labels, and `x-reicon`
  (`x-ui.icon`) for all interface icons.

Collection cards are `min-h-28` or `min-h-32`, use a 32px icon tile, and keep
secondary metadata at 11px. They must not grow into dashboard-sized summary
cards. Sources, destinations, S3 storage, private keys, and shared-variable
scopes use this pattern.

Top-level settings families such as Team, Notifications, Keys & Tokens, and
instance Settings use their `*settings-layout` component: the same grouped,
icon-led settings sidebar as resources, plus a `settings-mobile-header` title
below `xl`. Do not nest `<button>` elements inside sidebar links.

### Route-family consistency

Treat every route family as one cohesive experience rather than styling only
its index or most visible route:

- index, create, detail, settings, logs, metrics, backup, execution, and danger
  routes must share the same navigation hierarchy and surface language;
- main-sidebar collection routes use the global shell without duplicating those
  destinations in a tab row;
- resource detail families use resource identity, status, and actions in the
  global topbar, and put every sibling route in the grouped settings sidebar;
- create and edit routes stay inside the same sidebar family instead of
  falling back to an isolated legacy page;
- reusable partials, empty states, confirmation flows, and row editors must be
  updated with the page that exposes them;
- audit the whole family for native selects, legacy heading blocks, old Save
  buttons, old status chips, and `coolbox`/`navbar-main`/`sub-menu-wrapper`
  to keep the family consistent.

Do not leave a sibling route using old tabs, a large in-flow title, a browser
select, or a different modal anatomy.

The New Resource page keeps its filter controls in the top section island, then
renders Applications, Databases, and Services as separate layer-card sections.
Do not leave category headings and resource grids floating as uncontained
content below the filter card.

### Settings workspace

Application, service, database, server, and top-level settings pages use the
same 210px grouped, icon-led sidebar and a full-width content column. From `xl`
the sidebar is a fixed rail island (one gap below the top bar and above the
bottom edge) that tracks the main sidebar width, with the island fill, a filter
input, and its own scroll. Below
`xl` it becomes a wrapped grid of links above the content. Do not use the legacy
`sub-menu-wrapper`, native mobile page selects, or a row of top-level tabs. Only
show nested section anchors when a page has at least four useful sections.

The shared workspace grid is:

```blade
<section class="application-settings-workspace w-full max-w-none">
    <div class="grid min-w-0 gap-8 xl:grid-cols-[210px_minmax(0,1fr)] xl:gap-8">
        <x-application.configuration-sidebar :application="$application" :current-route="$currentRoute" />
        <div class="min-w-0">
            ...
        </div>
    </div>
</section>
```

Instance Settings uses `x-settings.layout` with the same full-width workspace.

The Security item of the resource sidebars shows a status dot at its end
(`<x-image-scan.security-dot :status="..." />`, set `'security'` on the item to
the stored status): a red `bg-error` dot for update_now and a yellow
`bg-warning` dot for update_available, each with an `aria-label`
("Security: update now", "Security: security update") that is also the tooltip.
Other statuses show nothing, and the item never shows a count. Status that needs
live updates keeps its own component (the application Servers item uses the
`badge` server status badge).

**Page titles (global):** `x-dashboard.navbar` H1s (`titleOnDesktop="false"`,
the default) hide at **lg+** only when the page renders a fixed tab strip or
actions; otherwise they stay visible. Collection indexes (Servers, Projects, …)
always keep their H1; stack title above actions on narrow widths so they never
overlap. Application, service, and database names render in-flow below `xl`
(the desktop action HUD breakpoint), server names below `lg`, and settings
families use `settings-mobile-header` below `xl`. Fixed tab-strip spacers must
be `lg:h-12` to match the bar height. Do not put the H1 beside the settings sidebar.

Standard content stack:

```blade
<div class="application-settings-workspace flex flex-col gap-6">
    <x-application.settings-section ... />
    <x-application.settings-section ... />
</div>
```

The current cross-page section gap is `gap-6`. Do not introduce extra top
padding on an individual page unless its toolbar is intentionally separated
from the first card.

Use a flex or grid stack with `gap-6`; do not use `space-y-*` between layer
cards. The layer-card root intentionally resets its own margin, so margin-based
spacing utilities can silently collapse.

---

## 5. Surfaces: islands and single frames

Use `<x-ui.section>` (`x-application.settings-section` renders it with the
same props). There is no card-and-well anywhere: no view shows a box inside a
box. One rule set in `app.css` ("Surfaces: islands and single frames"):

- **Top-level surface** (`.application-settings-section`, `.empty-state`,
  `.section-island`, or a `.application-settings-section-body` that is not
  inside one of them): an island. `--island-bg`, `--island-radius`, no
  shadow, `1rem 1.25rem 1.25rem` padding (`1rem 1.5rem 1.5rem` on lg+, set
  through `--surface-pad-x` / `--surface-pad-y`; a standalone body has `1rem`).
  It has a faint `--tile-line` hairline, because below lg and on canvas pages
  the page has the island color. On lg+ in a `<main>` that shows the backdrop
  the hairline is removed: the gap separates the islands.
- **Header** (`header`, `.application-settings-section-header`, or the
  `.section-heading` of a `.section-island`): a `--coollabs-divider` bottom
  border pulled to the island edges, a 16px/600 title (`--card-fg`), and a
  13px description (`--card-fg-dim`). The description is always visible text
  under the title (`<p class="settings-section-description">`, from the
  `description` or the older `helper` prop; both accept HTML), never a tooltip.
  Header actions sit on the right of the title row.
- **Body**: no padding, border, or fill. A `flush` body (tables, lists) runs to
  the island sides and, as the last child, the bottom, with rounded bottom
  corners. A standalone flush body gives its first row the inner top radius.
- **Nested surface** (inside a section, a body, an empty state, a
  `.section-island`, or a dialog): no second box. A nested section is flat: a
  13px title row with no divider, its body as plain content, and a faint
  divider between sibling sections. A nested empty state is one faint frame
  (1px `--tile-line`, `--ui-radius-card`, no fill). In a standalone body (the
  body is the frame), the empty state has no frame.
- **Dialogs** (`x-ui.dialog.panel`, old modal shells with
  `.application-settings-form`): one opaque panel with the island padding and
  radius, a header with a divider, a plain body that scrolls (the scroll area
  spans the panel so focus rings are not clipped), and a footer under a faint
  divider. Also when the modal markup sits inside a section in the DOM.

The backdrop switch (lg+): `.app-main:not(.app-main-full):has(.application-settings-section:not(.application-settings-form), .application-settings-section-body:not(.application-settings-form *), .empty-state:not(.application-settings-form *), .section-island)`.
There is no server-side signal (sections come from Livewire components in the
page), and the `:has()` is scoped to `<main>`. On such a page `<main>` pads to
the island frame (`3rem + --island-gap` top, `--island-gap` sides) and shows
`--island-backdrop`; the frame (`.app-main::before`) still clips scrolled
content. Stacks of sections (also through `display: contents` wrappers) use
`--island-gap`. The switch only decides the backdrop; the island look does not
depend on it.

Dashboard sections (Starred resources, Recent activity, Traffic analytics,
Favorites, Servers) carry `.section-island`; their `<x-section-heading>`
(`.section-heading`, renders `x-ui.section.heading`) is the island header, and
the title grows from 14px to 16px through `--section-heading-size` /
`--section-heading-leading` (its `!` size utilities cannot be overridden from
unlayered CSS). The dashboard stacks use `lg:gap-(--island-gap)`.

Older manual shells may use `.application-settings-section-header` and
`.application-settings-section-body`; the same rules apply to them. Use the
component for new work and replace a manual shell when you change it.

```blade
<x-ui.section id="public-access-section" title="Public access"
    description="How this section affects the resource.">
    <x-slot:actions>
        <x-ui.button>Action</x-ui.button>
    </x-slot:actions>
    ...
</x-ui.section>
```

A section that most users do not need open can be collapsible: pass
`collapsible` (and `:open="true"` to start open). The title becomes a button
with a chevron (`aria-expanded`, `aria-controls` the body), the body is hidden
until it is opened, and the closed title row has no divider. Header actions
stay visible while it is closed. The Security page uses it for "All findings
({n})", "Packages and SBOM", and "Settings".

Sections keep `overflow: visible` so listbox panels and tooltips can escape
them. Do not add `overflow: hidden` to a section or its body.

Do not split one collection into a summary section followed by a table or log
section. Keep its status/action in the header, its view switcher or toolbar at
the top of a flush body, and its data in that same island. Repeated file
editors are the opposite case: each file gets its own titled island so its
content and actions remain clearly associated.

### Nested radii

Concentric boxes must follow:

```text
outer radius = inner radius + visible inset
```

Examples:

- a 6px tab or listbox option inside 4px padding uses a 10px outer box;
- an 8px button inside the unsaved pill's 8px padding uses a 16px outer pill.

Do not give visibly inset parent and child boxes the same radius. Flush or
edge-to-edge children are exempt because there is no visible inset to add.

Use an empty state when the section has no usable controls. `x-ui.empty`
(old `x-empty`) is one surface with a centered 14px title and a 13px muted
description (minimum height 160px; `sm` 128px, `lg` 384px). On its own it is
an island. Inside a section or a dialog it is one faint frame; `dashed` makes
the frame dashed (drop targets only). Its inner `.empty-state-well` is only
the centered content block, not a box.

```blade
<x-ui.empty size="sm" icon="layers" title="Nothing here" description="Explain what enables it." />
```

---

## 6. Controls

All normal controls are 30px high (`--ui-h-md`) with an 8px radius. Buttons,
inputs, selects and segmented controls read the token, so a button next to a
field lines up. Gitbay keeps its fields at 32px; Coolify uses 30px for both.

### Field grids

The grid must match the controls visible in the current state:

- two visible peer controls use two columns, not a three-column grid with an
  empty track;
- three visible peer controls may use three columns when their content stays
  readable;
- conditional fields remain in the same grid when they are part of that field
  group, so a URL or text input does not become wider than its peer column;
- collapse to one column at smaller breakpoints.

Do not pick a column count from the maximum possible state if the normal state
shows fewer controls.

### Inputs

Use `x-forms.input` and `x-forms.textarea` (they render `x-ui.field` with
`x-ui.input` / `x-ui.textarea`; use those directly in new markup). Fields need visible vertical spacing
between the label and control. Every field (`input-select` in `utilities.css`,
`.listbox-trigger`, `.chip-input`, and the settings-form rules) fills from
`var(--input-bg, var(--coollabs-recessed))` and borders with
`var(--input-line, var(--coollabs-line))`. The custom theme sets both tokens to
`initial`, so its fields keep its own recessed fill and line.
Read-only and disabled fields (`.input[readonly]`, `.input:disabled`,
`.select:disabled`, `.listbox-trigger:disabled`) use one rule in `app.css`
with `--input-locked-bg`, `--input-locked-line` (dashed), and
`--input-locked-text`, also inside settings forms. `x-forms.copy-input` has no
fill classes of its own, so it uses the same look. Password visibility uses the outline Reicon
`eye`/`eye-off` treatment from the shared input component.

### Dropdowns

Components: `x-ui.select` (old `x-forms.listbox`) for a value, `x-ui.menu`
for actions, `x-ui.popover` for any other anchored panel.

A button with a caret is a dropdown button: `<x-ui.menu hover>`. It opens on
hover (120ms; closes 250ms after the pointer leaves the button and the menu),
on click and with Enter / Space / ↓. Touch uses click. The split-action caret,
"New …" / "Add …" menus, Links, Export and Actions menus all use it. Icon-only
row menus stay click-only.

Do not use native `<select>` on application routes, including mobile fallbacks.
Use:

```blade
<x-forms.listbox id="property" label="Setting" :options="[
    ['value' => true, 'label' => 'Enabled'],
    ['value' => false, 'label' => 'Disabled'],
]" onChange="instantSave" />
```

Boolean checkboxes should normally become descriptive two-option listboxes.
Use `.live` behavior only when the selection needs an immediate server
rerender.

Keep checkboxes for compact permission matrices and multi-select lists. Those
controls must use the shared `x-forms.checkbox` / `x-ui.checkbox` anatomy: an 18px rounded custom
box, purple checked fill in light mode, yellow checked fill in dark mode, and a
high-contrast check mark. Never expose the browser or Tailwind Forms default
checkbox on application pages.

The popup panel uses a 10px radius around 6px options with a 4px inset. Keep
the option content left-aligned and size the panel to its content or trigger;
do not create an unnecessarily wide menu.

One-choice lists mark the selected option with a check mark at the right end. Multi-select lists (`x-ui.select
multiple`, filters, column and display menus) put `<x-ui.option-check />` at the right end of every option: a 16px
box, accent fill when checked. It follows the option's `aria-selected` / `aria-checked`, so set that on the option.

Panels use `--ui-panel-bg`: in light mode the content background (white), so the radius and the shadow set the
panel apart; in dark mode the recessed fill. A list that scrolls shows a "more items" hint: the list fades at the
edge where more items are, with a chevron while items are below. It is automatic on `.ui-menu-panel`,
`.listbox-panel` and `.searchable-listbox-options`; add `ui-scroll-hint` to any other scrolling list in a panel.

Every dropdown, menu, listbox panel, and the command palette uses the shared
`--shadow-dropdown` token (`0 4px 12px rgb(0 0 0 / 0.12), 0 2px 4px
rgb(0 0 0 / 0.08)`) for a restrained, consistent lift. Do not hand-roll a
heavier `shadow-lg` / `0 18px 50px` / `0.45`-alpha drop shadow on a menu.
Reserve the stronger `--shadow-modal` for actual modals, dialogs, and toasts.

Toolbar filter and sort buttons keep static labels (`Filter`, `Sort`). The
selected option is indicated inside the menu, not repeated on the trigger.

#### Livewire dropdown state synchronization

Instant-save listboxes must not flash back to an older value while Livewire is
saving or morphing the DOM. Treat the Alpine selection as the current visual
state until its request finishes:

- await the Livewire change handler and prevent overlapping selections while
  it is running;
- when a client-managed listbox can be rerendered by an unrelated or stale
  Livewire response, use the listbox's `preserveValue` option so the morph does
  not replace its newer Alpine value;
- scope `preserveValue` to controls whose value is owned by that interaction;
  do not use it when external server events must replace the displayed value;
- after saving through a related model, refresh the parent component's loaded
  relationship before rendering the response. A database write alone does not
  update an already-loaded Eloquent collection;
- use stable `wire:key` values for rows containing listboxes. Do not include the
  selected value in the key, because recreating the Alpine component causes a
  visible reset;
- remember that a portalled options panel is teleported outside its visual
  wrapper. Guard selection in the Alpine handler itself rather than relying
  only on `pointer-events` or a disabled wrapper.

The failure mode to avoid is: selection B is shown optimistically, selection A
is chosen next, the response for B morphs the listbox back to B, then the later
response finally shows A. The control should remain on the newest accepted
selection throughout the save sequence.

#### Multi-select filter dropdowns

Toolbar filters that can combine criteria use one multi-select listbox rather
than separate dropdowns or a single selected value. Follow the deployment
history filter in
`resources/views/livewire/project/application/deployment/index.blade.php`:

- set `aria-multiselectable="true"` on the listbox;
- group related options under compact uppercase labels;
- keep the dropdown open while options are toggled;
- use the shared 16px custom checkbox treatment: purple checked fill in light
  mode, yellow checked fill in dark mode, and a high-contrast check mark;
- show the number of active selections in a small count pill on the static
  `Filter` trigger;
- combine selections within one group with OR logic and combine different
  groups with AND logic;
- constrain only the options area with `max-h-80 overflow-y-auto`;
- place a persistent `Reset filters` action in a separate footer below the
  scrollable options, divided by a top border;
- disable the reset action when no filter is active, and close the dropdown
  after resetting.

Do not represent the empty state as a selectable `All` option. The footer reset
action is the single way to return the multi-select to its unfiltered state.

#### Inherited listbox option

A setting that inherits through levels (for example instance → team → server
→ app for image scan rules) uses `x-forms.inherited-listbox`. It wraps
`x-forms.listbox` and prepends one option with the value `''`:

```blade
<x-forms.inherited-listbox id="gateMode" label="Block deploys"
    inheritLabel="Use team default (Off)" :options="$options" />
```

- the label is `Use {level} default ({value})`: `{level}` is the level the
  inherited value comes from (`Coolify` for the instance level, then `team`,
  `server`), and `{value}` is that value's option label;
- choosing it stores `null`, so the field follows later changes of the level
  above. Do not copy the inherited value into the row;
- the top level has concrete values and no inherit option (pass no
  `inheritLabel`), and the server rejects an empty value for it;
- it saves instantly (`onChange`), like the other instant-save listboxes;
- a related choice that is not inheritance, such as "Detect automatically",
  uses a plain listbox with its own first option instead.

The reference is `resources/views/livewire/image-scan/partials/scan-rules.blade.php`.

### Standard table controls

Dense tables use `x-ui.table` (its parts in `docs/ui/data.md`) and the shared
`x-table.*` toolbar components so search, filters, sorting,
and backend loading states remain visually and behaviorally consistent:

- `<x-table.toolbar>` owns the responsive search-left/actions-right layout;
- `<x-table.search>` owns the search icon, optional loading indicator, clear
  action, sizing, and input anatomy;
- `<x-table.filter>` owns the static Filter trigger, active-count pill,
  multi-select panel, scrollable options area, and Reset filters footer;
- `<x-table.sort>` owns the static Sort trigger and single-select panel;
- `<x-table.loading>` overlays only the changing table data for backend search,
  filter, sort, and pagination requests.

Tables continue to own their filter options, sort choices, headers, rows,
queries, permissions, and empty states. Backend-filtered or paginated tables
must use `x-table.loading`; frontend-only Alpine tables reuse the same toolbar
and control anatomy but do not show an artificial loading state.

### Fix-state switch

The "All findings ({n})" card of the Security page splits findings into "Fixed
by an update" (a fixed version exists, or an action of the main card fixes it)
and "No fix yet". This is a view switch, not a filter, so it is not in the
`x-table.filter` menu and "Reset filters" keeps its meaning:

- a segmented control (`x-ui.segmented`) in the table toolbar, after the search: a 4px-padded
  neutral track (`bg-neutral-100`, dark `white/2%`) with 26px, 6px-radius
  buttons; the current one is the raised white pill (dark `white/9%`) with a
  hairline ring;
- `role="group"` with an `aria-label`, and `aria-pressed` on each button;
- each label has its count in parentheses: `Fixed by an update (5)`. The counts
  follow the search and the filters, so a switch never hides results without
  saying how many;
- "Fixed by an update" is the default. When it is empty, the empty state says
  "No finding has a fixed version." and links to "No fix yet ({n})";
- the same segmented anatomy is used for the "By package / By CVE" grouping
  toggle on the right of the toolbar;
- ignored findings are not a third state. The table footer has an "{n} ignored"
  link that opens the ignored list;
- a finding of a Dockerfile build that the base image has too says "Comes from
  {base}." in its details.

The reference is `resources/views/livewire/image-scan/vulnerabilities.blade.php`.

### Buttons

Component: `<x-ui.button>` (`variant` default, `primary`, `danger`, `ghost`;
`square` with a `label` for icon buttons). It renders the classes below.

- neutral actions use the shared `.button`;
- primary actions use the theme-aware purple/yellow tint;
- destructive actions use the existing error treatment;
- use outline Reicons where a matching glyph exists;
- avoid raw browser-default buttons and old dark-mode purple fills.

### Unsaved changes

`resources/views/components/unsaved-bar.blade.php` is a compact floating
bottom-center pill. Its Reset and Save changes are `x-ui.button` (default and
`primary`). It contains:

- “You have changes that haven't been saved yet.”
- a subtle Reset action;
- a theme-aware Save changes button matching the tab accent.

On small viewports the pill is inset (`inset-x-3`) and stacks: full label on
the first line, Reset / Save on the second (right-aligned). From `sm` up it
returns to the centered single-row nowrap pill.

Do not restore the old full-width footer.

Deferred fields in one Livewire component use one floating unsaved bar and one
submit action. Do not add a separate “Save configuration” button to every
card. Selectors that are safe to persist independently should use the existing
instant-save pattern. When those requests share a component with a modal draft,
pass the unsaved bar a `dirty` Alpine expression comparing that draft with its
initial values, so unrelated saves do not hide pending changes. Mount modal save
bars only while the modal is open to avoid inactive keyboard shortcuts.

---

## 7. Dense tables

Collections with many rows should use the Cloudflare-inspired table pattern:

- toolbar above the table;
- search on the left;
- filters, sort, view toggles, and Add on the right;
- 40px header row and roughly 48px data rows;
- subtle row hover;
- plain text or the shared bare status badge rather than pills or colored chips;
- compact action at the far right;
- no separate section island for each item.

Do not add a summary card above a table when it only repeats the row count,
current page, or refresh interval. Keep counts and pagination in the footer.
Background polling stays silent unless its state is actionable; do not add a
“Live updates” badge just to explain that a table refreshes. Filters only
render meaningful values; use the shared listbox instead of a number input or
browser-native control.

The footer is always inside the table shell:

- `Showing X–Y of Z` on the left;
- first, previous, current page, next, and last controls on the right.

Hide the entire pagination footer when there is only one page (`totalPages > 1`).
A lone “1–2 of 2” bar with disabled controls adds noise and is unnecessary.

Use `x-status-badge` for resource and execution state (`x-ui.badge` and
`x-ui.badge.dot` for other labels and dots). It is a small neutral
pill with a semantic dot, not a full colored rectangle.

Relevant classes:

- `.data-table`
- `.data-table-header`
- `.data-table-row`
- `.table-badge`

Create a page-specific grid class when columns differ. Add responsive rules
that hide secondary columns before allowing horizontal overflow.

### Severity badge, security marker, gate status, and the Security main card

Image scan findings use shared pieces in
`resources/views/components/image-scan/`. They keep the status badge rule:
the surface stays neutral and only a small mark carries the color, and the
severity word is always in the text, so color is never the only signal.

Severity tokens live in `app.css`, with a light value in `@theme` and a dark
value in `.dark`. They are OKLCH only and never follow the accent or
`--color-warning`, because the custom theme recolors both.

| Severity | Dot color | Why |
|---|---|---|
| critical | `--color-error` (`bg-error`) | the existing error red |
| high | `--color-severity-high` (orange) | between error red and warning yellow |
| medium | `--color-severity-medium` (sky blue) | not yellow like warnings, not purple like the accent |
| low, unknown | neutral | no urgency |

- Every severity dot clears 3:1 (non-text contrast) on the badge background in
  both themes, and medium is more than 10 ΔE (OKLab ×100) from the accent and
  the warning color. `tests/Unit/ImageScan/SeverityTokenContrastTest.php`
  enforces both. Change a token and run it.
- `<x-image-scan.severity-badge severity="critical" :count="2" />` renders
  `x-status-badge` with the types `severity-critical`, `severity-high`,
  `severity-medium`, or `severity-low` (unknown is neutral). The label is
  `2 critical`, or `Critical` (sentence case) when `count` is null.
- `<x-image-scan.marker status="update_now" text="Update now" label="…" tooltip="Update to 15.15." />`
  is the security marker for lists: a `shield-alert` icon with visible text,
  never a tooltip-only count, so it works on touch screens.
  - Only two statuses get one: update_now ("Update now", the icon in
    `text-error`) and no_fix ("No fix yet", a neutral icon). The color is on
    the icon only; the text keeps the normal foreground. Every other status
    renders nothing.
  - `tooltip` (`data-tooltip`) is the sentence of the primary action, when
    update_now has one. `label` (`aria-label`) names the status and that
    action: "Security: update now. Update to 15.15." The marker sets
    `data-tooltip-wrap`, so a long action sentence wraps at `max-w-xs`
    instead of running off the screen. Short labels keep the default
    one-line tooltip; add `data-tooltip-wrap` only to sentence tooltips.
  - It sits right after the resource name: the environment list (table and
    cards), the server Resources tab, and the canvas cards (in the chip row,
    before the extra servers chip; `Card.svelte` draws the same anatomy from
    the node's `security` value).
  - Lists rendered by Alpine pass an expression instead of values:
    `<x-image-scan.marker bind="item.security" class="relative" />`. Add
    `relative` when the row has a full-row link overlay, so the tooltip still
    opens.
  - Compute the markers of a whole list at once with
    `VulnerabilityMarkers::for($resources)`. It reads the stored statuses
    (`SecurityStatus::storedMany()`) with a fixed number of queries, never one
    per row, and never reads findings. A resource that is not scanned now
    (instance does not allow scanning, its server has scanning off, or an app
    turned its scan off; one rule in `ImageScanPolicyResolver::offState()`) is
    not_checked: no marker, no sidebar dot, and no dashboard count.
- The team Security page (Monitoring > Security,
  `livewire/image-scan/fleet-vulnerabilities.blade.php`) is a top-level
  destination: title and summary, one dense table with every resource the
  user can see.
  - Columns: Resource (with project / environment under the name), Status,
    Action, Server, Checked.
  - Status: the badge of the main card ("Update now" error, "Security update"
    warning, "No fix yet" and "Check needed" neutral), or muted text "No action
    needed" (ok) and "Not checked". A resource with several images that needs
    an update adds "{k} of {n} images" under the badge (11px muted,
    `TeamVulnerabilities::imagesLine()`). One row per resource; images are never
    nested rows.
  - Action: the sentence of the primary action (update_now and
    update_available), as a link to the resource's Security card
    (`#security-section`) in the text link style (`underline
    decoration-neutral-400/40 underline-offset-4`); muted "Check again:
    {reason}." as the same link for check_needed; muted, unlinked "No fix
    released yet. Coolify checks daily." for no_fix; muted, unlinked "why not
    checked" text for not_checked. No buttons and no bulk actions.
  - Sort: update_now, update_available, no_fix, check_needed, ok,
    not_checked, then the resource name. Filters: Status (with a count per
    status, "Update now (3)", and in the URL as `statuses[]`), Server, and
    Project in one `x-table.filter`. 25 rows per page by default.
  - A search by CVE, GHSA, or package lists the resources with a matching
    finding and switches the Status and Action columns to the match and its
    state ("Fix available upstream", "No fix yet", "Ignored", the words of
    All findings). A small status badge stays next to the resource name.
    Only the search decodes findings.
  - Resources that were not scanned are hidden by default (no status filter),
    so they do not bury the ones that need an action, but never silently: a
    muted line under the table says "{n} resources on {m} servers were not
    scanned, so Coolify cannot tell." with the link "Show them" / "Hide them"
    (`showNotChecked`, in the URL). The Status filter "Not checked" shows them
    too.
  - A scan event reloads the page at most once per 10 seconds
    (`FleetVulnerabilities::RELOAD_INTERVAL`); a server scan sends one event
    per image.
- Fleet callouts:
  - The dashboard shows one callout, only for update_now: "{n} {resource
    needs/resources need} a security update now." + Review (danger), which
    opens the Security page filtered to update_now. After a dismiss it shows
    again only when a resource that was not dismissed needs an update now:
    `resources/js/security-callout.js` keeps the dismissed resource UUIDs in
    `localStorage` and clears them when no resource needs an update now.
    Nothing else about security goes on the dashboard.
  - The Security page shows admins "{n} servers do not scan images." Its
    `localStorage` key holds the number, so a new number shows it again.
  - Callout keys are per team (`….dismissed.{teamId}`): a dismiss in one team
    never hides the callout of another.
- `<x-image-scan.gate-status :result="$deployment->scan_gate_result" />` is the
  deploy gate state: a `x-status-badge` button ("Blocked" error, or "Not
  scanned" warning when the scan could not run) that opens a popover with the
  same anatomy as `x-configuration-warning` (icon tile, headline, links). The
  popover is `position: fixed` and placed from the trigger, so it escapes the
  `overflow: hidden` log viewer. It replaces the status dot in the deployment
  log toolbar when blocked (no card above the log). The application heading
  teleports it into `#configuration-warning-hud-slot` from `xl` and repeats it
  in the in-flow heading below `xl`, for the latest non-preview deployment
  only. A blocked popover shows the sentence of the primary action for the
  blocked image (`:action`, from `SecurityCard::gateAction()`) and an "Open
  Security" link; it never runs an update itself. "Deploy anyway" shows only
  where the page can run it and the user has Write access; otherwise "Ask
  someone with write access to deploy anyway."
- The Security main card (`livewire/image-scan/vulnerabilities.blade.php`, data
  from `SecurityCard::for()`) is the first section island of a resource's Security
  page, for people who are not security experts. It answers "Is this OK, and
  what do I click?" first: status, sentence, and one action, then the why-list
  (spec 15.11). It is one component for every resource: a list of the images
  the status counts. No summary tiles, no severity counts, no separate
  problems table, and no row menus: a count that the status does not use
  (upstream package fixes, CPE-only matches, findings that are not relevant)
  contradicts the sentence.
  - Card header: title "Security" with the status badge of the resource in the
    badges slot ("Update now" error, "Security update" warning, "No fix yet"
    and "Check needed" neutral, none for ok and not checked), and "Checked
    {time}" (absolute time in the tooltip) and Scan now in the header actions
    (not for check_needed, where Scan now is the primary action in the body).
  - Vocabulary: the plain layer (the card) says "problems"; the expert layer
    (All findings, Packages and SBOM, the row footer, ignores) says
    "findings". Never "issues" or "vulnerabilities" in the UI.
  - Not scanned yet: apps say "Not scanned yet. The next deploy scans the
    image."; databases and services say "Not scanned yet." with a highlighted
    Scan now (only for users who may update the resource).
  - One image (a database, a Docker image app, a Dockerfile app): the row is
    open and has no list frame, no row header, no chevron, and no second status
    badge; the card badge is the status. The image ref is shown in the
    sentence only when the sentence starts with it; an own-built app ("This app
    has…") shows the ref only in the footer.
  - Rows: every image the status counts. That includes a scanned service
    application or database without a result and every image of a Compose
    app without a result in its current deployment (keyed
    `compose-{md5(service)}`). These rows show "Not checked" and "{ref} has
    not been checked yet.", and Scan now stays in the card header.
  - Several images (a service, a Compose app): a 15px medium line "{k} of {n}
    images need an update" only when k > 0 (k = rows with update_now or
    update_available). For k = 0 there is no header line: the card badge
    already says the status, and "All images are up to date" is never used.
    Then one bordered list (`aria-label="Images"`, rows split by dividers).
    Rows are worst first (update_now, update_available, no_fix, check_needed,
    ok, not_checked, then the name). The first row with a problem is open; the
    others, and every "No action needed" row, are closed.
  - Row header (several images): a real `<button>` with `aria-expanded` and
    `aria-controls` that holds the chevron, the name (13px medium; the service
    application or database, or the Compose service) and the image ref (mono,
    11px muted under a name, else 12px); then the status badge (muted text "No
    action needed" or "Not checked" without one) and the primary action
    (highlighted on the first row, else neutral) or copy chip. A merged
    service update (spec 15.5) has its button on the first row of the group
    only; the other rows show muted "Updated with {first name}".
  - Open row content, from `partials/security-image.blade.php`, in this order:
    - The sentence of `SecuritySentences::imageSentence()` in 15px medium
      (starts with the image ref in mono when the sentence does).
    - One image only: the primary action right under the sentence, on its own
      line (highlighted button, or the copy chip at full width), or the
      highlighted Scan now for check_needed. It is the first control of the
      card in tab order.
    - The attack note of `attackNote()` (update_available only), the no_fix
      advice (`noFixAdvice()`), the extra lines, and the version check notes,
      13px dim.
    - A Compose app image that a security update replaced: a 12px faint line
      "Coolify deploys {to} instead of {from} from your compose file." with the
      text button "Use the compose file" (`removeImageOverride()`), which drops
      the override for the next deploy.
    - Why-list "Fixed by this update" ("Not fixed yet" for no_fix): up to 3
      rows in one bordered list, inside the open row of its image, so the
      image is always clear. Line 1: the title (13px) and, on the right, the
      severity badge with the CVSS score next to it. The score shows only when
      its CVSS range has the same severity (9.0 critical, 7.0 high, 4.0
      medium); otherwise the badge alone, with "CVSS 7.5" in the tooltip, so a
      row never reads "Medium 7.5". Line 2, 11px muted: "{package} {version} ·
      {display ID} · {signal}"; the ID links to NVD or GitHub, and "Used by
      attackers" is in `text-error`. Then the link "{n} more problems this
      update fixes →", which opens All findings (filtered to the image when
      the resource has several).
    - Provenance: one 12px muted line with the 12px medium label "How Coolify
      knows:" and the sentence of `SecuritySentences::provenance()`.
    - Other fixes: a `<details>` "{n} other fixes" whose `chevron-down` points
      right when closed and turns 90° when open (180ms,
      `cubic-bezier(0.23,1,0.32,1)`, `motion-reduce:transition-none`). The open
      list spans the full row width: each action with its sentence and a
      neutral button or copy chip, then "and {n} more".
    - Footer, above a divider: "Running {ref} {short digest}" (the first 12
      characters after `sha256:` of the repo digest, else of the image ID, with
      `x-ui.clipboard` for the full value) · "{n} findings" · "Packages and
      SBOM" · "Settings". The links use the text link style (`underline
      decoration-neutral-400/40 underline-offset-4`, full decoration on
      hover). "{n} findings" opens All findings, "Packages and SBOM" and
      "Settings" open their cards: each dispatches `open-settings-section`
      with the section id (`x-application.settings-section` opens itself and
      scrolls into view). For several images they also filter the section to
      that image (`showImageFindings()` and the Packages
      `security-show-image-packages` event). A "·" separator stays with the
      part after it, so no line ends with one.
  - Provenance never states a count of its own, so it cannot contradict the
    sentence; the "better" rule guarantees that an offered update adds no
    problem with an exploit signal. When the stored entry has `added` > 0 it
    adds "It has {m} other problems that attackers are not known to use."
    Without a stored candidate there is no line, so it never claims a scan.
  - Fix button for every deployment type (`UpdateResourceImage`): a new tag
    changes the stored configuration (the tag of a Docker image app, `image`
    of a database, the compose file and images of a service, the Coolify
    variable when `${IMAGE}` or `repo:${TAG}` sets the image, or the image
    override of a Compose app from Git), so it stays after later deploys. A
    newer build of the same tag changes nothing: the next start pulls the
    scanned digest and tags it (`ImageStartPin`). Raw Compose deployments and
    other variable forms keep the "Change the version in the compose file"
    sentence without a button.
  - Confirmation (`x-modal-confirmation`, on the `x-ui.dialog.panel`): one line per image "{ref} {short
    digest} → {new ref}" (with the name for a service), what restarts (a
    service names every application and database it restarts), and the
    warning: the patch release sentence for a database, the template warning
    for a service. Buttons show only to users who may run them (Write for
    updates, Deploy for Rebuild) and never for `id = 0` or a transferred-away
    server. Scan now on a transferred-away server says "Another Coolify
    instance manages this server now." and starts nothing.
  - Motion: a row opens and closes by animating height and opacity together
    (`grid-rows-[0fr]` → `grid-rows-[1fr]` with `opacity`, 180ms,
    `cubic-bezier(0.23,1,0.32,1)`); the chevron turns 90° with the same
    timing. The server renders the open state, so nothing animates on page
    load, and `motion-reduce:transition-none` makes it instant. A closed body
    is `inert`. Row keys are the scan UUID (or the owner UUID for an image
    without a scan), never a position.
  - Titles: `ScannerText::tidyTitle()` cleans parsed and stored titles. It
    removes advisory labels ("Issue summary:"), leading changelog tokens
    ("[1.0.9-10.0.1] - "), "[Orabug: …]" groups, and trailing "[CVE-…]"
    references, and keeps only the first entry of a changelog. The parser
    takes the related description when the finding's own description is a
    changelog. A stored title that still looks like a changelog entry shows
    the fallback "{package} {version}: {severity} vulnerability" until a
    rescan (`ScannerText::storedTitle()`).
  - No totals and no severity bar: the only total finding count of the page is
    in the "All findings ({n})" header, and the row footer has the count of its
    image. Every count uses `number_format()` ("1,362"). The collapsed "All
    findings", "Packages and SBOM", and "Settings" cards follow, with the same
    `gap-6` between every card. Settings holds the rules and ignored findings
    of an app; on a database or service it lists the ignored findings only (a
    service with the ignores of its applications and databases, "Set for"
    names the image). Hidden helpers in the stack (the teleported ignore
    modal) stay `hidden`, so they add no second gap.
  - All findings: the fix-state switch "Fix available upstream ({n})" / "No
    fix yet ({n})" (a fixed package version exists, which is not the same as
    the card's update), and the column "Findings" in the By package view.
  - Image picker (`x-image-scan.image-select`): the "All findings" and
    "Packages and SBOM" toolbars show a single-select "All images" button
    (`layers` icon, highlighted when one image is picked) left of Filter, only
    when the resource has more than one image. The image is not in the Filter
    menu, and "Reset filters" does not clear it.
  - Row actions in the findings tables are icon buttons (`eye-off2`, tooltip
    "Ignore" or "Ignore package"), not labelled buttons on every row.

---

### Application Access (traffic path)

On the application General page (not Docker Compose), the Access island opens
with the traffic path (`livewire/project/application/partials/access-flow.blade.php`):
three boxes joined by dashed wires that flow toward the middle box. Under
52rem of island width the boxes stack and the wires run down.

- **The internet**: up to four domains (a green lock for HTTPS, a red open
  lock for HTTP, an external-link icon on hover), "N more domains", and a
  "Manage domains →" link in the footer.
- **This application** (accent border, accent badge): "Listens on port"
  (`portsExposes`), "Published on the server" (`portsMappings`, not on Swarm),
  the PORT-variable and no-port notes, and the footer "Wrong port can make app
  unreachable."
- **Other containers**: the internal hostname (the `InternalAccess` Livewire
  component, read-only with copy), "Also known as" (`customNetworkAliases`, not
  on Swarm), and the shared network as a mono pill with copy.

Boxes: 12px radius, a faint border and fill, a 32px icon badge, a 13.5px
title, an uppercase 11px key label with the field helper. The fields are the
General form's own (`wire:model`), so the unsaved bar, validation, and Save
handle them; there is no separate networking dialog. Authentication follows
under a divider.

### Flow boxes (shared)

Access, Build & deploy, and Container draw their settings as flows: boxes
(`.flow-node`, a head with a `.flow-badge` icon, `.flow-title`, `.flow-sub`)
joined by dashed `.flow-wire` lines (`.is-right` flows right, `.is-left`
flows left) in a `.flow` grid inside `.flow-wrap` (a size container). Under
52rem of width the boxes stack and the wires run down. Inside a box: form
fields, `.flow-kv` key/value rows (`.flow-k` uppercase 11px key, `.flow-value`
plain value), `.flow-status` lines with a dot (`.is-ok`, `.is-warn`),
`.flow-chip` mono pills, `.flow-refs` copyable references, `.flow-steps`
numbered steps, `.flow-empty` notes, and a `.flow-foot` line closed by a faint
divider. A `.flow-strip` holds top-level choices in columns above a flow,
closed by the same divider.

### Application Build & deploy

The Build & deploy island on the General page (not for Docker image apps,
which keep "Nothing to build"):

- a strip with Build strategy, Web server (static), and Site type;
- the pipeline: **Source** (base directory, Dockerfile or compose location,
  Preserve repository, Watch paths; "Paths start at the repository root.") →
  **Build** (stage target, install and build commands, compose build command
  and its preview, Builder selection; "<strategy> builds it on …") → **Run**
  (start command, compose start command and its preview, publish directory,
  or a note such as "It starts with the CMD or ENTRYPOINT of your Dockerfile.");
- the code editors (Nginx configuration, compose file, Dockerfile) below;
- **Container image**: a built app shows Build (strategy and site type,
  read-only, "Edit build options →") → Image (Image and Tag fields) → Pull it
  anywhere (the registry host and the `image:<commit-sha>` and `image:tag`
  references, live while you type); a Docker image app shows Registry (host
  and pull status) → Image → This application ("Runs" chip);
- **Deployment lifecycle**: Before (pre-deployment command and container) →
  Deploy (four numbered steps) → After (post-deployment command and
  container).

All fields are the General form's own, so the unsaved bar and Save handle them.

### Application Container

The Container island on the General page opens with the runtime as two boxes
and one wire (`.flow.is-two`): **Docker run options** (the
`customDockerRunOptions` field, mono) → **What the container gets**. The
second box explains each flag the way Coolify applies it
(`resources/js/docker-run-flags.js`, `window.explainDockerRunFlags`, live
while you type): the 15 supported flags get a sentence, capabilities show
`+` or `−` and the capability in words, `--privileged` and unsupported flags
are warning-colored, and unsupported flags are struck through. The footer
counts the skipped options. Labels follow under a divider.

### Projects and Servers lists

`/projects` and `/servers` are islands (`section-island`): a header island
(title, New button, search, sort menu, grid / list, Canvas), a **Favorites**
island ("Your pinned projects/servers, always one click away. Star any … to
add it here."; only when something starred matches the search), then
**All projects / All servers** ("Other …" when there are favorites) with a
summary line and the pager (12, 24, 48, 96 per page; the pager is for the
others, favorites are never paged). Starring moves an item between the islands
at once. Search, sort, view mode, and paging stay in the page's Alpine data
(`projectsIndex()`, the servers page `x-data`); the cards and rows of both
islands come from one partial per page (`project/partials/project-items`,
`server/partials/server-items`). Server sorts: Name A–Z / Z–A, Most
resources, Status (problems first: red and grey badges, then Issue, then
Online). The summary line counts each problem badge ("40 servers with 35
resources: 6 unreachable, 3 disabled, 27 with issues, 2 unknown."), so
each number matches the badges; `ReadsServerUsage::serverBadge()` is the one
status source of the cards, rows, sort, search and summaries.

### Server usage rings

`<x-server-usage-rings uuid="…">` (one inline row of 14px `x-ui.ring`s, `.ui-rings-inline`:
ring, the value in the text color, the label dim, "◔ 3% CPU", then Net: a 14px two-bar meter
(left inbound in success green, right outbound in brand light, log scale 1 B/s – 125 MB/s) with
the total rate as a short value with its unit ("6.3K/s", "120K/s", "1.2M/s") and "Net", so the row keeps
its width; the title has ↓ in · ↑ out in full. The labels always show: a narrow card wraps the
row to a second line. Server cards: server icon (28px),
name, the compact status badge (.server-card-badge, 11px; on a narrow card only its dot, and the
state word starts the line under the name, see the server table row), star (not on the home page; an unstarred star floats over the top right corner on
hover and takes no room), then the badge note (`.server-status-note`, 12px, in the badge tone: why the server is not Online, e.g. "Coolify does
not connect: unreachable 7+ days"; the same text on the table row), then the
description (two lines). A name that is still cut has its full text as the title of the card or row
link (hover), and it wraps to show in full while that link has keyboard focus, four cards per row (like projects); Alpine `serverUsageRings`,
`resources/js/server-usage.js`) loads a server's usage through the page's
Livewire `serverUsage(uuid)` method (`ReadsServerUsage`: team scope, `view`
policy, then `ServerCanvas::usage()`, which Sentinel feeds and caches for 30
seconds). It loads when the card scrolls into view and then at most every 30
seconds while it stays visible and the tab is shown, so one request per
visible server. The method is `#[Renderless]`: it returns data and does not
render the page again. States: `loading` (the values are faint pulsing bars,
`data-usage="loading"`, and screen readers get "Loading usage"; never "—"), `ok`, and the
states without values, which show one note instead of the rings (on a table row one cell
over the five usage columns): `off` "Metrics off" (Sentinel is not asked), `empty` "No data
yet", `unreachable` "No usage: server unreachable", `unusable` "No usage: server not
validated", `disabled` "No usage: Coolify does not connect" (force-disabled or transferred),
`error` "Usage could not load". A card passes `target="server"` (the page's server item):
it keeps the last values and state, so the table row of the same server starts with them
after a view switch instead of loading again (and the other way round).

### Stars (favorites)

Stars are stored per user in the `stars` table (`App\Models\Star`,
`STARRABLE_TYPES`, the `HasStars` trait, which deletes a model's stars with
it). Servers, projects, applications, services, and databases can be starred.
`App\Actions\Star\ToggleStar` stars or unstars after a `view` policy check;
the `StarToggle` Livewire button (headers, top bar) and the `toggleStar(uuid)`
method of the projects and servers lists use it. In the lists the
`<x-star-button item="…">` component (`.list-star`, `.is-on`, `.is-row` for
table rows) calls `$wire.toggleStar` and updates the Alpine item. Starred
items are never kept in the browser.

### Server General page

`/server/{uuid}` (`Server\Show`; localhost uses `partials/localhost-general`)
is a stack of islands:

1. **Server details** ("The name and description Coolify shows for this
   server."): the Ready / Validation required badge, Link provider and Enable
   management, the transfer, Lima, and disabled notices, then Name and
   Description.
2. **System** (`server-overview-section`, "Operating system, hardware, and
   software versions of this server."): the provider badge, Power on, and
   Refresh details; a tile per detail (`partials/server-details`,
   `x-ui.stat variant="info"`, old `.system-tiles`): Operating system, Architecture, Kernel, CPU cores
   ("2 cores"), Memory, Docker version, Compose version, Uptime (title: "Up
   since …"). Without fetched details a short line says so.
3. **Resources** ("Live CPU, memory, disk, and network usage of this
   server."): `<x-server-resource-gauges :server>` (`x-ui.gauge`),
   loaded like the card rings (`serverUsageRings(uuid, 'serverResources')`,
   at most every 30 seconds while visible). Network is the larger of receive
   and transmit (`ServerCanvas::network()`, cached 30 seconds) against a 1
   Gbit/s full scale: Coolify has no link speed field, and 1 Gbit/s is the
   common server port.
4. **Connection** ("How Coolify reaches this server over SSH."): Validate /
   Revalidate in the header; IP, SSH user, SSH port, and **SSH key** (a
   listbox of the team's SSH keys; a change connects with the new key at
   once through `App\Actions\Server\UsePrivateKey`, the action of the
   Private Key page too, and keeps the old key when the check fails); then
   timeout, timezone, and wildcard domain; the server role.

The Private Key page stays for key management (generate, add, copy the public
key). The CA certificate has no rail item: its two islands
(`ca-certificate/sections`) are on the Advanced page, below the Advanced form,
from the same `CaCertificate\Show` component with `embedded`; the old
`/ca-certificate` URL still works and marks Advanced in the rail.

### Application Domains page

The page is a stack of islands (`livewire/project/application/domains.blade.php`):

1. a header island: "Domains", the description "Every address this app answers
   to, checked against DNS and routed to the right port.", and the search, DNS
   menu (with Check all DNS), and Add domain controls; page notices (labels,
   no services, permissions) sit under it;
2. one flush domains island ("All domains", or one per Compose service), with
   a summary line such as "2 domains, all with DNS pointing here." and a
   table: Protocol (HTTP/HTTPS text), Domain (favicon and link without the
   scheme), DNS (status badge; a mismatch opens the DNS records), Redirects
   (chips such as `HTTP → HTTPS`, `→ www`; a www chip only on the host it
   moves; else a muted "None"), Port (mono; an accent dot when set for this
   domain; an error "Missing" chip), Indexing (a muted "Indexable" or a warning
   "Noindex" chip), and Actions (icon buttons: Check DNS, Settings, Delete);
3. a Suggestions island for addresses Coolify found but that are not added:
   Protocol, Domain (with the DNS message), Why (chip), DNS, and Actions (Check
   DNS and Add domain / Continue);
4. the Redirects island (redirect type, and HTTP to HTTPS when there are HTTPS
   domains).

The search hides rows and whole islands without a match. The grids are
`.application-domains-grid` and `.application-domain-suggestions-grid` on top
of `.service-domains-overview-grid`, so the small-screen layout below is shared.

### Domain rows on mobile

Domain tables become compact summary cards below 600px. Keep the public URL on
its own line, followed by a short routing summary such as `HTTP → HTTPS · Port
80 · Noindex`. Put DNS status and the existing icon actions on the final row.
Do not squeeze desktop label/value columns into a mobile card or move settings
behind an overflow menu. Long domains wrap, and icon actions retain 40px touch
targets.

## 8. Modals, confirmations, and toasts

### Modals

Components: `x-ui.dialog` (and `x-ui.dialog.panel`), `x-ui.confirm` for a
simple "Are you sure?". `x-modal-input` and `x-modal-confirmation` render the
panel. It is one panel (see section 5, "Dialogs"):

- the island padding and radius, a title row with a faint divider, and a plain
  body: no inset box;
- content-width desktop sizing;
- shared 30px controls;
- no redundant description below a self-explanatory title;
- custom listboxes instead of native browser selects;
- listbox and dropdown panels must render above the modal body and escape its
  scroll container. Never clip a panel at the modal boundary or make users
  scroll the modal to see its options;
- when there is not enough viewport space below the trigger, open the panel
  above it while keeping the panel visually on top of the modal;
- right-aligned footer actions below a divider;
- compact action buttons, never a submit button stretched by a column layout.

Edit modals should use the same field layout and option set as their matching
create modal.

### Command palette

The global search command palette (`livewire:global-search`) is a compact
top-anchored overlay:

- elevated shell with hairline ring and modal shadow (not a heavy floating card);
- recessed-neutral header strip with outline search glyph and 14px input;
- compact OS-aware mod+K (`⌘K` on macOS, `Ctrl+K` on Windows/Linux) / `/` / `ESC` kbd chips matching the sidebar search trigger;
- nested base-color results body with group labels in sentence case;
- dense result rows as inset 6px-radius pills (listbox anatomy), not full-bleed
  bars with global focus rings;
- hover uses neutral fill; keyboard focus uses a soft accent wash plus a 2px
  left rail — never the global `ring-2` / ring-offset treatment;
- create rows use a neutral plus tile that only picks up the accent when the
  row is focused;
- type pills and quickcommand chips stay recessed; they tint with the accent
  only on the focused row. In dark mode the text of the focused row's chips,
  its icon tile glyph, and its chevron are white;
- in dark mode the shell, header, and results body carry the brand-purple
  tint from Part 1 (rules after the dark `.view-toggle` rules in
  `resources/css/app.css`). Light mode stays neutral;
- neutral thin scrollbar inside the results body (not brand-colored);
- create-resource modals opened from the palette reuse the standard
  `application-settings-section` layer-card shell.

Preserve keyboard navigation (arrow keys, Enter via focused links, Escape to
clear then close), `/` and mod+K (⌘K / Ctrl+K by OS) open shortcuts, and the multi-step
server → destination → project → environment create flow.

### Toasts

`resources/views/components/toast.blade.php` (`.ui-toast` markup, see
`docs/ui/foundations.md#toast`) provides the global
`window.toast(message, options)` API and Livewire event handling.

Current toast behavior:

- compact layered card, maximum width 26rem;
- Reicon status tile for success, info, warning, danger, or default. The tile
  (`.toast-icon`) is flat: a 1px border in the status color;
- a faint edge (`.toast-card`, dark `rgb(255 255 255 / 0.05)`) that blends into
  the toast background;
- title plus optional description;
- dismiss and copy-details actions;
- normally up to four stacked notifications, without evicting persistent notices;
- four-second dismissal, paused while hovered;
- `persistent: true` disables automatic dismissal, including after hover; users close these notices with the dismiss button;
- support for all six screen positions and sanitized custom HTML.

Do not bring back the old oversized dark rectangle.

---

## 9. Terminals, logs, and metrics

### Terminals

Application and server browser terminals use the same browser-oriented console
shell, theme picker, compact header controls, and outline `browser-terminal`
Reicon. Hide a container switcher when only one container exists.

The themed console shell belongs to an open session. Before a target is
selected, the global Terminal page stays a normal top-level destination: a
full-width section island titled `Start a terminal session`, its filter input in
the card header actions, and grouped `Servers` / `Containers` rows reusing the
command-palette row classes. Do not render an empty full-height console canvas
just to host the target picker, and do not offer the console theme selector
before a session owns that canvas. Rows show the target name, a muted server
column that only appears when the team has more than one server, and the shared
chevron. Group headers stick to the top of the scrolling list and carry a count.

### Logs

Component: `x-ui.logs` (the `.logs-viewer*` frame); code: `x-ui.code.block`.

Runtime and deployment logs should feel like a clean terminal surface:

- keep a single log stream inside one section island instead of adding an
  introductory card above it;
- one compact toolbar;
- a recessed monospace log viewport;
- search and line-count controls aligned with icon actions;
- clear live/follow state;
- fullscreen support without changing the control language;
- custom listbox-style menus instead of browser dropdowns.

### Metrics

Components: `x-ui.chart` for ApexCharts frames, `x-ui.gauge`, `x-ui.ring`,
`x-ui.stat`.

Metrics pages use separate section islands for range selection, CPU, and memory.
Charts follow the application metrics implementation:

- 240px area chart;
- smooth 2px stroke and restrained gradient fill;
- dashed neutral grid;
- no ApexCharts toolbar;
- tooltip positioned at the hovered point;
- UTC on both axes and tooltip;
- 20% headroom above observed values;
- downsample long time ranges before rendering.

Only add a metric if Sentinel exposes historical data for it. Current Sentinel
history endpoints store CPU, memory, disk, network throughput, and load average
(Sentinel PR #47 added disk, network, and load). Bulk snapshot endpoints
(`/api/summary`, `/api/containers/current`) return the latest host and
per-container values in one call for fleet-wide views.

The fleet Metrics page (`/metrics`, top-level sidebar) aggregates these across
every team server: KPI tiles, per-metric trend cards, a threshold-colored
servers table, and a fleet-wide hottest-containers list.

---

## 10. Current reference surfaces

Use these as implementation references:

| Surface | Reference |
|---|---|
| Dashboard overview | `resources/views/livewire/dashboard.blade.php` |
| Top-level collection cards | `resources/views/livewire/project/index.blade.php`, `resources/views/source/all.blade.php` |
| Top-level settings families | `resources/views/components/team/settings-layout.blade.php`, `resources/views/components/notification/settings-layout.blade.php` |
| General settings and form anatomy | `resources/views/livewire/project/application/general.blade.php` |
| Advanced settings | `resources/views/livewire/project/application/advanced.blade.php` |
| Resource actions in the topbar | `resources/views/livewire/project/application/heading.blade.php`, `resources/views/components/split-action.blade.php`, `resources/views/livewire/server/navbar.blade.php` |
| Grouped settings sidebar | `resources/views/components/application/configuration-sidebar.blade.php`, `resources/views/components/server/sidebar.blade.php` |
| Dense environment table and footer | `resources/views/livewire/project/shared/environment-variable/all.blade.php` |
| Standard table toolbar controls | `resources/views/components/table/*` |
| Application metrics charts | `resources/views/livewire/project/shared/metrics.blade.php` |
| Fleet metrics page | `resources/views/livewire/fleet/metrics.blade.php` |
| Browser terminal workspace | `resources/views/livewire/terminal/index.blade.php` |
| Section island | `resources/views/components/ui/section.blade.php` (`x-application.settings-section` renders it) |
| Custom dropdown | `resources/views/components/forms/listbox.blade.php` |
| Empty state | `resources/views/components/empty.blade.php` |
| Status pill | `resources/views/components/status-badge.blade.php` |
| Severity badge, security marker, gate status, security dot | `resources/views/components/image-scan/` |
| Team Security page | `resources/views/livewire/image-scan/fleet-vulnerabilities.blade.php` |
| Security main card | `resources/views/livewire/image-scan/vulnerabilities.blade.php` |
| Floating save pill | `resources/views/components/unsaved-bar.blade.php` |
| Global toast | `resources/views/components/toast.blade.php` |
| Command palette / global search | `resources/views/livewire/global-search.blade.php` |
| Outline icons | `resources/views/components/reicon.blade.php` |
| Shared styling | `resources/css/app.css`, `resources/css/utilities.css` |
| HTTP error pages | `resources/views/components/error-page.blade.php`, `resources/views/errors/*` |

HTTP error pages (400, 401, 402, 403, 404, 419, 429, 500, 503) use the shared
`<x-error-page>` component on the public auth-style canvas: theme-aware status
code, compact title and muted description, neutral `.button` actions, and an
`auth-text-link`-style Contact support link. Keep copy sentence-case and avoid
oversized 200px status numbers.

---

## 11. UI implementation checklist

1. Inventory every route and reusable partial in the family before editing.
2. Read the current Blade and Livewire class before changing presentation.
3. Preserve every existing action, authorization check, loading state, and
   confirmation.
4. Add the grouped settings sidebar and scoped workspace/form class.
5. Convert meaningful groups to section islands (`x-ui.section`).
6. Make the responsive column count match the controls visible in every state.
7. Replace native selects and checkbox-style configuration with listboxes.
8. Use one save model per component: instant-save or one floating dirty bar.
9. Check nested radii using `outer = inner + inset`.
10. Keep modal descriptions purposeful and footer actions compact/right-aligned.
11. Use tables for dense collections and cards for forms or summaries.
12. Use `x-ui.*` components (`docs/ui/README.md`), `x-status-badge`, and
    `x-reicon`.
13. Confirm light and dark accent behavior.
14. Check fixed-nav anchor offsets and responsive stacking.
15. Sweep every sibling route for legacy controls and shells.
16. Run `git diff --check`.
17. Compile Blade views with `./scripts/dev exec php artisan view:cache`.
18. Build assets with `npm run build`.
19. Hard-refresh and inspect the family routes in both themes.

## Component system

The `<x-ui.*>` components and their rules are in `docs/ui/README.md`, with a
table of every component and the old component it replaces.
