{{-- Data display: table, stat, gauge, charts, heatmap, logs, code, diff, markdown. Owned by the data group. --}}
@php
    $servers = [
        ['name' => 'web-1', 'ip' => '10.0.0.11', 'status' => 'Running', 'cpu' => 34],
        ['name' => 'web-2', 'ip' => '10.0.0.12', 'status' => 'Running', 'cpu' => 78],
        ['name' => 'db-1', 'ip' => '10.0.0.21', 'status' => 'Degraded', 'cpu' => 93],
        ['name' => 'web-10', 'ip' => '10.0.0.20', 'status' => 'Running', 'cpu' => 5],
        ['name' => 'api', 'ip' => '-', 'status' => 'Stopped', 'cpu' => 0],
    ];
    // Server table demo (components/server-table): fixed values, nothing loads.
    $serverTable = [
        [
            'facts' => ['name' => 'web-1', 'badge' => ['state' => 'online', 'label' => 'Online', 'tone' => 'success', 'note' => null],
                'iconUrl' => asset('coolify-logo.svg'), 'description' => null, 'os' => 'Debian GNU/Linux 12 (bookworm)', 'arch' => 'aarch64',
                'patchStatus' => ['failed' => false, 'updates' => 2, 'security' => 1, 'rebootRequired' => false], 'patchCheckedAt' => 'Patches checked 2 hours ago'],
            'stats' => ['cpu' => 0.9, 'memory' => 21.5, 'disk' => 23.3, 'rx' => 7270, 'tx' => 10137],
        ],
        [
            'facts' => ['name' => 'db-1', 'badge' => ['state' => 'attention', 'label' => 'Issue', 'tone' => 'warning', 'note' => 'Proxy not running'],
                'iconUrl' => null, 'description' => 'Primary Postgres, backups every hour', 'os' => 'Ubuntu 24.04.1 LTS', 'arch' => 'x86_64',
                'patchStatus' => ['failed' => false, 'updates' => 0, 'security' => 0, 'rebootRequired' => false], 'patchCheckedAt' => 'Patches checked 1 day ago'],
            'stats' => ['cpu' => 74.2, 'memory' => 91.8, 'disk' => 64.0, 'rx' => 2411724, 'tx' => 381000],
        ],
        [
            'facts' => ['name' => 'build-2', 'badge' => ['state' => 'unreachable', 'label' => 'Unreachable', 'tone' => 'error', 'note' => null],
                'iconUrl' => null, 'description' => null, 'os' => null, 'arch' => null, 'patchStatus' => null, 'patchCheckedAt' => null],
            'stats' => [],
        ],
        [
            'facts' => ['name' => 'backup-1',
                'badge' => ['state' => 'disabled', 'label' => 'Disabled', 'tone' => 'error', 'note' => 'Coolify does not connect: unreachable 7+ days'],
                'iconUrl' => null, 'description' => 'Nightly offsite backups', 'os' => null, 'arch' => null, 'patchStatus' => null, 'patchCheckedAt' => null],
            'stats' => [],
        ],
    ];
    $heat = [];
    for ($i = 0; $i < 370; $i++) {
        $n = ($i * 7 + 3) % 11;
        if ($n > 4) {
            $heat[now()->subDays($i)->toDateString()] = $n - 4;
        }
    }
    $logLines = [
        ['time' => '2026-11-10 12:00:01', 'level' => 'info', 'text' => 'Starting container coolify-proxy'],
        ['time' => '2026-11-10 12:00:02', 'level' => 'debug', 'text' => 'Loaded 14 routes from /data/coolify/proxy/dynamic'],
        ['time' => '2026-11-10 12:00:04', 'level' => 'warn', 'text' => 'Certificate for app.example.com expires in 9 days, renewing'],
        ['time' => '2026-11-10 12:00:05', 'level' => 'error', 'text' => 'acme: error: 429 :: POST :: https://acme-v02.api.letsencrypt.org/acme/new-order :: urn:ietf:params:acme:error:rateLimited :: too many certificates already issued for this exact set of domains in the last 168 hours'],
        ['time' => '2026-11-10 12:00:06', 'level' => 'info', 'text' => 'Ready, listening on :80 and :443'],
    ];
    $compose = "services:\n  web:\n    image: nginx:1.27\n    ports:\n      - \"8080:80\"\n    environment:\n      - APP_ENV=production";
    $patch = "diff --git a/docker-compose.yml b/docker-compose.yml\nindex 3f1c2ab..8e0d9f1 100644\n--- a/docker-compose.yml\n+++ b/docker-compose.yml\n@@ -1,6 +1,7 @@\n services:\n   web:\n-    image: nginx:1.25\n+    image: nginx:1.27\n     ports:\n       - \"8080:80\"\n+    restart: unless-stopped\n diff --git a/.env.example b/.env.example\ndeleted file mode 100644\nindex 1111111..0000000\n--- a/.env.example\n+++ /dev/null\n@@ -1,2 +0,0 @@\n-APP_ENV=local\n-APP_DEBUG=true\n";
    $patch = str_replace("\n diff --git", "\ndiff --git", $patch);
    $notes = "## v4.0.0\n\nThis release adds **server gauges** and a new [component catalog](/ui).\n\n- Arc gauges on the server page\n- Usage rings on server cards\n- `x-ui.*` components\n\n> Back up your database before you upgrade.\n\n```bash\ncurl -fsSL https://cdn.coollabs.io/coolify/install.sh | bash\n```\n\n| Setting | Default |\n|---|---|\n| Metrics | Off |\n| Retention | 7 days |";
@endphp

<section id="ui-data" class="flex flex-col gap-2">
    <x-ui.section title="Data" description="Table, stat, gauge, ring, charts, heatmap, logs, code, diff, markdown." />

    {{-- Table --}}
    <x-ui.section title="Table">
        <div class="flex flex-col gap-3">

        <p class="text-xs text-neutral-500 dark:text-fg-dim">Grid table (rows rendered on the server): click a header to sort
            in the browser (Name: natural text, CPU and Created: high to low first; empty last). Drag a header edge to resize,
            or focus it and use ← →; double-click resets. Rows are links with a menu above them: ↑ ↓ Home End move between rows,
            Enter opens. Columns (<code>x-ui.table.columns</code>) hides and shows columns: Name always shows, one other
            column stays, and a sort by a hidden column goes back to Name. Widths, sort and hidden columns are kept in this
            browser. Narrow the window below 640px to see the stacked rows.</p>
        <div class="flex justify-end">
            <x-ui.table.columns table="ui-catalog-servers" />
        </div>
        <x-ui.table columns="minmax(10rem,1fr) 8rem 7rem 5rem 8rem 3rem" label="Servers" persist="ui-catalog-servers"
            sort="name-asc" min-width="640px">
            <x-slot:head>
                <x-ui.table.th column="name">Name</x-ui.table.th>
                <x-ui.table.th column="ip">IP address</x-ui.table.th>
                <x-ui.table.th column="status">Status</x-ui.table.th>
                <x-ui.table.th column="cpu" type="number" align="right">CPU</x-ui.table.th>
                <x-ui.table.th column="created" type="date">Created</x-ui.table.th>
                <x-ui.table.th align="right"><span class="sr-only">Actions</span></x-ui.table.th>
            </x-slot:head>
            @foreach ($servers as $i => $server)
                @php $created = now()->subDays([3, 40, 1, 12, 90, 7][$i % 6]); @endphp
                <x-ui.table.row link="#ui-data" link-label="Open {{ $server['name'] }}" :active="$server['name'] === 'web-2'">
                    <x-ui.table.cell label="Name" class="font-medium">{{ $server['name'] }}</x-ui.table.cell>
                    <x-ui.table.cell label="IP address" class="font-mono text-xs">{{ $server['ip'] }}</x-ui.table.cell>
                    <x-ui.table.cell label="Status">{{ $server['status'] }}</x-ui.table.cell>
                    <x-ui.table.cell label="CPU" align="right" class="tabular-nums" :sort="$server['cpu']">{{ $server['cpu'] }}%</x-ui.table.cell>
                    <x-ui.table.cell label="Created" :sort="$created->timestamp">{{ $created->diffForHumans() }}</x-ui.table.cell>
                    <x-ui.table.actions>
                        <x-table.row-actions label="Server actions">
                            <x-table.row-action>Restart</x-table.row-action>
                            <x-slot:danger>
                                <x-table.row-action class="text-red-500">Delete</x-table.row-action>
                            </x-slot:danger>
                        </x-table.row-actions>
                    </x-ui.table.actions>
                </x-ui.table.row>
            @endforeach
        </x-ui.table>

        <p class="text-xs text-neutral-500 dark:text-fg-dim">Rows in an Alpine <code>x-for</code> with a client pager: the header
            sets the page's <code>sortBy</code> (<code>model="sortBy"</code>) and the page sorts its data.</p>
        <div x-data="{
            sortBy: 'name-asc',
            rows: @js($servers),
            get sorted() {
                const [key, dir] = [this.sortBy.slice(0, this.sortBy.lastIndexOf('-')), this.sortBy.endsWith('-desc') ? -1 : 1];
                return [...this.rows].sort((a, b) => (typeof a[key] === 'number' ? a[key] - b[key] : String(a[key]).localeCompare(String(b[key]), undefined, { numeric: true })) * dir);
            },
        }">
            <x-ui.table columns="minmax(10rem,1fr) 7rem 5rem" label="Servers (Alpine)" persist="ui-catalog-servers-alpine" model="sortBy">
                <x-slot:head>
                    <x-ui.table.th column="name">Name</x-ui.table.th>
                    <x-ui.table.th column="status">Status</x-ui.table.th>
                    <x-ui.table.th column="cpu" type="number" align="right">CPU</x-ui.table.th>
                </x-slot:head>
                <template x-for="server in sorted" :key="server.name">
                    <x-ui.table.row>
                        <x-ui.table.cell label="Name" class="font-medium"><span x-text="server.name"></span></x-ui.table.cell>
                        <x-ui.table.cell label="Status"><span x-text="server.status"></span></x-ui.table.cell>
                        <x-ui.table.cell label="CPU" align="right" class="tabular-nums"><span x-text="server.cpu + '%'"></span></x-ui.table.cell>
                    </x-ui.table.row>
                </template>
            </x-ui.table>
        </div>

        <p class="text-xs text-neutral-500 dark:text-fg-dim">Server table (<code>x-server-table.head</code> and
            <code>.cells</code>, the /servers list and the dashboard): column lines (<code>lines</code>), the server icon
            (<code>x-server-icon</code>) with a status badge and the description (else "OS · architecture"), usage meters
            (<code>x-ui.meter</code>), inbound, outbound, updates and an Actions column (the star). CPU, Memory and the other
            numeric columns sort as numbers; rows without data ("—") are last. A click or Enter on the star does not open the
            row. Here the values are fixed; on the pages each row loads its own. Columns hides any column except Server and
            Actions; the "No usage" note then covers the usage columns that still show.</p>
        <div class="flex justify-end">
            <x-ui.table.columns table="ui-catalog-server-table" />
        </div>
        <x-ui.table lines columns="var(--server-table-cols)" class="server-table" label="Server table"
            persist="ui-catalog-server-table" sort="name-asc">
            <x-slot:head>
                <x-server-table.head />
            </x-slot:head>
            @foreach ($serverTable as $row)
                <x-ui.table.row link="#ui-data" link-label="Open {{ $row['facts']['name'] }}"
                    x-data="serverTableRow(null, {{ \Illuminate\Support\Js::from($row) }})">
                    <x-server-table.cells href="#ui-data">
                        <button type="button" class="list-star is-row" x-data="{ on: false }" x-bind:class="{ 'is-on': on }"
                            x-bind:aria-pressed="on ? 'true' : 'false'" x-on:click="on = !on"
                            aria-label="Add {{ $row['facts']['name'] }} to favorites (demo)">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"
                                stroke-linejoin="round" aria-hidden="true">
                                <path d="M12 3.5l2.6 5.3 5.9.9-4.3 4.1 1 5.8L12 16.9l-5.2 2.7 1-5.8-4.3-4.1 5.9-.9L12 3.5Z" />
                            </svg>
                        </button>
                    </x-server-table.cells>
                </x-ui.table.row>
            @endforeach
        </x-ui.table>

        <p class="text-xs text-neutral-500 dark:text-fg-dim">Rows as links (whole row) and a clickable row (Enter / Space).</p>
        <x-ui.table columns="minmax(10rem,1fr) 8rem" label="Projects">
            <x-slot:head>
                <x-ui.table.th>Project</x-ui.table.th>
                <x-ui.table.th align="right">Resources</x-ui.table.th>
            </x-slot:head>
            <x-ui.table.row href="#ui-data">
                <x-ui.table.cell label="Project" class="font-medium">Marketing site</x-ui.table.cell>
                <x-ui.table.cell label="Resources" align="right">4</x-ui.table.cell>
            </x-ui.table.row>
            <x-ui.table.row clickable x-data x-on:click="window.toast?.('Row clicked')">
                <x-ui.table.cell label="Project" class="font-medium">Internal tools (click)</x-ui.table.cell>
                <x-ui.table.cell label="Resources" align="right">12</x-ui.table.cell>
            </x-ui.table.row>
        </x-ui.table>

        <div class="grid gap-4 lg:grid-cols-2">
            <div class="flex flex-col gap-2">
                <p class="text-xs text-neutral-500 dark:text-fg-dim">Empty (text, and a rich empty state).</p>
                <x-ui.table columns="1fr 8rem" label="Backups">
                    <x-slot:head>
                        <x-ui.table.th>Backup</x-ui.table.th>
                        <x-ui.table.th>Size</x-ui.table.th>
                    </x-slot:head>
                    <x-ui.table.empty text="No backups yet." />
                </x-ui.table>
                <x-ui.table columns="1fr 8rem" label="Volumes">
                    <x-slot:head>
                        <x-ui.table.th>Volume</x-ui.table.th>
                        <x-ui.table.th>Mount</x-ui.table.th>
                    </x-slot:head>
                    <x-ui.table.empty>
                        <x-empty size="sm" title="No volumes" description="Add a volume to keep data between deployments." />
                    </x-ui.table.empty>
                </x-ui.table>
            </div>
            <div class="flex flex-col gap-2">
                <p class="text-xs text-neutral-500 dark:text-fg-dim">Loading (skeleton rows).</p>
                <x-ui.table columns="minmax(8rem,1fr) 6rem 5rem" label="Deployments" loading :loading-rows="4">
                    <x-slot:head>
                        <x-ui.table.th>Commit</x-ui.table.th>
                        <x-ui.table.th>Status</x-ui.table.th>
                        <x-ui.table.th align="right">Duration</x-ui.table.th>
                    </x-slot:head>
                </x-ui.table>
            </div>
        </div>

        <p class="text-xs text-neutral-500 dark:text-fg-dim">Real &lt;table&gt; (as="table"), with a footer.</p>
        <x-ui.table as="table" label="Environment variables">
            <x-slot:head>
                <x-ui.table.th sort="asc">Key</x-ui.table.th>
                <x-ui.table.th>Value</x-ui.table.th>
                <x-ui.table.th align="right"><span class="sr-only">Actions</span></x-ui.table.th>
            </x-slot:head>
            @foreach (['APP_ENV' => 'production', 'APP_URL' => 'https://app.example.com', 'DB_HOST' => 'postgres'] as $key => $value)
                <x-ui.table.row>
                    <x-ui.table.cell label="Key" class="font-mono text-xs">{{ $key }}</x-ui.table.cell>
                    <x-ui.table.cell label="Value">{{ $value }}</x-ui.table.cell>
                    <x-ui.table.actions><x-copy-button :value="$value" /></x-ui.table.actions>
                </x-ui.table.row>
            @endforeach
            <x-slot:footer><span class="text-xs text-neutral-500 dark:text-fg-dim">3 variables</span></x-slot:footer>
        </x-ui.table>
        </div>
    </x-ui.section>

    {{-- Stat --}}
    <x-ui.section title="Stat">
        <div class="flex flex-col gap-3">
        <x-ui.stat.group>
            <x-ui.stat label="Deployments" value="128" delta="+12%" hint="Last 30 days" />
            <x-ui.stat label="Failed deployments" value="7" delta="+3.1%" :good="false" hint="vs last month" />
            <x-ui.stat label="Uptime" value="99.98%" delta="0.0%" trend="flat" hint="Last 30 days" />
            <x-ui.stat label="Requests" value="15,208" delta="-4.2%" hint="Last 7 days">
                <x-slot:chart><x-ui.chart.sparkline :values="[12, 18, 14, 22, 19, 17, 15]" label="Requests, last 7 days" /></x-slot:chart>
            </x-ui.stat>
            <x-ui.stat label="Containers" loading />
            <x-ui.stat label="Backups" />
            <x-ui.stat label="Servers online" value="3/4" href="#stat">
                <x-slot:hint><span class="text-error">1 unreachable</span></x-slot:hint>
            </x-ui.stat>
        </x-ui.stat.group>
        <x-ui.stat.group variant="info">
            @foreach ([['Operating system', 'Ubuntu 24.04.1 LTS'], ['Architecture', 'x86_64'], ['Memory', '7.8 GB'], ['Docker version', '27.3.1']] as [$infoLabel, $infoValue])
                <x-ui.stat variant="info" :label="$infoLabel" :value="$infoValue">
                    <x-slot:icon>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"
                            stroke-linejoin="round"><rect x="3" y="4" width="18" height="12" rx="2" /><path d="M8 20h8M12 16v4" /></svg>
                    </x-slot:icon>
                </x-ui.stat>
            @endforeach
            <x-ui.stat variant="info" label="Uptime" loading />
        </x-ui.stat.group>
        </div>
    </x-ui.section>

    {{-- Gauge and ring --}}
    <x-ui.section title="Gauge">
        <div class="flex flex-col gap-3">
        <x-ui.gauge.group>
            <x-ui.gauge label="CPU" :value="34" caption="4 cores" />
            <x-ui.gauge label="Memory" :value="76" caption="5.9 GB of 7.8 GB" />
            <x-ui.gauge label="Disk" :value="93" />
            <x-ui.gauge label="Network" :value="42.5" :max="1000" unit="mbit" caption="1 Gbit/s link" />
        </x-ui.gauge.group>
        <p class="text-xs text-neutral-500 dark:text-fg-dim">Live (Alpine `bind`): move the slider.</p>
        <div x-data="{ v: 55 }" class="flex flex-col gap-2">
            <input type="range" min="0" max="100" x-model.number="v" class="w-64" aria-label="Gauge value">
            <x-ui.gauge.group>
                <x-ui.gauge label="Live" bind="v" caption="0 to 100" />
                <x-ui.gauge label="GB" bind="v / 100 * 16" :max="16" unit="GB" max-text="16 GB" />
            </x-ui.gauge.group>
        </div>
        <p class="text-xs text-neutral-500 dark:text-fg-dim">No data (faded row with a note).</p>
        <x-ui.gauge.group off>
            <x-ui.gauge label="CPU" />
            <x-ui.gauge label="Memory" />
            <x-ui.gauge label="Disk" />
            <x-ui.gauge label="Network" :max="1000" unit="mbit" />
            <x-ui.gauge.note>Metrics off</x-ui.gauge.note>
        </x-ui.gauge.group>

        <h3 class="text-sm font-semibold">Ring</h3>
        <x-ui.ring.group>
            <x-ui.ring label="CPU" :value="34" />
            <x-ui.ring label="Mem" :value="76" />
            <x-ui.ring label="Disk" :value="93" />
        </x-ui.ring.group>
        <x-ui.ring.group>
            <x-ui.ring label="CPU" />
            <x-ui.ring label="Mem" />
            <x-ui.ring label="Disk" />
            <x-ui.ring.note>Unreachable</x-ui.ring.note>
        </x-ui.ring.group>
        <div x-data="{ v: 72 }">
            <x-ui.ring.group>
                <x-ui.ring label="Live" bind="v" />
                <input type="range" min="0" max="100" x-model.number="v" class="w-40" aria-label="Ring value">
            </x-ui.ring.group>
        </div>
        </div>
    </x-ui.section>

    {{-- Charts --}}
    <x-ui.section title="Charts">
        <div class="flex flex-col gap-3">
        <div class="grid gap-6 lg:grid-cols-2">
            <x-ui.area-chart title="CPU" unit="%" label="Sample CPU usage" class="metric-chart"
                x-data="uiAreaChart({ lines: () => [{ key: 'cpu', name: 'CPU' }], range: () => 1800000,
                    samples: () => Array.from({ length: 30 }, (_, i) => [Date.now() - (29 - i) * 60000, 30 + 20 * Math.sin(i / 3)]) })" />
            <div class="grid gap-6">
                <x-ui.area-chart title="Memory" label="Loading" class="metric-chart" height="6rem" x-data="uiAreaChart({ ready: () => false })" />
                <x-ui.area-chart title="Network" label="No data" class="metric-chart" height="6rem" empty-text="No data for this time range."
                    x-data="uiAreaChart({ lines: () => [{ key: 'rx', name: 'Received' }], samples: () => [] })" />
            </div>
        </div>
        <div class="w-48">
            <x-ui.chart.sparkline :values="[4, 6, 5, 9, 7, 11, 10, 14]" label="Deployments per day" />
        </div>
        </div>
    </x-ui.section>

    {{-- Heatmap --}}
    <x-ui.section title="Heatmap">
        <div class="flex flex-col gap-3">
        <x-ui.heatmap :data="$heat" :end="now()->toDateString()" unit="deployments" label="Deployments" />
        <x-ui.heatmap :data="$heat" :end="now()->toDateString()" :weeks="16" unit="deployments" label="Deployments, compact"
            compact :months="false" :weekdays="false" :legend="false" />
        </div>
    </x-ui.section>

    {{-- Logs --}}
    <x-ui.section title="Logs">
        <div class="flex flex-col gap-3">
        <div x-data="{ n: 0 }">
            <x-ui.logs :lines="$logLines" label="Proxy logs">
                <x-slot:toolbar>
                    <x-ui.button variant="ghost" square label="Add a line"
                        x-on:click="n++; appendLine({ time: '2026-11-10 12:01:0' + (n % 10), level: 'info', text: 'New line ' + n })">
                        <x-reicon name="plus" class="size-3.5" />
                    </x-ui.button>
                </x-slot:toolbar>
            </x-ui.logs>
        </div>
        <x-ui.logs :lines="$logLines" label="Wrapped" wrap />
        <x-ui.logs label="Empty" empty-text="No logs yet." />
        </div>
    </x-ui.section>

    {{-- Code --}}
    <x-ui.section title="Code">
        <div class="flex flex-col gap-3">
        <p class="text-[13px]">Set <x-ui.code>APP_KEY</x-ui.code> before the first deploy, then run <x-ui.code>php artisan migrate</x-ui.code>.</p>
        <x-ui.code.block language="yaml" title="docker-compose.yml" :code="$compose" lines />
        <x-ui.code.block language="bash" :code="'docker run --rm -it -v /data/coolify:/data/coolify -e APP_ENV=production -e LONG_VALUE=' . str_repeat('x', 120) . ' ghcr.io/coollabsio/coolify:latest'" wrap />
        <x-ui.code.block :copy="false" max-height="6rem" :code="implode(PHP_EOL, array_map(fn ($i) => 'line ' . $i, range(1, 12)))" />
        </div>
    </x-ui.section>

    {{-- Diff --}}
    <x-ui.section title="Diff">
        <div class="flex flex-col gap-3">
        <x-ui.diff :patch="$patch" />
        <x-ui.diff patch="" />
        </div>
    </x-ui.section>

    {{-- Markdown --}}
    <x-ui.section title="Markdown">
        <div class="flex flex-col gap-3">
        <x-ui.markdown :source="$notes" class="max-w-2xl" />
        </div>
    </x-ui.section>
</section>
