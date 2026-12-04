# Fork changes

What this fork adds, removes and changes compared with upstream Coolify
**v4.7.3** (`30335d808`). Keep this file up to date: every change that a user
can see, or that changes how the code is built, gets a line here in the same
commit.

Design rules: `DESIGN.md`. Component system: `docs/ui/README.md`.

## Added

### Features
- **Starred projects.** Projects can be starred, like servers and resources
  (stored per user in the `stars` table, not in the browser). A star toggle is
  on project and server cards and rows.
- **Projects and Servers pages:** search, sort, grid / list view, a Favorites
  island with the starred items above the rest, and a pager.
- **List pages keep their state on browser Back / Forward:** /servers,
  /projects, tags, project environments, environment resources and the
  dashboard sections open in the view (table / grid / map), sort, page, page
  size, search and filters the user left them in (`x-keep-on-back`,
  `resources/js/keep-on-back.js`), not in the view of the first load. A
  `?view=` link (the canvas "List view" link) is removed from the address after
  the server remembered the view, so a reload opens the remembered view. On
  /servers a table column sort (for example Memory) shows in the grid's sort
  button and menu ("Memory: high first"), and the grid sorts by the values its
  cards load (servers without a value last), like the table.
- **Server cards:** the server icon, the name, the status badge (as in the
  table; on a narrow card only its dot and the state word starts the line under
  the name, so the name keeps its distinguishing part) and the star, the badge note, the description (two lines), then one row of tiny CPU,
  memory and disk rings ("◔ 3% CPU") and a tiny two-bar network meter (inbound /
  outbound, log scale) with the total rate as a short value ("▮▮ 6.3K/s Net") from Sentinel; four cards per row, like projects. The
  home page shows no star buttons (star on /projects, /servers and the pages).
  (loaded lazily, refreshed at most every 30 s; while loading the values are
  faint bars, and when no value can come one note says why: "Metrics off", "No
  data yet", "No usage: server unreachable", "No usage: server not validated",
  "No usage: Coolify does not connect"; the table rows say it in one cell over
  the usage columns. The labels always show; a narrow card wraps the row. A card
  and the table row of the same server share their last values, so a view
  switch does not load them again).
- **Server tables (/servers list view, dashboard Servers):** one compact row
  (52px, like Gitbay) per server with its icon, name and a status badge (when
  the name line is too narrow, the badge shows only its dot and the line under
  the name starts with the state word, "Unreachable · …", so the state is
  always text; a click on the badge opens the server; a cut name has its full text as the
  card or row link title and shows in full on keyboard focus)
  (Online, Issue, Unreachable, Unknown, Disabled, Transferred), the badge
  note (a disabled or transferred server says "Coolify does not connect:" and
  the cause, e.g. "unreachable 7+ days"; an Issue server, whose proxy or Sentinel needs work, says why:
  "Proxy not running", "Proxy update available", "Sentinel out of sync"; also
  on the server cards; the /servers and home page summaries count each problem
  badge, "6 unreachable, 3 disabled, 27 with issues"; a row with a note wraps it
  to two lines), the description (else "OS ·
  architecture"), CPU / memory / disk bars, Inbound and Outbound rates, package
  updates ("N security") and an Actions column (star and a settings button that opens the server), with column
  lines. Fits a 1280px window without sideways scroll. Each row loads its
  values when visible and refreshes at most every 30 s; numeric columns sort
  as numbers. Replaces the Resources / Patches / Status columns (the grid view
  and its patch badges stay). Below 640px the rows stack with labels.
- **Show and hide table columns (/servers table view, dashboard Servers):** a
  "Columns" button next to the sort / view controls opens a menu with a
  checkbox per column, so a narrow window can drop columns it does not need
  instead of truncating them. Server and Actions always show and one other
  column stays; a hidden column leaves no gap and the table needs less width
  before it scrolls sideways; the button says "N hidden". A sort by a hidden
  column goes back to the name. Kept per table in the browser (with the widths
  and the sort), so a reload or browser Back keeps it; both /servers tables
  (Favorites and the others) show the same columns. All columns show by default.
- **Server icons:** upload an icon on the server General page (JPG, PNG or
  WebP; the browser crops it to a 256px PNG, so transparent corners and padding
  stay transparent), like project icons. Stored in the instance image storage
  (local or S3) at `server-icons/{uuid}/icon.png` (older icons: `icon.jpg`)
  (`servers.icon_path`, `icon_storage_type`, `icon_s3_storage_id`), served
  only to the team of the server at `/server/{uuid}/icon`, deleted with the
  server. Without an icon the servers glyph shows. Used in the server tables
  and on the server cards; not part of a server transfer.
- **Server usage data:** the cached Sentinel usage (one SSH command, 30 s)
  now also has the 1-minute load average and the network receive / transmit
  rates, and reads the disk over 10 minutes (Sentinel samples it every 5
  minutes, so the 1-minute window often had no disk value). Each complete
  Sentinel push keeps the running / total container count for 5 minutes.
- **Home page (dashboard):** Favorites (starred projects) and Servers (starred
  servers) islands. Invitations and security notices still show. Recent
  activity (deployments and audit log) is hidden on the home page for now.
- **Server General page:** server details and the connection with an SSH key
  picker, at /server/{uuid}/general (usage and system facts are on the Overview;
  cloud servers keep a "Cloud server" section with Power On).
- **Server Overview page:** /server/{uuid} opens an Overview (section
  help texts in info icons), the
  first item of the server menu. A Needs attention list (server unreachable,
  disabled or moved, SSH host key changed, proxy not running / needs a restart /
  update available, Sentinel out of sync, resources not running or unhealthy,
  disk above the alert threshold, failed Docker cleanup, security updates
  waiting / failed patch check / reboot required, host scan failed or critical
  host findings, images with an "Update now" fix), each row with one link to the
  page that fixes it; one "All good" line when nothing is open; a "Set up this
  server" checklist (validate, start the proxy, deploy a first resource) for a
  server that was never validated. Action required (was Needs attention): each item is a notice row with its icon in
  the priority color (red blocking, yellow needs work, blue optional), most urgent
  first; Active / Ignored tabs, ignored items grey with "Unignore":
  "Ignore" moves an item out of the badge count (stored per server in
  server_settings.ignored_attention with who and when), "Restore" brings it back.
  Then Core systems: Host → Docker → Proxy and Monitoring cards in one row
  (two by two when the section is narrower than 75rem), each with the status
  badge of the server cards (Host: Online, "Uptime: …", OS in the hover text; Docker:
  Running, Docker logo, "Engine: … | Compose: …"; Proxy: Healthy / Restart required / Update
  available / Stopped, type; Monitoring: Sentinel; the icon has the status
  color; parts after a down part show "Unknown"), Resource usage (one shared empty state with the reason and a link
  when no value can show; else CPU, memory, disk, load against
  the cores, network, and GPU only on a server with a detected GPU, read with
  nvidia-smi every 30 s) and a Recent activity table: When, Who, What,
  Trigger (Automated / Manual), From (Dashboard, API, MCP, Webhook, Schedule,
  System; with an icon), Who with the user picture (x-ui.avatar; Coolify logo
  for automated rows), in the shared table (resizable columns, rows that open with
  the details slot) with the shared pager and page size (as the
  Resources page). Text changes show as a word diff (removed words red and crossed out,
  added words green), in the row and in full when it opens; short values show
  old → new; a cleanup opens with a disk bar (after, freed); then the other
  details and who / when / how. Sources:
  deployments, Docker cleanups, server audit events.
- **Application icons:** upload an icon in General › Identity, the same field as the server icon
  (shared `x-icon-upload`; `x-server-icon` has a `glyph`). Stored like server icons at
  `application-icons/{uuid}/icon.png` (`applications.icon_path`, `icon_storage_type`, `icon_s3_storage_id`), served
  only to the team at `/project/…/application/{uuid}/icon`, deleted with the application. `resource_logo()` returns
  it before the build logo and the favicon, so it shows in the breadcrumb, the resource lists, the dashboard, the
  canvas and every deployment table.
- **Application Overview and menu:** /project/…/application/{uuid} opens an Overview (General moved to `/general`,
  route name `project.application.configuration` kept; links that open an application go to the Overview, a new
  application still opens General): Action required (`x-server.attention`: not deployed, last deployment failed,
  stopped or restarting, healthcheck fails, security update, no healthcheck, image tag `latest`; Ignore is kept in
  `application_settings.ignored_attention`), "Live runtime": a ring with one part per container (replica) and the running count ("2/3 running";
  "0/1" without containers), beside it Image (or Source), Server, Scaling (rocket icon: "Not enabled · one container
  on Legacy02", "3 replicas on Legacy02" or "3 instances on different servers"; the server is a link) and Domains
  (dotted links, three shown) as the Resource usage rows; then one panel per server (its icon, "2 of 3 running" or
  "No containers on this server…", Primary) with a tile per container (state
  ring, "Replica 1 Running" or "Container Running", its IP on the destination network (`docker inspect`) and "Up 5
  minutes", or "Stopped 3 minutes ago"). Replicas (several containers on one server) and several servers (Scaling)
  do not go together, so the page shows one of the two.
  The containers are read live after the page shows (`loadContainers()`, one `docker ps` per server); a server that
  cannot be read gets a notice, Resource usage (the CPU and memory
  charts of `Shared\Metrics` with `overview`) and Recent deployments (`Server\RecentDeployments` with an
  `application`). `Shared\Metrics` is one "CPU and memory" section with the range and Live in its header. The menu nests like the server menu: Overview,
  Terminal | Configuration, Domains, Variables & Secrets (was Environment Variables; also for databases and services, ⌘K
  still finds "environment"), Storage (Persistent Storage, Files, Backups), Container
  (Healthcheck, Resource Limits, Networks, Swarm) | Deployments (History, Rollback, Previews, Scaling, Webhooks, Git
  Source), Observability (Logs, Metrics, Analytics), Security | Scheduled Tasks, Operations (Clone & Move, Maintenance
  Mode) | Danger Zone. Configuration starts with "Identity" (Name | Description, Icon | Tags, as the server Identity).
  The Tags page is a Tags field in General › Identity (`Tags` component `field`, a
  tag input with the team tags; `/tags` redirects). A Docker image application has no Advanced build options and no
  Manual Git webhooks (also any application without Git), and General calls its section "Image & deploy". The command
  palette also finds the sections of child pages. Settings sections (`x-application.settings-section`) and the
  sections of the New resource pages show their help text as an info tooltip, not as text under the title.
- **Application features (Configuration):** as the Traefik features of the proxy page, Configuration (was General,
  URL `/configuration`, `/general` redirects) has a "Features" section:
  a card for each optional feature that is on, by category, with a settings button, and "Add features" (a dialog with
  categories, search and Can be added / All). Features: Basic authentication (Protection); Pre-deployment and
  Post-deployment command, Auto deploy (Deployment); Build cache, Build arguments in the Dockerfile, Commit in the
  build, Network hosts in the build, Git submodules, Git LFS, Shallow clone, Raw compose deployment, Destination network
  (Build); Custom labels, Docker run options, Container name, Stop and restart, Log drain, GPU access (Container); Gzip
  compression, Strip path prefixes, Certificate resolver (Proxy). One feature per setting: what Coolify turns on by
  default (gzip, build cache, auto deploy, …) and what has a Coolify value (Stop and restart, resolver) is a card from
  the start with a "Default" badge; Remove turns a setting off, "Reset to default" sets a changed value back. The
  Advanced page is gone (`/advanced` redirects to Features): its component
  keeps its settings and draws one dialog (`Advanced::featuresFor()`, event `open-advanced-feature`; its fields save at
  once, Remove sets the defaults, then `advanced-features-changed` updates the cards). The first five replace the
  Authentication part of Access, the Deployment lifecycle part of Build & deploy and the Container section. A
  feature's dialog has its fields as before; Save uses the normal save of the page (`General::saveFeature()` →
  `submit()`), Remove sets the default again (no sign-in, no command, labels by Coolify, no run options), Cancel
  takes back a feature that was only turned on in the form. Not for Docker Compose applications: authentication,
  labels and run options (as before). `General::features()`, partials `features` and `feature-dialogs`.
- **Registry choice (Docker image application):** the Registry card of Configuration › Image & deploy has a select:
  Docker Hub, the registries the server is logged in to (read once after the page shows, `General::loadRegistryLogins()`
  → `DockerRegistryLogins::forServer()`: names and users only) and the registry of the image now. A choice puts its
  host in front of the image name (or removes it for Docker Hub) in the browser; Save as usual. The card says
  "Logged in as …", "Added on this server (no login needed)", "Public images only" or "Not logged in: private images
  fail", with a link to the server's Docker › Registries.
- **Application networks:** Container › Networks lists the Docker networks of the container (the destination network,
  then the added ones) and the other networks of the server (`Server::dockerNetworks()`, shared with Docker ›
  Destinations) with Add. Added networks are kept in `application_settings.docker_networks`; the running containers
  join or leave at once (`docker network connect` / `disconnect`, main and scaling servers) and each deployment joins
  them as external networks in the generated compose file (`ApplicationDeploymentJob`; a network that does not exist
  on the server is skipped with a log line). Not for Docker Compose applications (their compose file has the
  networks) or Swarm.
- **Application Access as a traffic path:** The internet → This application ←
  Other containers, with the ports, published ports and network aliases edited
  inline (replaces the "Edit networking" modal).
- **Application Build & deploy as flows:** Source → Build → Run, Container
  image, and Deployment lifecycle (Before → Deploy → After).
- **Container section:** "What the container gets" explains each Docker run
  option live as you type (supported, skipped, risky).
- **Domains page:** a header island, one island per service with a domains
  table (protocol, domain, DNS, redirects, port, indexing, actions) and a
  Suggestions island.
- **Icon style option (Outline / Duotone)** in Profile > Appearance, stored in
  the browser like the other appearance settings. Default: Outline.

- **Deployment page** (`deployment/show`, `App\Support\DeploymentSteps`, `resources/css/ui/deployment.css`): the title
  block is "← All deployments", then the state mark (a ring with a pie, as the steps) and the commit message or
  "Deployment #N" (bold, two lines at most); the facts (Status, Started, Took, Trigger, Image or Commit, Server) sit
  on the right; no Redeploy button and no older / newer arrows. **Timing** (own section): every step on one time axis
  with its estimate (the median of the step in the last 5 deployments of the application, cached a day per
  deployment) as a dashed box, this deployment as a bar and the part over the estimate in orange, the difference as
  a badge, the summary "4.7s of 5.7s estimated · 1s faster", and markers under the chart (green Finished, red
  Stopped, Expected end, Estimate; two close markers share one tag). Times are exact: `decode_remote_command_output`
  keeps each line's time in ms (`at`), shown as 850ms / 2.5s / 1m 5.5s. **Logs** (own section, controls as Proxy ›
  Logs: search pill, follow, Display options with View Steps / Raw logs, Timestamps, Debug logs, and Actions): a row
  per step in GitHub Actions style (state ring, name, time, dotted lines, the other rows fade on hover); an open step
  is a code panel with line numbers and syntax colors (`DeploymentSteps::highlight`, commands as shell), error lines
  tinted only in the failed step. The steps: Set up the builder, Start the helper container, Get code / Pull image,
  Prepare the build, Build image, Push image, Scan image (Skipped when the log says so), Pre-deployment command,
  Start the new container, Health check, Switch traffic to the new container (the deploy job logs "Switching traffic
  to the new container."; the scan logs "Scanning the image for vulnerabilities."), Remove the old version,
  Post-deployment command, Clean up.
- **Deployment history** (`deployment/index`): a framed table in a padded section (pager in its footer): Deployment
  (number, title, a green Live tag after it), Status, Commit (or Image tag), Trigger, Server, Took, Started.
- **Live Timing** (`resources/js/deployment-playhead.js`, `App\Events\DeploymentProgressed`): while a deployment runs,
  the playhead, the running bar and the expected end move every frame. Each step start and each status change is pushed
  at once over Reverb on the private channel `deployment.{uuid}` (users who may view the application); the page keeps
  every step start it learned and never moves back, eases corrections, and keeps its scale when the run ends. The
  deployment writes a hidden end mark ("Deployment status changed to …") with an exact time, so the timeline does not
  change after the end; the timing uses every line, so Debug logs does not change it. A step that has not started has
  no bar, only its estimate box.
- **Health check and Resource limits are features** of the Configuration page (Container group, `Advanced`): their
  dialogs reuse `Shared\HealthChecks` and `Shared\ResourceLimits` with `dialog` (the fields only, each saves at
  once); adding the health check turns it on, Remove turns it off or sets no limits. The app menu has no Healthcheck
  and Resource Limits pages: `/healthcheck` and `/resource-limits` redirect to Configuration and open the feature when
  it is on, else the Add features list (an opened link changes nothing). The database pages are unchanged.
- **Deployment failure box** (`App\Support\DeploymentFailure`): a failed deployment explains the error of the failed
  step in plain words (title, hint) with the actions that fit: Show in log, Deploy latest commit, Try again, Open Git
  source, Open server or Open health check. A failed or cancelled run still lists every step; the steps after the
  failure show "Not run" without a bar or estimate.
- **Rollback page**: two sections, Configuration (how many older versions to keep, saved on change) and History (the
  kept images joined to their deployments, newest first, with a two-step "Roll back" → "Run this version").
- **Previews page**: Configuration (Preview deployments, Who can deploy, the preview address with an example and a
  reset), then the previews in the shared table (status, address, last deploy, a menu with Open, Deployments, Runtime
  logs, Redeploy, Stop, Delete; a row opens its domains and the Docker tag). Docker image apps deploy a preview from a
  dialog. The address field keeps the stored template (`{{pr_id}}`, `{{domain}}`).
- **Replicas** (`application_settings.replicas`, `replica_balancer`, `App\Support\ReplicaBalancer`): an application can
  run 2 to 20 containers on its server. A deploy starts them all in the rolling update (`<name>-rN-<time>`), checks the
  health of every one ("3 of 3 healthy") and removes them all when the check fails. The proxy shares the requests:
  Round robin, Least busy, Same visitor same container or Fastest, an optional sticky cookie (Session, 1 hour, 1 day, 30
  days) and taking out a container after failed requests, written as Traefik labels (`loadbalancer.strategy`,
  `sticky.cookie.*`, `passivehealthcheck.*`) or Caddy labels (`lb_policy`, `max_fails`, `fail_duration`). Replicas
  are not possible with several servers, host port mappings, a consistent container name, a custom IP, Docker Compose
  or Swarm. A change shows "Changes pending".
- **Scaling page** (`Shared\Destination`): a switch One container / Replicas / Several servers. Replicas has its
  configuration (containers and load balancer, saved with the unsaved bar); Several servers has the servers in the
  shared table (Open server, Deploy to this server, Make primary, Stop on this server, Remove) and an Add server dialog
  with search, in place of the long list. Switching away from several servers asks to remove the servers first.
- **Webhooks page**: Git webhooks as one card per source (GitHub, GitLab, Bitbucket, Gitea logos) with two rows, URL and
  Secret (Generate or Regenerate). The deploy webhook is one line: POST and the URL, with API tokens and Documentation.
- **Git source page**: Git source (or Deploy key) first, with the real provider logos; then "Repository and branch" in
  one row; SSH host keys in one-line rows with a Published tag; the deploy key is one list.
- **Scheduled tasks** (`App\Support\CronText`): the tasks in the shared table with Task, State (Active or Disabled),
  Schedule in words ("Every Monday at 09:00", the cron on hover), Container, Command, Next run ("in 30 min") and Last
  run (it opens that run), with a menu (Run now, Run history, Edit, Activate or Disable, Delete). Add and edit are plain
  dialogs with the fields (State and "Run the command" are lists, no checkbox) and Cancel / Save.
- **Run history**: the sidebar item Scheduled Tasks has Tasks and Run history (services: a Run history item). Run history
  (`/scheduled-tasks/runs`, `ScheduledTask\Runs`) lists every run newest first with a task filter and a pager; a run
  (`/scheduled-tasks/runs/{run_uuid}`, `ScheduledTask\Run`) has the header of the deployment page (status, started,
  took, schedule, container) and the output with Download, shown only to users who can change the resource.

### Component system
- **`<x-ui.*>` Blade components**, ported from the private web library and
  Gitbay (Svelte 5) to Blade + Alpine + Livewire:
  - Foundations: button, icon, badge, status dot, avatar, kbd, tooltip,
    skeleton, progress, empty, notice, toast, clipboard, time, and the shared
    `--ui-*` tokens.
  - Forms: field, input, textarea, select, checkbox, radio group, switch,
    segmented, number, slider, tag input, date picker, color, file upload,
    form layout.
  - Overlays and navigation: dialog, side sheet, confirm, popover, menu,
    command palette, tabs, disclosure, pager, section, card, rows.
  - Data: table, stat (a tile can be a link: `href`), gauge, ring, chart,
    sparkline, heatmap, logs, code, diff, markdown.
- **Duotone icons:** `x-reicon` / `x-ui.icon` can render the web library's
  duotone glyphs (90 names, generated by `scripts/build-duotone-icons.py`
  into `resources/icons/duotone.php`; `atom`, `share-circle` and `pen` are new).
- **Action required items with a button, table checkboxes:** an item of `x-server.attention` can have a button
  (`click`: an Alpine expression) instead of a link, for a fix on the same page (Reboot server, Check now). A checkbox in
  `x-ui.table` sits on the middle line of the row (settings forms gave its `<label>` a bottom margin).
- **Label of a field group in settings forms:** `<x-ui.field group>` renders its label as a `<span>`; it now has the
  look of a field label there (13px, medium, subtle), as a `<label>`.
- **Dropdown buttons open on hover:** `<x-ui.menu hover>` opens on hover as
  well as on click and keyboard (touch: click). Used by the split-action caret
  (Deploy etc.), the heading Links menus, "New …" / "Add …" menus, Export /
  SBOM and Actions menus. Catalog demo in `/ui` (Overlays). Menus and popovers
  now sit under their trigger (the panel measured an empty wrapper and opened
  in the corner) and keyboard opening moves the focus into the menu.
- **Column lines and a usage meter:** `x-ui.table lines` draws Gitbay's
  column lines; `x-ui.meter` is a thin usage bar with the ring tones and the
  value. A cell whose `data-sort` changes sorts its table again, and stacked
  rows no longer keep a table's `min-width`.
- **Resizable, client-sorted tables** (`x-ui.table`, from the Gitbay table):
  drag a header edge to resize a column (← → when focused, double-click
  resets); headers with a `column` sort instantly in the browser (number,
  date and natural text order, empty last). Widths and sort are kept per table
  in localStorage and survive Livewire refreshes (`wire:poll`). Used on the
  dashboard Favorites and Servers tables, the Projects and Servers pages and
  the environment resource list (these sort their client-paged data through
  `model="sortBy"`, now in natural order: "web-2" before "web-10"); every
  `x-ui.table` with a grid template or a real `<table>` gets the resize edges.
- **Column visibility for any `x-ui.table` with `persist`:**
  `<x-ui.table.columns table="<persist>" />` (a Columns menu, `x-ui.menu` with
  a checkbox per header), `x-ui.table.th :hideable="false"`, and
  `x-ui.table.cell span="…"` for a note over several columns. The hidden
  columns are kept with the widths and sort (`coolify.table.<persist>`); a
  show or hide drops resized widths, so every column takes its default width
  again; tables with the same key share resized widths at once;
  `tableDefaultHidden()` in `resources/js/ui/data.js` is the hook for defaults
  by window width (none yet). `docs/ui/data.md#column-visibility`.
- **Row links keep the controls usable:** `x-ui.table.row link` (also
  `x-bind:link` / `x-bind:link-label` for rows in a `<template x-for>`)
  puts the link under the cells; buttons, links, inputs, labels and
  `[data-row-ignore]` sit above it, so a click or Enter on them never opens
  the row. Fixes the star on the /servers list rows, which opened the server
  (the row was a link around the star).
- **Proxy pages (Traefik), after the private nginx dashboard n4-supervisor:** the Proxy menu opens an **Overview**
  (`App\Support\ProxyOverview`): Action required (not for a stopped app: it is often stopped on purpose; Routes shows it
  as Not running); Resource usage as the server Overview's (`App\Support\ProxyUsage`): Display
  options (`x-server-usage-display` with `lines`, `rows` and a `scope`, so the proxy keeps its own choice) and "View
  requests" in the header; the coolify-proxy container's CPU (as a share of all cores; hover "0.01 of 2 cores") and
  memory from Sentinel's container history (a scale that follows the data: `uiAreaChart` `yMax` may be a function), and
  rows: Connections (established, against the descriptor limit), Backend health, and the share of 2xx, 3xx, 4xx and 5xx
  answers in the last 15 minutes, colored by meaning (2xx green unless 4xx or 5xx are high, 3xx blue, 4xx and 5xx grey,
  then amber and red above their thresholds; new ring tones `info` and `neutral`); hover amounts in proper units (millicores under one core, MB under 1 GB; also on the server Overview); the chart is `wire:ignore` and keeps
  its last line colors, so a Livewire update around it never turns it grey; (a route that Traefik refuses, an app that does not run, an HTTPS domain
  without a certificate, a certificate that expires within 14 days; Ignore as on the server Overview) and Routes, one row
  per domain (and path) with its resource, target container, HTTPS state and a Status badge; a row opens the rule,
  routers, entry points, middlewares, service, container state, certificate and Traefik's error. The routes come from the
  container labels and the dynamic files over SSH (`GetTraefikRoutes`); the Traefik API only adds refused routes and target
  health where it answers (development: production has `--api.insecure=false` and publishes 8080, so the page never asks
  to turn the API on). **TLS Certificates** redone: Action required (certificates only), a table (Certificate with
  Wildcard / Standalone, Used by, Days left as an `x-ui.meter` with `tone` and `text` (as n4-supervisor: the days left
  against 90 days, red under 7, amber under 14), Expires, Status, Actions) whose rows open names, issuer (Self-signed for
  self-signed ones), valid from–to, resolver and the domains that use it. Actions: Renew (Traefik has no renew command:
  `renewTraefikCertificate` saves acme.json as a backup, removes the certificate and restarts the proxy, so Traefik
  requests a new one at the next request; off when no route uses the domain) and Delete, as icon buttons with a
  confirmation. acme.json backups: Path (the full path in a copy pill), Created, Size, and Restore as an icon button
  (the Delete of a backup is gone from the page; Coolify keeps the newest 10). The header: the search pill, Show as an icon filter
  button (one choice, its tooltip says which) and an Actions hover menu as the CA certificate page (Refresh; Delete
  unused in red, through its confirmation). Routes (Overview) and Errors have the same: Show / Level as an icon
  filter button (no "all" option: "Show all" clears it) and an Actions menu (Routes: Refresh, View requests, Open config
  files; Errors: Refresh, Open proxy logs, View requests). `x-ui.menu size="sm"`: a header menu with 12.5px items in
  28px rows, as the header selects and filters. `TraefikAcmeService` also returns issuer,
  self_signed and issued_at. **Requests**, as n4-supervisor's (`App\Support\ProxyLog`), with a Summary above it: All
  requests and 2xx / 3xx / 4xx / 5xx with count and share, as the Vulnerabilities tiles (a tile shows only that class in
  the list, again: all; the Hosts, Method and search filters apply). The access log (Common Log Format from the container
  output, JSON from `access.log` when Traffic Analytics is on), newest first, 10 rows a page: Time, Host, Path (method
  tag), Status badge, Duration, Sent, Received, Client IP, Country; search (IP, path or hostname), a Hosts filter, a
  Status and Method filter (the Hosts one with a search), the time span as a dropdown (last hour, 24 hours, 7 days) and
  Live / Paused apart (page 1 every 5 s while the tab is
  visible); a row opens a side sheet with the timing (`x-ui.waterfall`, a port of the library's Waterfall) and every
  field with copy buttons. `x-table.filter` takes an `icon`, a `title`, a panel `width` and `square` (an icon button
  with the title or the chosen filters as tooltip, as the library's FilterMenu). `x-table.search pill`: the library's
  search pill (Input variant="pill"): an icon button that opens into a field on a click, stays open with text, Esc or ×
  clears it (`.ui-search-pill` in data.css). The proxy pages use both in the section header (Requests; Routes,
  Certificates and Error log moved their search and Show / Level select from a toolbar into the header). All other
  lists now use the same header controls: a band or toolbar under a section header moved into its `actions` slot
  (search pill, square filters, sm selects and menus, sm buttons): app Deployment history (and the embedded one),
  All findings and Packages and SBOM (Vulnerabilities), server Vulnerabilities and Available updates, server Images
  and Resources, destination and storage Resources, shared variables, team Members, Audit log and Instance users, and
  the Terminal target list. A list row without a section header keeps its place, with a pill search right-aligned
  next to its other controls: Servers, Tags, app Backups, preview Domains, the Security page (`/vulnerabilities`),
  app Environment variables, the Sources / Destinations / Storage lists and the shared variable lists. The image picker
  and the segmented controls (Fix state, By package / By CVE) stay in a band, because they are too wide for a header.
  Section headers: the title block takes the free width (at least 18rem) and its description wraps inside it, so the
  actions stay on the title row (the Images header no longer wraps at 1280px); a flush body (a full-width table) starts
  right at the header divider, without the 16px gap (Audit log, Instance users, Members, Resources), except a flush body
  that holds only an empty state.
  `x-table.sort square`: an icon button with "Sort" as its tooltip and compact rows; `x-image-scan.export-menu
  size="sm"` also makes its menu compact; the DNS menu of the Domains header is sm. `x-ui.select size="sm"`: a select in a section header that looks like the sm buttons beside it (edge, fill, sheen, shadow, hover; 26px, 12px medium text), its list in 12.5px rows of 28px as the header filters, as wide as
  its value); the proxy headers use it for the time span, Show and Level. A request row opens its sheet at once (a
  skeleton until the fields arrive) and reuses the last read of the log (`ProxyLog::read(..., reuse: true)`, kept 10
  minutes), so it needs no new SSH call: about 0.3 s instead of 2 s. The host is the one each request asked for
  (`RequestHost` of the JSON access log); "Turn on access log" / "Switch to JSON" sets `--accesslog=true` and
  `--accesslog.format=json` in the proxy configuration (restart needed). Status: the tag badge with a dot. The section
  text is an info tooltip. A list panel that holds its own scrolling list (`x-table.filter`) shows the "more items"
  chevron on that list only, not a second one under its footer (`overlays.css`). **Errors**: Traefik's own warnings and
  errors grouped by kind (Certificate, Configuration, Refused, Timed out, Does not resolve, TLS, Docker) with what each
  means, and the error log a page at a time, its rows opening below themselves as Recent activity (message, what it
  means, the fields, time and kind). **Metrics** (Proxy › Metrics, `App\Support\ProxyMetrics`): charts of the Traefik process with a time
  range (an sm select in the header): the last 15 minutes, live as the charts of n4-supervisor's Nginx page (a sample
  every 5 s while the page is open, the Live / Paused button beside it, kept in the cache, so a second viewer shares
  them), or the last
  hour, 6 hours or 24 hours from the history: `SampleProxyMetricsJob`, dispatched each minute by `ServerManagerJob` for a
  functional server with a running Traefik proxy, takes a sample a minute and keeps 24 hours (no overlap per server). One `docker exec` reads the CPU time and memory of the
  process (/proc/1), the bytes of the container's networks (/proc/net/dev) and Traefik's Prometheus metrics. Sections:
  Process (CPU as a share of all cores, memory), Network (traffic in and out a second, open connections) and Go runtime
  (goroutines and threads, heap in use, garbage collections a minute). The runtime metrics are off by default: "Turn
  on runtime metrics" (`EnableTraefikMetrics`) adds `--entrypoints.metrics.address=127.0.0.1:8082`,
  `--metrics.prometheus=true` and `--metrics.prometheus.entrypoint=metrics` (a private entry point, never the
  published :8080; restart needed). Charts: `proxyMetricChart` in `resources/js/proxy-metrics.js` (round axis steps of
  1, 2, 4, 8 × 10^n, byte axes in one unit, the whole chosen range on the axis: `uiAreaChart` option `fullRange`); the hover and the legend show CPU in millicores of the server's cores and
  memory against the server's memory ("102 MB of 3.8 GB"), as the Overview chart. **Config Files** (it also replaces
  the Dynamic Configurations page: its sidebar item is gone and `/proxy/dynamic` opens the Dynamic configuration
  section): **Static configuration**, Traefik's docker-compose.yml in the file view of the browser (its header with the
  full path, and CodeLines; `x-ui.files :tree="false"`: no tree, no tabs, no other file opens) with "Edit on Configuration";
  **Dynamic configuration**, the files of dynamic/ in the file browser (rooted at `…/proxy/dynamic`; Coolify's own files
  have a Managed tag, the others Edit and Delete in the file header: `x-ui.files` `file-actions`, a window event
  `ui-files-action`), an Actions menu with Add file and Refresh, the editor (`NewDynamicConfiguration`) in one dialog for
  add and edit, and a delete confirmation (Coolify saves a version first). Members get no file contents (Coolify does
  not read them for members). `ProxyConfigFiles::read` keeps the limits of the old page: 100 dynamic files, 256 KB a
  file, 5 MB in all. The browser: the proxy files in `x-ui.files`, a port of FileEditor of the web library in its
  read-only mode as n4-supervisor's running config (TreePane with file count and a right-click menu Open / Copy path,
  FileTree, FileTabs, FileView with CodeLines: line-number gutter, very light indent guides (the line color at 60 %), yaml colors; FolderView with the
  table and README; material-icon-theme 5.39.0 icons, a 31-icon subset with its MIT license in
  `public/vendor/material-icon-theme`, looked up by `App\Support\FileIcons`), and **Config versions** (`proxy_config_versions`, files encrypted, the newest 50 per server): a version
  after each save of docker-compose.yml or a dynamic file, and for a change on the server found when the page opens
  ("Outside Coolify"). As n4-supervisor's Config versions (above the files): Version (Active tag on the newest), Change,
  By, When, Result (`Applied`, or `Rolled back` when a later rollback went back past it: column `result`); a row opens a
  dialog (`vN · summary`, result · by · time) with the diff against the version before (`x-ui.diff`, from
  `ProxyConfigFiles::patch`), Close and "Roll back to vN" with an `x-ui.confirm` (`RollbackProxyConfiguration`: writes
  the files back, removes dynamic files added since except Coolify's own, saves a new version, marks the versions
  between `rolled_back`). Members see the versions without file contents. `x-ui.diff` is now a port of the web library's DiffView
  (`App\Support\DiffPatch` ports its `patch.ts`): "N files changed", +N −M and a Unified / Split switch; per file a
  header band with chevron, file icon, path, status tag, +N −M and Copy path; old and new numbers in tinted cells, yaml
  and env colors (`CodeHighlight::languageFor`), changed words marked, blue hunk rows, "Load diff" over 400 lines. Its
  table is shielded from Coolify's global table rules (row dividers, hover, a bold first cell). New icon `pause` (Pause of the web library).
  **Config versions** moved to the end of the left column of Proxy › Configuration (`Server\Proxy\ConfigVersions`, Traefik and
  Caddy; the files are read after the page loads, `ProxyConfigFiles::current`). In Config Files, `x-ui.files` shows 20 lines
  at a time (a number in the file header, 5 to 200, kept in the browser; `:lines="false"` turns it off), and the manual
  docker-compose.yml is edited in the same file view (`editable model="staticFile"`, colors from
  `resources/js/ui/code-highlight.js`) instead of Monaco. `CodeHighlight` colors Caddyfiles (`Caddyfile`, `*.caddyfile`, `*.caddy`), and HTML, and `coolify.caddy` and `default_redirect_*.caddy` count as Managed.
  **Icons**: Duotone is the first icon style (Appearance can still choose Outline). Icons use the normal duotone glyph, also at
  14px, where they show at 16px; icons at 12px and smaller stay outline. Log views have a Sort group in Display options, and Lines to load is an All / Limit switch (limit 100 first).
  **Buttons** show their label as written (sentence case): `.button` no longer has `text-transform: capitalize`.
  **Analytics**: Observability › Analytics (and the global Analytics, same component) starts with "Traffic": the resource,
  time range and Live in its header, five number cards with sparklines and the requests chart; then "Details" with tabs
  Pages / Visitors / Responses / Bots that show only the breakdowns with data (`traffic/_breakdown-block`), with status
  classes and devices as tables too (raw values folded into one row per label); the settings come first as "Collection": a circuit Access log → Hourly totals (days) → Daily totals → Visitors (IP mode, location
  switch), the rare ones in a More settings dialog, and Turn off.
  **Metrics**: Observability › Metrics starts with a circuit as Automation: Sentinel (switch) → Collect (every N s) → Keep
  history (N days) → Report to Coolify (every N s), dropdowns that save at once (`Charts::saveSetting`). The time range and
  Live are in the header of "CPU and memory".
  **Cleanup**: Docker › Cleanup has an info tooltip instead of text and no filler row; Recent executions is the shared
  table (When, Status, Trigger, Disk usage before → after, Took) whose rows open the result and a table of the steps
  (plain name, result such as "3 removed · 12MB freed"; a step opens its command with shell colors and its output).
  `CodeHighlight` colors shell commands (`language="shell"`).
  The page has "Action required" (disk almost full and last cleanup failed from the server Overview, and a stalled
  schedule; Ignore as on the Overview), Run cleanup in the top bar, and the section "Automatic cleanup". Circuits (Automation,
  Cleanup) sit in a card as the Scanner circuit (`.uc-wrap.uc-card`).
  The settings are a circuit as Security › Automation: Docker → Clean up (schedule and "Any disk usage" / "Disk over N%"
  dropdowns on the node; Custom shows a cron field with Save) → branches, each "Delete …": unused Docker data (no
  switch), volumes of stopped containers (switch; turning it on asks first), unused networks, old app images.
  **Registries**: on the server page the section is "Registries" (`single`) with the help text in its tooltip, "Log in"
  instead of "New" ("Add registry"), tag badges for the login status and no code font;
  Docker Hub is a table row ("Not logged in", its users) instead of a sentence under the table; a row
  opens a table of the resources that use the registry; with the image of each resource. A registry
  without login is added with an empty username and password (`DockerRegistryLogins::addWithoutLogin` writes an empty
  `auths` entry) and shows "No login needed". Every plain Refresh button in the app is an
  icon-only button (duotone, spins while it loads); its text is the tooltip.
  **Images**: Docker › Images has the look of Containers and Volumes (info tooltip, tag badges, icon Refresh, duotone
  search and trash) and rows that open: platform, size, created, full image ID and digests with copy, a table of the
  containers that use the image with their status, and the labels (`DockerImages::imageDetails`).
  **Destinations**: Docker › Destinations reads the Docker networks itself (no Scan button): a Destinations table (Type, Driver,
  Resources, Containers, Subnet, open; a "Missing" tag when Docker has no such network) and "Other destinations" (the other Docker networks) with Add; rows open the network
  details (ID, driver, gateway, created, options, a table of the connected containers with their IP). Its "Add destination" dialog has no server choice: it creates the destination on that server.
  **Volumes**: Docker › Volumes (`Server\Volumes`) lists every Docker volume with Type (Managed by Coolify / Anonymous /
  Unmanaged), the Coolify resource that keeps its data there, the containers that mount it, its size, and row details
  (driver, location, mounts, labels); an unused volume that no resource owns can be deleted. "Backup limits" (field "Volume backup compression CPU") sits above it. A dialog panel no longer gets
  the section title rule (`.application-settings-section:not(.ui-dialog-panel)`), which squeezed confirm dialog headers.
  **Containers**: Docker › Containers (`Server\Containers`, `ContainersCanvas`) lists all Docker containers as list and canvas, with
  a Type column (Managed by Coolify / Unmanaged). Server › Resources and its canvas show only what Coolify manages.
  **Base domains**: Server › Deployments has "Base domain" (was Wildcard domain) as tag input with up to 10 domains, kept comma
  separated in `wildcard_domain`; a new resource gets a subdomain on every one (`generateDomainList`, `withEveryBaseDomain`), and the first is the main address
  (`generateUrl`, for example in `SERVICE_URL_*`).
  **Pages** moved from Proxy › Routing to Traefik features on Proxy › Configuration: Error page, Bad gateway page, Gateway
  timeout page and Maintenance page, each added with its own dialog (the editable `x-ui.files`; saved by
  `SaveProxyErrorPages`, in `proxy_error_page` and `servers.proxy_error_pages`; Add stores the text as it is, also when it equals
  Coolify's page, empty text is refused, and Remove goes back to Coolify's page). The Error page and Maintenance page
  dialogs also edit the response headers of the page (`proxy.page_headers`, first value of the Maintenance page:
  `Retry-After: 300`), which Traefik adds on the route of that page; a 502 or 504 page has no route of its own, so no headers. The Maintenance page is the template for a resource without a page of its own. A custom 502 or 504 adds the
  `coolify-gateway-pages` errors middleware to the entry points of a managed Traefik (restart needed); with a manual
  docker-compose.yml those two cannot be added, the other two still work. Caddy has the error and maintenance pages in a
  section of Config Files (`Server\Proxy\ErrorPage`). The file view has a fixed height with the tree (as n4), a "Read only · Managed by
  Coolify" tag, duotone icons, html, css and js file icons, and CSS and JavaScript colors inside HTML.
  **Proxy messages** moved from Proxy › Errors to Proxy › Overview (`Server\Proxy\Messages`, the log is read after the page
  has loaded); Proxy › Errors is now the Error log with the time span and Actions in its header.
- **Component catalog** at `/ui` (local dev only) with every component in its
  states.
- **Component docs** in `docs/ui/` (props, slots, states, old → new mapping).

- **Servers Map view (experiment, branch exp/servers-map):** a Map button on
  /servers shows the servers with a location (server_metadata.location: lat,
  lng, label) as pins on a world map (Natural Earth 1:110m via world-atlas@2.0.2,
  a static SVG), arcs from the Coolify host and the countries with a server, both
  in the server status color (green online, amber warning, red unreachable),
  and a card on hover. Locations are set by hand for now (no IP lookup).

## Removed
- **Floating navigation style** (Appearance setting, dotted backdrop).
- **"Style" setting (3D tiles / Flat)** for the sidebar: the sidebar is always
  flat rows.
- **3D look:** the 2px bottom edge, lift on hover and press on click on buttons
  and icon tiles; the 1px hover lift on cards.
- **Purple sidebar:** the brand wash, lavender text and edges in the default
  dark theme.
- **"Edit networking" modal** on applications (now inline in Access).
- **Row "⋯" menu on domains** (now Check DNS, Settings and Delete icons).
- **Unused CSS:** about 276 lines of rules that no view, script or component
  used.

## Changed

- **Server › Deployments** has "Recent deployments": the deployments on this server, newest first, in `x-ui.table` with a
  pager (`Server\RecentDeployments`). **Proxy › Routing** has a Type column (Docker label, Config file, Custom) and shows
  targets in the normal table font.

- **Logs: one new log viewer everywhere** (`x-ui.logs`, `resources/js/log-format.js`, `resources/js/runtime-logs.js`):
  proxy, Sentinel, database, service and application logs and the server transfer log share it. Three views, remembered
  in the browser: Coolify (the Recent activity table: When, Level, Message; a row opens to the message, all fields and the
  raw line), Plain text (the raw lines) and JSON (coloured, other lines as time, level and message). Log text has syntax
  colours; Info is blue and Debug purple. It reads Traefik, Caddy, pino, MongoDB, logfmt, PostgreSQL, MySQL, ClickHouse,
  nginx and Redis lines. One row of small controls: search, Refresh, Level, time range (15 minutes by default, an allow-list
  for `docker logs --since`) with Live / Paused as Proxy Metrics, Display options and Actions; Proxy and Sentinel
  logs have them in the section header. The table sorts by When (newest first), Level or Message and has the shared
  pager (25, 50 or 100 rows). Proxy Errors and Proxy messages use the same order and show Refresh as a button. Menu item icons are duotone. The deployment log keeps its own view.
- **One chart and one table everywhere:** ApexCharts is gone (`public/js/apexcharts.js`, `x-ui.chart`, its global helpers
  and CSS). Server › Metrics, resource Metrics, the fleet Metrics page and the Requests chart of Analytics use
  `x-ui.area-chart` through `metricChart()` (`resources/js/metric-charts.js`, fed by the `refreshChartData-…` events); the
  KPI sparklines use `x-ui.chart.sparkline live` (`uiSparkline()`), requests by device the share bar of the status
  codes. The hover of the area chart shows the date on long ranges and follows the "Chart times" option. The hand-made
  grids moved to `x-ui.table`: team members, volume backups, tags, application and preview domains, environment
  variables, shared variables, persistent storage, and the Analytics lists (hosts, applications, paths, breakdowns, with
  the shared pager). The country and city lists beside the globe stay lists.
  Every table now has the look of Recent activity on the server Overview: a framed `x-ui.table` inside a padded section
  (no more `flush` with `:framed="false"`), the pager in the table footer. Expandable Failure history has its chevron in
  the left gutter of the first column and its details from the second column.

- **Shared UI:** `x-ui.type-switch` (a choice between types as the Connection type of a server: the chosen type in a
  spotlight card, the others on a "Switch to" board; docs/ui/forms.md). `x-ui.dialog` has a slot `nav`: a sidebar of
  sections at the left of a big form, with `x-ui.dialog.nav-item` (the items of the main sidebar); the panel keeps one
  height (docs/ui/overlays.md "Dialog with a sidebar").
- **Proxy › Routing (new page, `server.proxy.routing`, `Livewire\Server\Proxy\Routing`):** everything about routes in
  one place, so nobody has to write a dynamic configuration file for a route.
  **Routing behavior** is first (moved from Proxy › Configuration: the same `Livewire\Server\Proxy` component with
  `part="routing"`): one row with "Labels of a resource" (for Traefik and Caddy / the active proxy only),
  "Certificate resolver" (a choice of the resolvers of Proxy › Configuration, or None; typed while docker-compose.yml
  is managed manually) and "A request without a route" (an error page with 503 / a redirect to a URL / the plain
  answer of the proxy; `saveUnknown`), then the Redirect URL or a link to the Error page section of Config Files.
  **Routes**: the table of every hostname that Traefik routes (moved from Proxy › Overview, which keeps Action
  required and Resource usage): the routes that Coolify makes for resources and the **custom routes**
  (`App\Support\TraefikRoutes`), with the Show filter "By Coolify" / "Custom routes"; a custom row has Turn off / on,
  Change and Delete. "Add route" and "Change" open the form of a route (`Livewire\Server\Proxy\RouteEditor`, event
  `route-editor-open`): a **dialog with a sidebar** (new shared slot `nav` of `x-ui.dialog` with
  `x-ui.dialog.nav-item`, the items of the main sidebar, duotone icons). Fields keep their label above, as on every
  page; groups in a section have a dashed line between them. "Add route" asks for the kind first (Send to a service /
  Redirect / TCP port / UDP port; the Show filter has "TCP and UDP"). The sections follow what a person wants to do and
  hide when they do not fit:
  **Route** (cards: Send to a service / Redirect / TCP or UDP port; hostname, protocol HTTPS / Both / HTTP only,
  addresses with "Check target" (`CheckTraefikTargets`: an HTTP request, or a TCP connection with nc, from inside the
  proxy container), redirect URL and kind, a path and what the address gets; for TCP/UDP: protocol, port, encryption
  Plain / TLS by Traefik / Passed through, hostname (SNI), addresses as host:port), **Domains** (other hostnames,
  www, certificate resolver, one certificate for all subdomains), **Paths** (path rules, a prefix), **Protection**
  (cards: Everyone / Password / Login service (forward auth); only from these addresses; rate limit with quick
  values as a segmented control with Custom; at the same time), **Load balancer** (only with more than one address:
  cards for the algorithm of Traefik: Round robin `wrr`, Least busy `p2c`, Same visitor, same address `hrw`, Fastest
  `leasttime`; a weight for each address with a bar of its share; sticky sessions with how long the cookie lasts; take
  out an address after failed requests = `passiveHealthCheck`; a TCP route gets its weights through a `weighted`
  service), **Reliability** (health check, fallback address
  = a failover service, retries, pause when many requests fail = circuit breaker), **Limits** (largest upload and wait
  for an answer and wait for a connection as segmented controls with Custom, uploads streamed or read first),
  **Headers** (compression
  and security headers, or "On for every request" when Proxy › Configuration does it already; CORS; your own
  headers), **Advanced** (Host header, the certificate, name and protocol of an https address, priority, TLS options,
  one more rule condition, your own middlewares, entry points), **Flow preview** (the route drawn as the Route check
  of a server: visitors at the top, a gate for each thing that Traefik does on the way; with path rules the wire forks
  into one branch for each rule and one for every other path; the load balancer and the share of each address at the
  bottom; live from the form) and **Configuration** (the YAML that Coolify writes, from the form as it is now,
  read-only). Behind Cloudflare or your own load balancer (Proxy › Configuration) the allowed
  addresses and the rate limit read the visitor from X-Forwarded-For (`ipStrategy.excludedIPs`); the routes file
  follows a change there. **TCP and UDP routes**: a port that the proxy does not have yet is added to Proxy ›
  Configuration (`tcp-<port>` / `udp-<port>`, managed file only) and opens after a restart; the row shows "Restart
  required" until the running proxy has the entry point (`GetTraefikRoutes` reads its start arguments). A TCP route
  with TLS and a hostname can share the HTTPS port. Custom routes are stored in the proxy JSON (`traefik_routes`) and
  written to one dynamic file that Coolify owns (`dynamic/coolify-routes.yaml`, `ApplyTraefikRoutes`), so Traefik
  uses a change at once. A hostname (and path), or a port, has one route: the one of a resource or of another route is
  refused. A redirect (service `noop@internal`) counts as working; a path rule and another hostname show as their own
  rows; a route that is off shows as Disabled.
- **Proxy › Configuration:** "Proxy type" is the Connection-type switch (new shared `x-ui.type-switch`: the chosen
  type in a spotlight card, the others on the "Switch to" board) for Traefik / Caddy / None, with a confirmation
  (`switchProxy`; the proxy must be stopped). For Traefik (`Livewire\Server\Proxy\TraefikConfiguration`,
  `App\Support\TraefikFeatures`) the page has **the layout of the Connection page** (`.cx-page`, with `.tfp` in
  `traefik-features.css`): at the left "Proxy type", then "Traefik configuration" (the values that every server has,
  in one row of four equal fields: Version (a line, an exact version, or any typed version or image), Traefik
  log, HTTP port, HTTPS port; a draft that the floating bar saves with `apply`, a wrong value stays in its
  field), then "Traefik features" (what is on or added, one block for each category, its count in a badge: Certificate
  resolvers, HTTPS (always HTTPS, TLS 1.3 only, HTTP/3), Frontline (Cloudflare, own load balancer), Ports (own ports,
  published ports), Protection (rate limit, security headers), Performance (compression, timeouts), Logs & metrics
  (access log, metrics), Dashboard, Plugins, Advanced (start options, folders, environment variables) (`TraefikFeatures::GROUPS`;
  "Add features" has the same categories); a feature is a card as the chosen Connection type, two in a row, with one settings
  button (Solar "Settings" gear, `traefik/icon-settings.blade.php`): it opens the form of the feature (also to change a port, a
  start option, a folder, a published port or a plugin in its place; a port shows its container labels under its form),
  or, for a feature without a form, a dialog with what it does on this server (`TraefikFeatures::facts`: the headers
  and their values, the HTTP/3 port, the compression formats, the redirect; for the access log and the metrics the
  words Proxy › Requests or Proxy › Metrics in its line are the link to that page); Turn off or Remove are in the
  footer. The **Traefik dashboard** has a form: open it on a port of the server that the user chooses, or on a domain
  (HTTPS with the first resolver), with a user and a password (`dashboard_access`, `dashboard_domain`, `dashboard_auth`
  = "user:bcrypt hash", the password is never shown again; a new user needs a new password). With a user, Coolify
  writes a router `coolify-dashboard` to `api@internal` with the basicAuth middleware `coolify-dashboard-auth` in the
  dynamic file; on a port, its own entry point `dashboard` (:8090 in the container, published on the chosen port).
  Without a user the compose stays as before (and the card says "No user yet"). The server top bar links "Traefik
  Dashboard" to that address (`TraefikFeatures::dashboardUrl`). **Ports** has the HTTP and HTTPS ports as cards (their form maps them to
  another port of the server; they left the top row, which keeps Version and Traefik log) and own ports with "Port in
  Traefik" and "Port of the server" (`entrypoints.*.host_port`), named and titled with the name the user gives (no
  service templates); "Use it in a resource" shows the labels of a port or resolver, with a switch at the right for
  Container labels or Docker Compose (`traefik/labels.blade.php`; Compose as a `key: "value"` map, so keys and values
  have colors; `CodeHighlight` takes `<placeholder>` in a YAML key). The challenges have their ACME names: HTTP-01,
  TLS-ALPN-01, DNS-01.
  **HTTPS** has TLS versions (oldest 1.0–1.3, newest 1.2–1.3, `tls_max`) and HSTS (time, subdomains, preload); HTTP/3
  is under Performance with **Buffers & limits** (largest upload with the buffering middleware `coolify-buffering`,
  `maxHeaderBytes`, HTTP/2 streams). **Security headers** is a list to add, change or remove (`headers`; an empty value
  removes the header), with common headers to add; HSTS and the list share `coolify-security-headers` (saved settings
  from before keep HSTS, nosniff and the referrer policy). The **rate limit** form has presets as Login Guard (Relaxed,
  Normal, Strict, Custom with the burst, `rate_burst`). **Secrets** holds the environment variables, shown with their
  values. A DNS resolver form shows every variable of the provider (`TraefikDnsEnv`, generated from lego v5.6.0 by
  `scripts/build-traefik-dns-env.py`), two in a row, the required ones first and marked. A start option shows its name and its value, a
  folder its path in Traefik, a published port its server port). At the right "Request flow" (`traefik/flow.blade.php`,
  `TraefikFeatures::flow`): the way of a request with the settings the proxy runs with, drawn with the parts of the
  Route check (`.rc`): Visitors, what stands in front, the two web ports, the certificate, TLS, and each rule for every
  request that is on, to "Your resources"; each step has an info icon; the wire is lit and the rings are green for the
  running settings. The running settings come from the proxy container (`GetTraefikRunningSettings`: `docker inspect`
  of the image, the published ports and the start options, kept 20 s; the rate limit value and the oldest TLS version
  from the saved settings, as Traefik reloads the dynamic file at once). When the container cannot be read, the
  settings Coolify kept at the last start are used (`proxy.traefik_applied`, set by
  `Server::markProxyConfigurationApplied` and by `ApplyTraefikSettings` before a save while the proxy runs with the
  saved ones). When a change waits for a restart and its flow differs, a switch shows "Running now" (the
  default) or "After restart"; before Coolify knows the running settings, the flow shows the saved ones with "Restart
  the proxy to use these settings". "Add
  features" opens a dialog with a sidebar of categories (All and the ten categories, with the number of cards) and a search row above the cards with a filter (Can be added, the default, hides what is on; or All), as an integrations page (`TraefikFeatures::gallery`): one card for each
  feature with its logo; a card with a plus turns on at once (the dialog stays open and the card says On), a card with
  an arrow opens its small form in the place of the dialog. Besides the features of `catalog()` it has one card for
  each known service port (PostgreSQL, MySQL, MongoDB, Redis, MQTT, RabbitMQ, Minecraft: `add('port:<entry>')` adds
  the port at once) and for wildcard certificates with Cloudflare or Hetzner DNS (`add('wildcard:<provider>')` opens
  the form with the provider and its credential fields). The forms are 36rem wide; a folder has its two paths and Read or Read and write, a published port its two ports and
  TCP or UDP. A card of "Add features" that is on has the shared Added badge and is quieter; a card being added shows a
  spinner at once. The fields of these forms are as wide as their value, at the size of the fields of the page (`.tfd-panel`): a
  choice or a name 12rem, a number, a time or a version 8.5rem, an email, a module, an address or a start option
  20rem. The forms: load balancer, port, certificates with the DNS
  provider and its credential fields by name, rate limit, timeouts, plugin, start option, folder, published port,
  environment variables (encrypted, write-only, in `traefik.env`). A certificate resolver has the name that the labels
  use (`letsencrypt`). The rate limit takes any number (1 to 100000). The component keeps a draft (`settings`) and what
  the server has (`saved`). Every save goes through `ApplyTraefikSettings`; the proxy uses a change after a restart. The compose editor is on Config Files › Static
  configuration ("File management": Managed by Coolify / Managed manually, as Label management of an application);
  manual makes the file editable there (Monaco, Reset to defaults) and turns the features off; Caddy's file is always
  editable there. A server without saved settings is Managed only when its file is the one Coolify builds.
- **Icons:** `flag`, `window`, `history`, `circle-transfer-diag` and `pie-chart` are new `x-reicon` names (outline from the web
  library, duotone in `resources/icons/duotone.php` from `scripts/build-duotone-icons.py`). Proxy › Configuration uses
  them for start options, the Traefik dashboard, the rate limit, `pie-chart` (the library's Pie2) for the metrics (`history` is the library's History3) and the certificate
  resolvers. A logo that is a tile of its own (the database logos, Hetzner) fills the tile of a feature (`.is-tile`).
  `public/svgs/cloudflare-cloud.svg` is the Cloudflare cloud mark (without the wordmark), for Cloudflare in the
  features and the Request flow; "Visitors" in the flow has the user icon (`profile`).
- **Traefik settings (step 1 of the new proxy Configuration page, no UI yet):** `App\Support\TraefikSettings` keeps the
  Traefik settings of a server in its proxy JSON (`traefik`: mode managed or manual, image, host ports, HTTP/3, redirect
  to HTTPS, trusted IPs and PROXY protocol, timeouts, ACME resolvers with HTTP-01, TLS-ALPN-01 or DNS-01, the CA
  (Let's Encrypt, its staging, or another ACME server), key type, dashboard, log level, access log, runtime metrics, and
  extra flags, volumes and ports), merged with defaults, with validation rules. The DNS provider credentials are env
  vars, encrypted (`traefik_env`) and write-only; `ApplyTraefikSettings` writes them to `traefik.env` (mode 600) next to
  docker-compose.yml, which loads it with `env_file`, so they are never in the file, in Config Files or in a version.
  `App\Support\TraefikCompose::build` makes the Traefik service from the settings; `generateDefaultProxyConfiguration`
  uses it (and takes a version summary). With the defaults it writes the same file as before, flag for flag (a test
  pins it). `App\Support\TraefikDnsProviders`: the 234 DNS providers of lego (code and name, the popular ones first),
  each with its lego page for the env vars.

- **Server sidebar sub-items:** the vertical line of a group's sub-items (Proxy, Security) runs under the centre of
  the parent's icon, and the sub-items start after it, as the child list of the main navigation (on the page rail,
  which has no icons: under the start of the label).
- **Dropdowns:** one look for every menu, select, filter and popup list.
  - Selected option: a check mark at the right end in one-choice lists; a checkbox at the right end of every option
    in multi-select lists (`x-ui.select multiple`, filters, Columns, Display options), the shared
    `<x-ui.option-check />` instead of 8 hand-made copies. The environment filter of the variables page is one
    choice, so it shows a check mark.
  - Light mode: the panel is white like the content area (`--ui-panel-bg`); the radius and the shadow set it apart.
  - Every panel sets its own text (14px, regular weight): a menu in a section header no longer takes the header's
    medium weight, so all menus read like the selects.
  - A list with more items than it shows fades at that edge, with a chevron while items are below; each hint shows
    only while there is more to scroll that way (scroll-driven CSS; a soft edge shadow in Firefox).
- **Menus keep their place on scroll:** an open menu (for example Display options) no longer jumps to the top-left
  corner of the window while the page scrolls. `placePanel()` puts the panel back after it measures it, because
  Alpine writes nothing when the new place is the same as the old one.
- **Server Security pages rethought (what to fix first, results, settings last):** the Security group has five
  pages. **Overview** (was "General", which held only the terminal switch): "Action required", the same list as the
  server Overview (shared component `x-server.attention`: notice rows, Ignore, Active and Ignored tabs, one Ignored
  list for both pages) with the security items: host key, updates, reboot, vulnerabilities, operating system at its end
  of life, CA certificate, database ports and the Docker API open to all networks, SSH password login, Login Guard not
  running (`App\Support\ServerSecurityAttention`); then **SSH sessions** and **Open ports** (see the next entry).
  **Updates** (was "Patching"), built for what an operator wants to know and do:
  - **Action required** first (the shared `x-server.attention` list, with Ignore; the keys `reboot`, `patches` and
    `patch-check` are shared with the server Overview): Reboot needed (installed updates that work after a reboot,
    from `/var/run/reboot-required.pkgs`, with "Reboot server"), N security updates waiting, automatic security
    updates are off ("Open Automation"), unused packages, a failed or missing check ("Check now"). An item can now
    have a button (`click`) instead of a link.
  - **Available updates** (shared table and pager) with search, a dropdown filter (All updates, Security, Restart
    something, Held back), "Checked …", "Check now" and "Update all" / "Update N selected" (same size; the dialog
    lists the security fixes, what restarts and a reboot after it: `CheckUpdates::impactFor()`, `IMPACT_LABELS`).
    Columns: package, type (Security / Normal), installed → new version, impact, and an "Update now" button. Held
    back updates are in the same list and cannot be selected. Only held back updates: "Nothing to update".
  - **Unused packages** (apt): a table of the packages that `apt-get autoremove` removes, with their version,
    checkboxes and a Remove button per row; "Remove all N" or "Remove N selected" (`apt-get -y remove` of names
    from the last check, `RemoveUnusedPackages::removeCommands()`). dnf and zypper keep one line and the button.
  - **History**: the changes of the package manager from `/var/log/apt/history.log` (read at each check, times in
    UTC from the offset of the server): Coolify runs (with who started them from the audit log, and "Show log"),
    automatic updates (unattended-upgrades) and commands someone ran; a row opens for the packages (old → new),
    the command and the error. Failed Coolify runs come from the audit log.
  - The Actions menu, the Beta tag, the separate "Held back updates" section and the Schedule section are gone.
  **Automation** (new page, Security › Automation, was the Schedule section at the end of Updates): two policies as
  circuits, built like the host key (`.uc` in connection.css): a labelled node where it starts (Package repository,
  Security updates), the server tile at the end, wires, and nodes on the wires that are their own controls. A path that runs is solid in the accent with a light that moves to the server; a
  path that does not run is dashed. Each change applies at once; turning something on asks first.
  - **System updates**: package repository → **Check** (once a week by default, every day, once a month or custom cron, and a
    time: `patch_check_time`, `ServerManagerJob::patchCheckCron()`) → **Install** all updates (off: your team is
    told; on: right after a scheduled check that found updates, every Sunday or every day at 04:00:
    `App\Jobs\ServerSystemUpdateJob`, the same update as "Update all", with its log and History entry;
    `is_auto_system_updates_enabled`, `auto_system_updates_schedule`, `ServerManagerJob::systemUpdateCron()`) → server.
  - **Security responses**: security updates → **Install** security fixes every night at a time (unattended-upgrades
    or dnf-automatic) → three branches to the server: **Kernel fix** (reboot after it: Automatic-Reboot with
    Automatic-Reboot-WithUsers and Automatic-Reboot-Time "now"; dnf-automatic `reboot = when-needed`;
    `is_auto_reboot_enabled`), **Other fixes** (work at once) and **Docker fix** (allowed, or skipped: the Docker
    packages on the Package-Blacklist of unattended-upgrades, apt only; `is_auto_docker_updates_enabled`).
  - The Updates page shows "Automatic security updates are off → Open Automation" in Action required.
  **Vulnerabilities**: the findings only (`App\Livewire\Server\Security\Vulnerabilities`); when scanning is
  off, they say so with "Open Scanner". Three sections: (1) Action required (shared `x-server.attention` with
  Ignore): vulnerabilities with a known exploit ("it does not mean that this server was attacked") with Show, reboot
  for a fixed kernel, fixed by an update → Updates, end-of-life system, failed scan → Scan again, updates not checked;
  (2) Summary: the scan time, Scan now, and tiles as the cards of System information (In the system, In Docker images,
  Critical, Exploit risk, Fix available, "3 vulnerabilities"; a click sets that Show filter); (3) Vulnerabilities: one
  row per vulnerability of the system packages AND of the Docker images that run on the server (current scan of each
  resource, relevant and not ignored), with Type (System package / Docker image), Package ("openssh-client and 2 more",
  "in shop-api"), Severity as badges and Fix (Update available, Fixed after a reboot, Fixed in a newer version or image,
  Kernel not running, No fix yet), no actions column; tags "Known exploit" / "Exploit likely"; toolbar with search, View
  (Split by app / Merge same CVEs: one row per CVE for the system and all apps, "in the system and 2 apps"), Show (All,
  System packages, Docker images, Critical, Critical and high, Known or likely exploit, Fix available, with counts) and
  Export; an opened row as Recent activity (what it is, the packages as the shared grid table: package, installed,
  fixed in; the exploit as its own block; facts; a footer with where, the scan time and the advisory). **Scanner** (own page, Security › Scanner, `/security/scanner`, was the
  Scanner section of Vulnerabilities and before that "Image scanning"): on/off, get scanner, limits, rules, delete
  data; when scanning is off, one line with the cost (also in the info icon). On but the scanner not on the server
  (never downloaded, deleted, or failed): a notice says why scans cannot run, with "Download scanner tools" (primary) or "Try again"; header buttons "Enable Scanner" (primary) and "Disable Scanner" (danger)
  (no unexplained "Get scanner" header button). How a scan works is a circuit like Automation (`.uc-scan`): This server → Package list (Syft) →
  Vulnerability check (Grype) → Results (link to Vulnerabilities), with the vulnerability database (its age) feeding
  the check from below; no step numbers, equal gaps between the nodes and the card edges, arrowheads on
  the wires; off: dashed, getting the scanner or the database: the node works, failed: red with the reason. The circuit
  sits in the card of the Resource usage graph (`.uc-card`). Limits under it, as fields: CPU, Memory, Package list
  time limit, Vulnerability check time limit (each, named as the boxes of the circuit), so the two tools no longer look like two scanners. Last part of the card:
  "Vulnerability database" with "Delete scanner data": a small circuit (`.uc-dbflow`): Vulnerability feed →
  Download (the daily time as a dropdown and "Update now", or "Download now" when nothing is there yet, on the node; downloading: spinner; failed: red, the old copy
  stays) → On this server (age and disk use; older than 2 days: amber "out of date"). The time is the new setting
  `server_settings.image_scan_time` (null: the stable per-server time between 02:00 and 04:59,
  `ServerManagerJob::imageRescanTime()`); the daily rescan, which updates the database first, runs at it. "Update now"
  (`updateDatabase`) queues the scanner preparation, which also gets the latest database. Rules (server page only, partial `scan-rules-circuit`): Block deploys
  as the preset cards of Login Guard ("Use team setting" with "now: <card>", Never block, Block known exploits, Block fixable),
  then one panel with a pointer under the chosen card: If the scan cannot run (only when deploys can be blocked) and
  Count medium vulnerabilities as normal fields (card icons: plane, siren, bandage); the rules say "vulnerabilities", not "problems". The follow option names the direct parent, where the value can be seen and changed: a server "Use team setting (Off)", an app "Use server setting (Off)", a team "Use Settings page (Off)" (was "Use Coolify default (Off)"). One meaning per word on the page: "Docker image" (what
  is checked), "system" (the operating system of the server), "package" (software inside either), "scanner tools" (the
  Syft, Grype and regctl images); the on/off dialogs say "Turn on the scanner" instead of "image scanning". Sidebar icons:
  Overview `widget` (Widget5 of the web library), Automation `bolt`, Scanner `search`. **Login Guard** (new, see below). **CA certificate** stays its own page, redone in three sections: (1) CA certificate: cards in the System
  information style: one taller card "Expires in" with the time as three numbers (years, months,
  days; under a year months, days, hours; under a month days, hours, minutes; amber within 30 days of the expiry; for
  an expired certificate the time since then, in red) and the expiry date, and six X.509 facts read from the PEM
  (Subject, Public key · bits, Signature · X.509 version, Issued · self-signed, Serial, SHA-256 with a copy button);
  the state (Valid, Expires soon, Expired) is a badge in the section header; and an Actions menu in the header (opens on
  hover): View certificate (the PEM text with a copy button), Download certificate, Replace with your own certificate
  (an empty field to paste the PEM text, or Choose file to read a .crt / .pem file in the browser; it must match the
  CA key of the server) and Regenerate certificate (its confirmation dialog shows the risk); (2) Used by: the table of Recent
  activity (framed, a row opens a details card, the pager) with the databases on the server whose SSL certificate the
  CA signed (expiry; in the details the signature check against the CA) and the apps and services that mount the CA
  file (host file mount, directory mount or Docker Compose), each with its logo and a link; (3) Use it in an app: the database as a column of cards with its logo on the left (PostgreSQL, MySQL, MongoDB,
  Redis, Any app; the preset cards of Login Guard) and the steps in a panel on the right, with a pointer at the chosen
  card: the Host file mount fields and the Compose volume to copy, the connection variable for the chosen database
  (with the host of a database of this server that uses SSL), and Redeploy; the steps are one under the other with a
  dashed line between them. `x-ui.code.block` has syntax colors for `language` yaml and env (`App\Support\CodeHighlight`,
  the colors of the web library). The MongoDB resource logo has a dark-green leaf in light mode (`mongodb.svg`) and the
  bright one in dark mode (`mongodb-dark.svg`), as KeyDB and Dragonfly. **Terminal access** is a field of
  General > Configuration (a select like Server role; a change asks for the server name and the password); the
  Terminal page links to it when access is off; /security/terminal-access redirects there.
- **Exposure check (open ports, SSH sessions, SSH login):** `App\Actions\Server\CheckExposure` reads over SSH, and
  changes nothing: the listening ports (`ss`), the ports Docker publishes, the SSH login settings (`sshd -T`), the open
  SSH sessions (the process list, the sockets of sshd, the "Accepted" lines of the SSH log and the authorized_keys
  files), the firewall on the server (ufw, firewalld, iptables), fail2ban and the failed SSH logins of the last 24
  hours. Saved in `server_settings.exposure_check_result`; runs when Security > Overview or Login
  Guard opens and the last check is older than five minutes, and with "Check now". `App\Support\ServerExposure` has
  the rules. **Open ports** table (the table and pager of Recent activity): port, service, reachable from (all
  networks, public address, private network, VPN, this server only), used by (the Coolify resource or the process) and a
  note that says what to do; risks first (a database port or the Docker API open to all networks, the proxy dashboard,
  SSH with password login, a Docker port that goes past ufw). **SSH sessions** table (above Open ports): user, from
  (address and network), authentication (the name of the key from authorized_keys and its fingerprint, "Coolify key",
  "Password" in amber, "Unknown key" in red for a key that is not in authorized_keys), type (interactive, commands,
  SFTP, tunnel), state (Active, or Idle with the time) and connected since; what needs a look first, the connection of Coolify last. A row opens (also with "Show details" in its menu) for a box as in Recent activity: the PID, the TTY, the
  client port, what runs and how it logged in, and "Terminate session" (`App\Actions\Server\TerminateSshSession`
  stops the sshd process of the session after it checks that the process is still that session; not for the
  connection of Coolify). Coolify cannot see a firewall in front of the server, so the
  port items say "ignore this if a firewall blocks it" and can be ignored.
- **Login Guard (Security > Login Guard):** what stops SSH password guessing, chosen in the section "Guard type" as the Connection type (the
  spotlight card and the switch board): **None**, **fail2ban** or **External firewall** (a cloud firewall, an IP allow
  list, a VPN: nothing changes on the server, Coolify stops its SSH login warnings). A switch away from fail2ban
  removes the files of Coolify. `App\Actions\Server\ConfigureLoginGuard`; server settings `login_guard`,
  `login_guard_settings`.
  **fail2ban configuration**, written to `/etc/fail2ban/jail.d/coolify-sshd.local`. A button turns fail2ban on; after that a change shows the shared
  unsaved-changes bar (`x-unsaved-bar`, compared with the saved values, so it stays after another request of the page)
  and its Save applies the settings on the server (Coolify
  installs fail2ban on apt and dnf systems):
  - **Presets** (with that title): four cards, Relaxed, Balanced, Strict and Custom, built as the card of the Login Guard type (an icon
    tile, the name, one line; an atom, a share circle, a fire and a pen: new icons `atom`, `share-circle` and `pen` from the web library, and the `fire` icon that was there). A click sets the rule;
    the card whose values the rule has now is marked (the accent as a thin edge and a check). A preset shows no
    fields: its card says its values.
  - **Custom** opens one panel under the cards, with a pointer at the Custom card: the six values of the rule as
    normal fields in one row, filled with the values of the rule at that moment: Failed logins, Within, Ban for,
    Repeat bans (same each time, or 2×, 3×, 5×, 10× longer: `bantime.increment`), Longest ban (it must be longer than
    the ban time) and Ban forever (never, or after 3, 5 or 10 bans: the `recidive` jail, a ban on all ports without
    an end; also with the same ban time each time). fail2ban keeps its ban history 30 days (`dbpurgeage`; the default
    of one day forgets repeat bans).
  - **One row of fields** under them: Block on (the SSH port, or all TCP ports of the server itself), Firewall
    (automatic, nftables, iptables) and Never ban at half the width (the addresses and networks as chips,
    `x-ui.tag-input`; Coolify and the server are always in it). fail2ban of Coolify is for SSH only: there is no
    "What to protect" choice.
  - The ban action is always written: the Debian default is iptables, which Debian does not install with fail2ban, so
    bans did not reach the firewall. Coolify installs nftables when the server has no firewall tool, and stops with a
    message when the chosen one is missing.
  A changed setting applies with `fail2ban-client reload --restart`: a plain reload leaves a jail without a ban action
  when the firewall changes. A second apply works on a fail2ban that runs without systemd.
  The fail2ban card has a hammer icon (`hammer`, the Sledgehammer of the web library).
  **Banned addresses** table with the shared pager, for every jail of fail2ban: address, trigger (Automatic after failed logins, Manual for a ban
  by hand: fail2ban stores no failed login for it), failures before the
  ban, number of bans, banned since and the time left with a bar in the tones of `x-ui.meter` (green, amber when 30 % or
  less is left, red when 10 % or less is left; a ban without an end has a full bar); a row opens for the last log line that matched; its
  menu has Unban, "Add to never ban", Copy address and "Show last match". The details come from the database of
  fail2ban, read with python3. "Ban address" (a hammer icon) opens a dialog: address or network, jail, ban time (the time of the jail,
  1 hour to 30 days, or until unbanned) and "End its SSH sessions now"; the address of Coolify and the server itself
  cannot be banned (`App\Actions\Server\ManageFail2banBan`).
  **SSH login** section: the login as a circuit, like the host key on the Connection page (`.hk.hk-login`): someone
  who logs in, the SSH key, the server; below it a password meets the "Password login" gate and reaches the server
  (amber; red when root can use it) or stops, with the failed logins of the last 24 hours, the SSH port and the root
  rule.
- **Server loops load less:** `ServerSetting::withoutPatchCheckResult()` also leaves out `exposure_check_result`.
- **Tables: no empty band under the last row** when the pager is hidden (`.ui-table-footer`). A click in the actions
  cell of a row with details does not open the row; a menu item opens it with the `toggle-row` event
  (`x-ui.table.row`).
  Shared parts: the "Action required" list is a component (`x-server.attention`, used by the server Overview and
  Security > Overview); `x-ui.form.section` has an `info` icon; a `hammer` icon (the Sledgehammer of the web
  library); gauges and rings use `--ui-error` (`--ui-danger` does not exist).
- **Area chart component:** `x-ui.area-chart` with `uiAreaChart(source, options)` (`resources/js/ui/area-chart.js`,
  docs/ui/data.md#area-chart) draws lines over time as SVG, without a chart library: a card with title, unit and
  legend; the values at the edge of the title and the plot to the edge of the legend; an even time axis to "now"; opaque
  tinted fills (highest line at the back); monotone curves; gaps where data is missing; a hover that follows the
  pointer, with the values and amounts of its rows in aligned columns (as wide as its content: no empty column without
  amounts). While it loads: a skeleton in the shape of a chart (value labels, dashed grid, a soft line and fill, time
  labels, a shimmer) and placeholder legend values. A page gives the data through hooks (lines, samples, live, range, amount, caption) and the colors as
  `--area-line-<key>`. First used by Resource usage; the ApexCharts charts of the metrics pages move to it later.
  The math has `node:test` tests (`resources/js/ui/area-chart.test.js`).
- **Resource usage (server Overview):** on the left a chart card ("Usage %", the legend on the right, as the chart
  cards of the metrics pages): one area line each for CPU, memory, disk and, on a server with a GPU, the GPU, on one
  0-100 % axis, an `x-ui.area-chart` (see "Area chart component"): smooth lines that never overshoot a value; missing
  data (samples further apart than three times the usual interval of the metric, at least 30 s, measured on the
  samples Sentinel sent, so disk, kept every few minutes, stays one line) is an empty gap, not a joining line; and a hover that follows the pointer once per frame with a short glide (a crosshair on a sample of the
  densest line, or at the pointer inside a gap, a marker on every line that has data at that time, the values
  beside it). The fills are solid tints of the line color on the card background (about 40 % at the line to 6 % at
  the bottom), the highest line at the back, so each band shows its own color. The time axis steps evenly to "now"
  ("5m ago" … "now" in 1-minute steps, 2, 5 or 10 minutes for the longer ranges); it starts where the history
  starts (back to a whole step) when the history is shorter than the range, and a line that started earlier is cut
  at the left edge. The y values start at the edge of the title, the plot runs to the edge of the legend, the first
  time label starts at the plot and "now" ends at its right edge. The card is a hair
  lighter than the section. The time range is in "Display options": 5, 10 or 30 minutes or 1 hour, the active one with a check (kept in
  the browser). CPU, memory and disk come from Sentinel (`Overview::usageHistory($minutes)`, one SSH command, read
  again every 10 s and at once when the tab shows again, never more than 60 minutes so Sentinel sends raw samples and
  not minute averages; disk over at least 15 minutes, as Sentinel keeps it every few minutes); the GPU line is the
  nvidia-smi readings of the last hour that Coolify keeps (`gpuUsage()` every 30 s). Each line ends now at its live
  value, exactly at the right edge. The legend has the name and the live value of each line; a hover shows every line at that time with its
  amount and total: "CPU: 7% (0.1 of 2 cores)", "Memory: 39% (1.5 GB of 3.8 GB)", "Disk: 50% (8.2 GB of 16.3 GB)".
  `serverUsageChart()` in `resources/js/server-usage.js`. Colors are checked with the dataviz skill for light and
  dark (CPU blue, memory cyan, disk green, GPU violet); a line needs two points, and the chart says when there is
  no history yet. No swap: the Swap gauge is gone.
  On the right, between subtle dotted lines, rows with a small ring, the label with an info tooltip and the value
  against a real limit: Load (1-minute load / logical CPUs), Inodes (used / total of the root disk, `df -i`,
  cached 5 minutes), Conntrack (connections that the kernel tracks / nf_conntrack_max, from /proc, cached 1 minute,
  `Overview::conntrackUsage()`; when the table is full, the server drops new connections), Reclaimable disk space ("70% (99 GB) / 80%", the 80% with an "Auto reclaim" tooltip: disk usage against the Docker
  cleanup threshold), Build slots (building / Concurrent builds; on a "Deployments only" server struck out with
  "Server role is set to Deployments only") and Deployment queue (queued / queue limit). "Display options" (gear
  button before "View all metrics", `x-server-usage-display`) has the time range, a checkbox per chart line and row,
  all on by default (without a GPU its line is disabled: "GPU (not available)"), and Reset; the choice is kept in
  the browser for every server (`serverUsageDisplay()`), and "Nothing to show" with "Show all" appears when all
  are hidden.
  `serverResources()` also returns the deployments that build on or wait for the server, counted as Coolify counts
  them for these limits; `Overview::inodeUsage()` reads the inodes. In each row the current value stands out
  (semibold, full colour) and the limit after "/" stays muted.
- **Server details split:** the General page has an "Identity" section (name | description, then icon) and an
  "Configuration" section (server timezone, server role, server mode) instead of one "Server details" section.
- **Field info icons smaller:** the info icon next to a field label is 12px (was 14px), and the same next to a
  Resource usage row label; section titles keep 14px (`.ui-field-head .ui-tooltip-trigger` in
  `resources/css/ui/forms.css`).
- **Open buttons with an arrow (server Overview):** the "Open …" buttons of Action required, the setup steps and
  the Resource usage empty states end with an arrow, as "View all metrics".
- **No usage rings in the top bar of the server Overview page:** its Resource usage section shows the same values;
  the other server pages keep them.
- **Core systems cards:** the Overview "Core systems" cards get the subtle fill of the System information cards,
  their Docker icon is the duotone `docker` glyph (in the state colour) instead of the brand logo, and the value
  lines no longer repeat their text as a browser tooltip.
- **System information** (was "Server information"): thirteen facts as the "Core systems" card of the Overview page with a subtle fill
  (an icon chip, the label, the value under it; two per row, five when the section is 60rem or wider), in three
  rows: Server ID (the Coolify UUID), Operating system, Kernel, Architecture, Virtualization | CPU ("2 Logical CPUs"), Memory, Swap,
  Disk (used of total, root filesystem), GPU | Docker ("Engine: … | Compose: …"), Filesystem (root type),
  Uptime. The grid flows, so a missing card moves the rest up.
  A missing value is muted ("Not available"; GPU "Not checked"; new fields "Refresh to read it" until the next
  refresh). Next to the kernel a brand-colour update badge with a tooltip shows when a newer kernel is installed
  in /boot (reboot needed) or listed as upgradable in the apt cache. `Server::gatherServerMetadata()` now also
  reads the hostname, the root disk and filesystem type, swap, the virtualization (`systemd-detect-virt`, shown
  as a product name) and the kernel update (`Server::detectKernelUpdate()`), all without a network call. The
  header shows when the details were read ("Updated 6 hours ago"). Icons are the app icons
  (`x-reicon`, as in the sidebar); new `cpu-bolt`, `monitor`, `structure`, `sd-card`, `ssd`, `circle-arrow-up`.
- **Server mode (server General, UI only):** the Server details fields are Icon (own row), Name | Description,
  then Server timezone | Server role | Server mode (24px between rows; Name is one column wide, Description two). Server role moved here from the Deployments page (with its
  confirmation modal). On localhost it is shown read-only (rich tooltip on hover and focus, `x-ui.tooltip as="div"`:
  "Cannot be changed on the Coolify server.");
  requestServerRoleChange() also refuses a change there. The role shows an icon per role (rocket, box, bolt; `x-ui.select`
  option key `icon`, new `rocket` icon). Server mode is a select with a status dot (`x-ui.select` option key `tone`) and a
  description per mode: Active (green, Coolify checks and manages it), Maintenance (blue, still managed; apps
  show a maintenance page), Inactive (grey, not managed; everything keeps running). New status tone `blue` (`info` is
  the brand purple). Not saved yet and no effect on deploys, alerts or checks.
- **Server timezone (server General):** replaces the old timezone dropdown: a searchable select that shows the
  country flag of each zone and of the selected one (a globe for UTC and other zones without a country; new
  option key `country`). New dependency `flag-icons` 7.6.0 (MIT): only its 1x1 SVGs, through
  `resources/js/country-flag.js`.
- **Select panel width:** `x-ui.select` measured its panel width again on every scroll, also a scroll of its
  own list, so the width could jump while scrolling. It now ignores scrolls inside the panel and keeps the width
  from opening on a page scroll.
- **Field info icons fixed:** a field helper (ⓘ, `x-helper`) inside a Livewire component rendered an empty
  button: Livewire's `<!--[if BLOCK]>` markers from its `@isset` made the tooltip slot non-empty, so
  `x-ui.tooltip` skipped its info icon. Without a trigger, `x-helper` now writes the tooltip on one line (as
  `x-ui.section` does), so the icon shows again (for example Server timezone).
- **Server General look:** "Server details" has an info tooltip instead of a description and no status badge.
  Name and Description share a row; Icon and the timezone are below. Icon has a normal field label with the
  section info tooltip (file types, square crop, where it shows); with an icon set the button says "Replace
  Icon". A new "Server information" section (all servers) shows ten tiles, five per row on wide screens: Name,
  GPU, Operating system, Architecture, Kernel, Compute, Memory, Docker version, Compose version, Uptime; a
  truncated value shows in full on hover. Its Refresh details button moved there from "Cloud server", which now
  keeps only the provider status and Power On.
- **Cloudflare Tunnel on the Connection page (no Cloudflare Tunnel page):** the server sidebar has no "Cloudflare
  Tunnel" entry, and /server/{uuid}/cloudflare-tunnel sends to the Connection page, where the tunnel is a connection
  type (`Server\Connection`; the old `Server\CloudflareTunnel` component is gone). "Cloudflare Tunnel configuration":
  a "Set up with" dropdown with three ways, each with a short description: "API token" (a dropdown of the team's
  Cloudflare integration tokens with the Tunnel capability, or "No Cloudflare API tokens found", and "Create a new
  token", which opens Integration tokens; Coolify creates the tunnel and its DNS record, then runs cloudflared),
  "Tunnel token" (a dropdown of the team's saved tunnel tokens, or "No saved tunnel tokens", and "Paste a new token",
  which opens a field; a new token is saved for the team under the SSH hostname, so other servers can use the same
  tunnel; Coolify runs cloudflared) and "Self-managed" (you run cloudflared; Coolify connects through the SSH
  hostname). Then on one row the SSH hostname and the token dropdown of the way. The Route check button "Set up and
  check" runs the setup (`setUpCloudflareTunnel()`): its log opens in a dialog, and the page loads again when the
  tunnel is healthy (`CloudflareTunnelConfigured`); a DNS record on the hostname shows a "Replace record" row first.
  Field errors are toasts. When the tunnel is on, the fields only show how it was set up, and the type cannot be
  switched. Its Route check is the real check: the hostname resolving is the
  "Cloudflare" row, a connection error is the "Tunnel" row (with its own cause and fix), then host key, sign in and
  the test command. Notices as the "Action required" rows of the server Overview: "You run cloudflared"
  (Self-managed: route the SSH hostname to SSH on the server, with a "Documentation" button to the Coolify docs) and
  "Validate the server over Direct first" with a primary "Validate server" button (when the server has no working
  Direct connection yet). On the right, behind a dashed vertical line, "Who does what": a table with the columns
  Action, You and Coolify, one row per part (create tunnel, add DNS record, run cloudflared, each with its icon) and a
  check mark without a box (so it does not look like a control) in the column of who does it; the mark pops into the
  other column when the way changes. The browser never stores a pasted token. The API and the MCP tool still only
  turn the tunnel flag on and off.
- **Saved Cloudflare Tunnel tokens:** a new integration token provider "Cloudflare Tunnel" (`cloudflare_tunnel`,
  capability `tunnel`) holds the token of one tunnel from the Cloudflare dashboard. Coolify checks it without a call
  to Cloudflare (base64 JSON with an account, a tunnel and a secret) and keeps the account and tunnel IDs as metadata.
  The Integration tokens page and the API (`POST /integration-tokens`, capabilities default to `tunnel`, no
  metadata) add, edit and delete it. A server links its tunnel token in `cloudflare_tunnel_integration_token_id`.
- **Top bar actions:** the buttons at the right end of the top bar (resource actions, backup actions, the server
  validation) have the same space on their right as above and below them (5px, not 16px), on every page; a bar
  without actions keeps its padding.
- **Top bar look ("Slash"):** slanted hairline separators, a round gradient team avatar, quiet earlier crumbs and
  the current page in full ink (`resources/css/ui/top-bar.css`). Crumbs show icons: the server and the project use
  their own uploaded icon (18px), else a default (servers, projects; environment: layers; app: browser-code,
  database: database, service: layers); the Servers section uses the new `server-square` icon. The team crumb is
  two parts like the others: the name opens the team page, the arrow opens the team menu. The section crumb ("Servers", "Projects", …) is a switcher between the main sections,
  with icons and search. Status chips (server and resource) are pills tinted by their state with a soft glowing
  dot; the star is faint until hover (full when starred). Server pages show the live usage rings (CPU, memory,
  disk, network, as on the server cards) after the star.
- **Server Overview, Recent activity context:** audit rows use the full event name, so a row says which part of
  the server it is about ("Sentinel restarted", "Changed Docker cleanup: …"). An update that stores only field
  names shows them; the "Refresh details" action shows as "Refreshed system details". The generic description
  ("Legacy02 Restarted") is dropped; the details list Part, Action and Server. The When/From icons are 16px, so
  they follow the duotone icon style (icons of 14px and smaller always stay outline). A row opens only when it
  has more than the row shows (changes, disk usage, facts or a link); terminal sessions do not open.
- **Sidebar footer:** the account button is a round pill with the same border and fill as the update card, the
  avatar flush on the left. The sidebar toggle is a round button with the same border and a new `sidebar-toggle`
  icon (library Sidebar / duotone ShadowSidebarToggle) whose arrow flips when the sidebar is collapsed. Both are
  the same button type with the same fill, so they match.
- **Update card in the sidebar:** the "Update available" pill next to the logo is gone. On desktop, instance
  admins see a card above the user menu: the version jump (current version → new version), what the
  update brings (new features, bug fixes, breaking changes, security fixes),
  "Release notes ↗" (the GitHub release) and an Upgrade button with a bolt icon (opens the upgrade dialog). The
  new version pill glows like a "subscribed" button: a pulsing glow, a light that runs around its border, a
  lighter center and particles that float around it (CSS only; off with reduced motion). The counts come from
  the stored release notes of every release after the current version (`Upgrade::summarizeReleases()`, cached
  1 hour; dev mode without notes shows sample counts, and dev shows the latest version as the current patch + 2).
  Breaking changes use the new `hexagon-alert` icon (library Alert / Danger) in yellow. While Coolify updates, it shows "Updating…" and
  "Progress". Dismiss hides it until the next version (`localStorage.upgradeCardDismissed`) and shows an
  update arrow next to the version in the top bar (the kernel update arrow); its tooltip says the new version and
  "Show update" brings the card back (Alpine store `coolifyUpdate`); Settings > Updates
  still upgrades. A collapsed sidebar shows the update icon with a dot. Phones keep the pill.
- **Layout setting (Profile > Appearance > Layout):** two layouts. "Islands" (the current look, still the
  default): each area floats on a darker backdrop. "Default": one flat surface (in dark mode the content box is
  a bit darker than the island color, and the page and the sidebar are darker than the box). The sidebar has no line.
  The top bar and the content are one box with a very faint line and an even soft shadow, and a line under
  the top bar. Sections
  inside the box have no line and no line under their titles (less space there); a dashed divider sits in the
  1.25rem gap between them. Stored in the
  browser (`localStorage.layout`, `html[data-layout]`). Desktop only; phones keep their layout.
- **Sidebar active item, "Accent":** the active item in every sidebar has an accent fill with a diagonal gradient (lighter top left, deeper bottom right), a white label
  and icon, a faint top highlight and a soft accent shadow (was "Glow": an accent light with drifting particles).
  CSS: `resources/css/ui/nav-active.css`.
- **Server Overview, Core systems:** the Proxy card shows the Traefik version ("Traefik: 3.7.18") and the
  Monitoring card shows the Sentinel version ("Sentinel: 1.1.5"), like Docker shows Engine and Compose.
  The Sentinel version is the one Sentinel reports on push; without a report the card shows "Sentinel".
- **Server sidebar order:** four groups and Danger Zone. Overview, Terminal | General, Connection,
  (Cloud Token), Security | Proxy, (Cloudflare Tunnel, Swarm), Deployments, Resources, (GitHub Runners) |
  Docker, Observability, (Transfer) | Danger Zone. Items in brackets show only when they apply.
- **Server Deployments page:** a new sidebar item after Connection holds the server role, the wildcard
  domain and the build limits. The role confirmation modal moved with the role field. General now shows
  only the server details (name, description, timezone and the cloud server section).
- **Docker > Volumes page:** the Volumes item is a real page (it was "Soon"). It holds the backup
  compression CPU setting for now.
- **Advanced page removed:** its parts moved to where they belong. Disk usage
  alerts are on Observability > Alerts (a page for alerts; CPU and memory can join), builds limits (concurrent builds,
  deployment timeout, queue limit) are on Deployments, backup compression CPU is on Docker > Volumes,
  the CA certificate is Security > CA certificate. /advanced redirects to General.
- **Server sidebar, Observability:** a toggle item (like Docker) holds Metrics,
  Analytics, Alerts, Log Drains, Sentinel and Sentinel logs (Sentinel was its own
  item; the item warns when Sentinel is out of sync). Docker also holds
  Destinations. Security and Proxy are toggles too: a click opens their pages,
  the warnings (host key, proxy) show next to the chevron, and a nested page is
  active only on its own section. Connection uses the Bolt icon (new x-reicon
  glyph).
- **Server Connection page:** /server/{uuid}/connection has sections like the General page, and a narrow
  sticky "Route check" column on the right. Sections: "Connection type" (a compact card with the chosen type: its
  app-icon, as the icons on the General page, and a few words; the other types on a small "Switch to" board on its right,
  dark in light mode and like the chosen-type card in dark mode (‹ › slide to the next type, a click takes it; Cloudflare, NetBird and
  WireGuard logos, a duotone bolt for Direct). Tailscale, NetBird and WireGuard show "Soon" and cannot be chosen yet); the configuration of the chosen type ("Direct configuration": address, SSH port,
  timeout; "Cloudflare Tunnel", "Tailnet", "NetBird", "WireGuard configuration");
  "Access" (user, then the SSH key with a "Copy public key" button on the same row, with the plain-http fallback and a "Copied to clipboard" toast); "Security" (the SSH host key as a small circuit: the server's
  icon (an uploaded icon fills its tile, without a box), its key fingerprint on a pill, and the Coolify logo on one wire, green with a moving glint while the server
  sends the key that Coolify saved; below it a dashed second lane from the server through the "another key" rule
  (a select like Server mode: Warn and connect / Refuse to connect / Do not check) into Coolify, which stops at
  the select with "does not connect" for Refuse; the lane follows the select at once (its bends are solid arcs,
  and its arrowhead touches the Coolify tile). The actions sit on what they
  change, not in the section header: "Do not check" in the select turns the check off, and a rule chosen while the
  check is off turns it on again in that mode (both ask in the confirmation dialog; a cancelled dialog sends the
  select back); a reset icon next to the copy icon on the key pill resets the key (confirmation dialog). A changed
  key splits the pill into "Saved" and "New" rows (the server joins the new key, Coolify the saved key) and colours
  the second lane; the "New" row ends with a small "Trust" button (confirmation dialog), under the reset icon of
  the "Saved" row. The section header has no buttons. The circuit has the field title "Host key" with an info
  icon, as the Icon field of the General page. No key yet and check off have their own dashed states. The key
  type shows when the section is wide enough;
  it was on the Security page, and old links to
  /security#server-host-key-section and /security/host-key go there; after a change the page polls for the new
  server state); "Failure
  history" (`Server\ConnectionFailures`, `x-ui.table` with expandable rows and a pager, as Recent activity; table
  `server_connection_failures`, model `ServerConnectionFailure`: only failed checks of the server, from the Route check,
  `Server::validateConnection()`, `ServerConnectionCheckJob` and every write of `validation_logs`; the same failure
  within an hour counts on its row, 100 rows per server are kept. A row opens the failed step, what to do, the steps
  of the check, the error and the validation output, so "Previous validation output" is gone; the address stays out,
  as the page masks it). "Route check" is a vertical circuit: the Coolify tile at the
  top, the server icon at the bottom and one row
  per check between them, all with the same height and a dashed line between them: a gate on the wire (the icon of the check in a ring: dashed
  before the check, green when it passed, red when it failed), the name with an info icon, and the time of the
  check, as the rows of Resource usage. Only steps that can fail on their own have a row: those of the connection
  type (address, port, SSH handshake, host key, sign in) and "Run a test command" (the command of the connection
  check; it fails when a user other than root has no sudo without a password). For the Direct type the check is
  real and runs in three parts (`App\Support\ServerRouteCheck`, `Server\Connection::routeCheckStep()`): the address
  resolves; one TCP connection (the port answers, the SSH server sends its banner); then the connection check that
  Coolify always ran (host key, sign in, `ls /`), whose one SSH error is sorted to its step. Each row shows its time
  or a word ("Matches", "Accepted"), the info icon says what the check found (the resolved address, the SSH
  software, the type of the saved key, the user and key), a check that passed slowly has an amber ring, and the
  checks after a failed one say "Not reached". A part runs once and in order, and a run counts for the validation
  rate limit of Cloud. The last result is kept for 30 days and shows when the page opens, only while the server keeps the address it checked. The line under the status shows the type and the total time ("via Direct · 120 ms"), not when the check ran. The wire turns green as checks pass, with a glint that runs
  down it while the route is connected. A failed check opens its cause, a copyable fix and a link to the field
  under its row. The "Check now" button (a secondary button) is in the title row of the section. The Route check
  column starts level with the first section and has the same gap to the sections as they have to each other; in
  the Default layout a dashed vertical line parts the two columns. The validation is at the right end
  of the top bar, with a bolt icon: "Validate server" (the primary button) on every page of a server that is not functional, and
  "Revalidate" on the Connection page of a server that is. It opens the Validate and configure dialog in place
  (on localhost it checks the connection at once); below 1280px, where the top bar has no actions, it is in the
  page header of the server. The action lives in the server top bar component (`Server\Navbar::validateServer()`). PREVIEW: the types other than
  Direct and their configuration are sample data kept in the browser
  (`resources/js/server-connection.js`), and the route check of such a type passes with sample times;
  Direct and Access are the real fields. The "Test connection" button is gone (the Route check does it).
  Temporarily hidden: "Remove". The type card has no "Set up" / "Not set up" badge. No list of the team's SSH keys: they are managed in Keys & Tokens >
  Private Keys. It
  replaces the Private Key page (/private-key redirects there). General keeps Server details (now with the
  server timezone) and a Deployments section (wildcard domain, server role).
- **Server sidebar, Docker:** one Docker item (a toggle with a chevron, open while
  a Docker page shows) holds Cleanup, Images and Registries (they were three
  top-level items) and Containers and Volumes, shown as "Soon" until they are
  built. Menu children without a route are skipped by the settings
  search.
- **Notice row icon:** x-ui.notice variant="row" takes an icon (in the tone color)
  instead of the dot.
- **Notice rows in a section:** x-ui.notice variant="row" inside a section has the
  section surface and one faint frame (as an empty state there), not the lighter
  fill that looked washed out in dark mode.
- **Server usage reads:** a read that finds another read of the same server in
  progress waits for it (up to 5 s) instead of returning nothing, and an empty
  read is not cached, so the gauges and rings no longer show "No data yet" for 30 s
  after a busy moment; one empty refresh after good values keeps the values.
- **Expandable table rows:** x-ui.table.row has a details slot (grid tables): the
  row opens a panel below itself on click, Enter or Space; resize, column hiding
  and arrow keys keep working. The panel has the row's columns, so its content can
  start at a column (col-start-N) and follows a resize.
- **Rich tooltips (x-ui.tooltip with content):** the text wraps (a more
  specific nowrap rule kept it on one line, so the popup ran to the left screen
  edge); new align="start" opens the popup at the trigger. x-ui.section has an
  info prop: help text in an info icon next to the title.
- **Audit log, server reachability:** when Coolify sends the Unreachable or
  Reachable notification of a server, it also writes "unreachable" /
  "reachable" to the audit log (system event), so the server Overview lists it.
- **Server status words:** the status badge in the server header
  says what the state means: "Healthy", "Needs attention · N" (N is the number
  of items in the Needs attention list of the server Overview, so both agree),
  "Unreachable", "Disabled" or "Not validated" (was "Ready", "Attention
  required" or "Unavailable"). Its menu says the server is "Reachable" or
  "Unreachable" (was Ready / Unavailable) and has a Resources row ("3 of 4
  running", opens the Resources page). The server details badge (General) and
  the shared variables server list say "Reachable" instead of "Ready". One PHP
  check for the badge and the Overview: `App\Support\ServerHealth` (no SSH).
- **Server General moved:** the settings form of a server (details, System,
  Connection) is at /server/{uuid}/general ("General" in the server menu);
  /server/{uuid} opens the Overview. Links that open a server still go to
  /server/{uuid}; the "Settings" link of a build server goes to General.
- **Server card star:** the star of an unstarred card, which shows on hover over the end of the name line,
  has a solid background and a hairline border, so it reads as a button and not as part of the status badge.
- **Icon uploads keep transparency:** project and server icons are cropped by
  the browser to a 256px PNG (was a JPEG on a white canvas, which turned
  transparent corners and padding white) and stored as `icon.png`; older
  `icon.jpg` icons still load.
- **Controls 30px like Gitbay:** buttons, inputs, selects, the chip input,
  segmented controls and table search fields are 30px high (was 32px), from
  one token, `--ui-h-md`. `sm` / `lg` buttons are 26 / 34px and now really
  apply; square ghost icon buttons are 28px.
- **Dark theme:** darker neutral surfaces (canvas `#141414`, surfaces
  `#181818`–`#2a2a2a`, lines `#1f1f1f`) and softer white text (`#d9d9d9`).
- **Islands layout (desktop):** sidebar, top bar and content are rounded
  islands on a backdrop (`#0c0c0c` dark, `#fafafa` light).
- **Section islands:** on settings pages and the dashboard each section is its
  own borderless island with a 16px title, the description visible under it
  (no longer in a tooltip) and a faint divider.
- **Card-and-well removed everywhere:** no view shows a box inside a box.
  Every top-level section, standalone empty state and standalone list is one
  island (a faint hairline below 1024px); a section in a section or a dialog
  is flat; an empty state in a section is one faint frame; dialogs and old
  modals are one panel with a plain body. The `/ui` catalog shows its demos in
  islands.
- **Sidebar:** neutral, same color as the other islands; neutral account
  button.
- **Buttons follow Gitbay:** secondary (default) buttons are neutral, with no
  accent: a gray fill and a gray 1px edge (`#f6f6f6` / `#d9d9d9` light,
  white 6% / 14% dark). Only the primary button uses the accent (a purple
  gradient, the custom theme color in a custom theme). Secondary and danger
  buttons use the same gradient structure: a gray sheen (no accent) and a red
  gradient (Gitbay's `--color-error-hi` / `-lo`) with white text; on hover the
  whole gradient is lighter. Ghost buttons stay flat. One focus ring for all (2px accent at 60%), a small press scale
  (0.96), disabled at 50% opacity, the spinner in the button text color, 12px
  side padding and 14px icons.
- **Inputs:** softer fill and border. Read-only and disabled fields have a
  dashed border and a darker fill ("set elsewhere").
- **Faint fills:** dark-mode translucent white fills keep half their alpha
  (active, selected and separator fills keep full strength).
- **Tables:** one look (faint frame, header band, row lines, hover band); many
  tables stack into labelled rows below 640px instead of hiding columns.
- **Cards:** flat, faint frame, no shadow.
- **Existing components render `x-ui.*`:** `x-forms.*`, modals, callout,
  banner, empty, skeleton, badges, copy button, loading, tooltips, tabs,
  pager, collapsible, settings section, section heading, table sort and row
  actions, toasts. Their props did not change.
- **Page views use `x-ui.*`** for buttons, fields, notices, badges, tables,
  cards, menus, tabs, dialogs, empty states and sections.
- **Behaviour changes that come with the components:**
  - Tooltips show after 500 ms (at once on keyboard focus).
  - Esc closes only the top dialog; dialogs trap focus.
  - Menus, selects and tabs have full keyboard navigation and ARIA roles.
  - Confirm dialogs show a red warning tile; danger menu items are fully red.
  - Beta is a "Beta" pill instead of a flask icon.
  - The team switcher is a menu.

- **Shared table (`uiTable` in `resources/js/ui/data.js`)**: a table inside the opened row of another table (e.g.
  Security › Vulnerabilities) has its own controller; the outer table now reacts only to the resize handles of its own
  header (`ownHandle()`), so a drag, a double click (reset) or an arrow key on an inner handle no longer changes or
  resets the widths of the outer table.

- **SSH multiplexing (`SshMultiplexingHelper`)**: one socket for each system user. A socket is usable only by the user
  that made it, and the web server (www-data) and the queue worker and scheduler (root) run as different users: with
  one shared name, the web server could not reuse a socket that the worker made and opened a new SSH connection for
  every command (a Traefik save took about 3 s instead of 0.6 s). The owner of the socket folder keeps the name
  `mux_<uuid>`; another user gets `mux_<uuid>.u<uid>` (`muxUserSuffixFor`), and `CleanupStaleMultiplexedConnections`
  finds the server of both names.
