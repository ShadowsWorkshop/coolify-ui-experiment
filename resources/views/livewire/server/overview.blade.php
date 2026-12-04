<div>
    @php
        $route = ['server_uuid' => $server->uuid];
        $settings = $server->settings;
        $resources = $health->resources;
        $functional = $server->isFunctional();
        $canUpdate = auth()->user()?->can('update', $server) ?? false;
        $meta = $server->server_metadata ?? [];
        $upSince = null;
        if (filled($meta['uptime_since'] ?? null)) {
            try {
                $upSince = \Illuminate\Support\Carbon::parse($meta['uptime_since']);
            } catch (\Throwable) {
                $upSince = null;
            }
        }
        $provider = match (true) {
            filled($server->hetzner_server_id) => 'Hetzner',
            filled($server->digitalocean_droplet_id) => 'DigitalOcean',
            filled($server->vultr_instance_id) => 'Vultr',
            filled($server->hostinger_virtual_machine_id) => 'Hostinger',
            default => null,
        };
        $proxyNeeded = $server->proxyType() && $server->proxyType() !== 'NONE' && ! $server->isSwarmWorker() && $server->canHostResources();
        $setupSteps = [
            ['Validate the connection', 'Coolify connects over SSH and checks Docker.', $functional, route('server.connection', $route), 'Open Connection'],
            ...($proxyNeeded ? [['Start the proxy', 'The proxy sends the traffic of your domains to the resources.', ($server->proxy->status ?? null) === 'running', route('server.proxy', $route), 'Open Proxy']] : []),
            ['Deploy a first resource', 'An application, a database or a service on this server.', $resources['total'] > 0, route('project.index'), 'Open Projects'],
        ];
        // Icon of an activity source (the From column and the details line).
        $fromIcons = ['Dashboard' => 'dashboard', 'API' => 'code', 'MCP' => 'brain', 'Webhook' => 'webhook', 'Schedule' => 'calendar', 'System' => 'servers'];
        $toneIcon = fn (string $tone): string => match ($tone) {
            'error' => 'size-4 text-error',
            'warning' => 'size-4 text-orange-500 dark:text-warning',
            'done' => 'size-4 text-success',
            default => 'size-4 text-neutral-400 dark:text-fg-faint',
        };
    @endphp

    <x-slot:title>
        {{ data_get_str($server, 'name')->limit(24) }} | Server | Coolify
    </x-slot>

    <livewire:server.navbar :server="$server" />

    <div
        class="server-settings-workspace application-settings-workspace mt-4 grid w-full max-w-none min-w-0 gap-8 lg:mt-0 xl:grid-cols-[210px_minmax(0,1fr)] xl:gap-8">
        <x-server.sidebar :server="$server" activeMenu="overview" />
        <div class="flex w-full min-w-0 flex-col gap-6" data-testid="server-overview">
            {{-- a. What needs the user: a setup checklist for a new server, else the attention list, else one line. --}}
            @if ($health->needsSetup)
                <x-ui.section id="server-setup-section" title="Set up this server"
                    info="Three steps before this server runs your resources.">
                    <x-ui.rows variant="list">
                        @foreach ($setupSteps as [$stepTitle, $stepText, $stepDone, $stepHref, $stepLink])
                            <x-ui.rows.row :title="$stepTitle" :description="$stepText" data-setup-step="{{ $stepDone ? 'done' : 'open' }}">
                                <x-slot:leading>
                                    <x-reicon :name="$stepDone ? 'check-circle' : 'alert-circle'" :class="$toneIcon($stepDone ? 'done' : 'open')" />
                                </x-slot:leading>
                                <x-slot:actions>
                                    @if ($stepDone)
                                        <span class="text-[12px] text-neutral-500 dark:text-fg-dim">Done</span>
                                    @else
                                        <x-ui.button size="sm" :href="$stepHref" navigate>{{ $stepLink }} <x-reicon name="arrow-right" class="size-3.5" /></x-ui.button>
                                    @endif
                                </x-slot:actions>
                            </x-ui.rows.row>
                        @endforeach
                    </x-ui.rows>
                </x-ui.section>
            @else
                <x-server.attention id="server-attention-section" :items="$health->items" :ignored="$health->ignored"
                    :can-update="$canUpdate" storage-key="coolify.page-size.server-attention" />
            @endif

            {{-- b. State: what Coolify runs on this server, as a chain. Server -> Docker -> Proxy and Sentinel. When a
                 part is down, the parts after it show "Unknown": their state cannot be read. --}}
            @php
                $proxyStatus = (string) data_get($server->proxy, 'status', '');
                $proxyPending = $server->proxySet() && $server->hasPendingProxyConfiguration();
                $proxyOutdated = $server->proxySet() && $server->hasCurrentTraefikOutdatedInfo();
                $sentinelState = $server->isSentinelEnabled() ? $server->sentinelStatus() : 'off';
                $serverDown = $settings->force_disabled || ! $settings->is_reachable;
                $dockerDown = $serverDown || ! $settings->is_usable;
                $unknown = fn (string $why): array => ['state' => ['Unknown', 'neutral'], 'lines' => [$why], 'muted' => true];
                $nodes = [
                    'server' => [
                        'name' => 'Host', 'icon' => 'servers', 'href' => route('server.general', $route),
                        'state' => $settings->force_disabled ? ['Disabled', 'error'] : ($settings->is_reachable ? ['Online', 'success'] : ['Unreachable', 'error']),
                        'title' => collect([$meta['os'] ?? null, $meta['arch'] ?? null, filled($meta['kernel'] ?? null) ? 'kernel '.$meta['kernel'] : null])->filter()->join(' · '),
                        'lines' => array_filter([
                            $upSince ? 'Uptime: '.$upSince->diffForHumans(['syntax' => \Carbon\CarbonInterface::DIFF_ABSOLUTE, 'parts' => 2, 'minimumUnit' => 'minute']) : null,
                        ]),
                    ],
                    'docker' => $serverDown ? ['name' => 'Docker', 'icon' => 'docker', 'href' => route('server.docker-cleanup', $route), ...$unknown('Host is not reachable')] : [
                        'name' => 'Docker', 'icon' => 'docker', 'href' => route('server.docker-cleanup', $route),
                        'state' => $settings->is_usable ? ['Running', 'success'] : ['Not ready', 'error'],
                        'lines' => array_filter([
                            collect([
                                $server->dockerVersion() ? 'Engine: '.$server->dockerVersion() : null,
                                $server->composeVersion() ? 'Compose: '.$server->composeVersion() : null,
                            ])->filter()->join(' | '),
                        ]),
                    ],
                    'proxy' => $dockerDown ? ['name' => 'Proxy', 'icon' => 'network', 'href' => route('server.proxy', $route), ...$unknown('Docker is not running')] : [
                        'name' => 'Proxy', 'icon' => 'network', 'href' => route('server.proxy', $route),
                        'state' => match (true) {
                            ! $server->proxySet() => ['None', 'neutral'],
                            $proxyStatus === 'running' && $proxyPending => ['Restart required', 'warning'],
                            $proxyStatus === 'running' && $proxyOutdated => ['Update available', 'warning'],
                            $proxyStatus === 'running' => ['Healthy', 'success'],
                            in_array($proxyStatus, ['starting', 'restarting', 'stopping'], true) => [str($proxyStatus)->headline(), 'warning'],
                            $proxyStatus === 'exited' => ['Stopped', 'error'],
                            default => [str($proxyStatus ?: 'unknown')->headline(), 'error'],
                        },
                        'lines' => [match (true) {
                            ! $server->proxySet() => 'No proxy on this server',
                            $server->proxyType() === \App\Enums\ProxyTypes::TRAEFIK->value && filled($server->detected_traefik_version) => 'Traefik: '.ltrim((string) $server->detected_traefik_version, 'v'),
                            default => str($server->proxyType())->lower()->headline()->toString(),
                        }],
                    ],
                    'sentinel' => $dockerDown ? ['name' => 'Monitoring', 'icon' => 'analytics', 'href' => route('server.sentinel', $route), ...$unknown('Docker is not running')] : [
                        'name' => 'Monitoring', 'icon' => 'analytics', 'href' => route('server.sentinel', $route),
                        'state' => match ($sentinelState) {
                            'in_sync' => ['Healthy', 'success'],
                            'waiting' => ['Starting', 'warning'],
                            'off' => ['Off', 'neutral'],
                            default => ['Not reporting', 'error'],
                        },
                        'lines' => array_filter([
                            ($sentinelVersion = \Illuminate\Support\Facades\Cache::get(\App\Models\Server::sentinelReportedVersionCacheKey($server->id))) && $sentinelState !== 'off' ? 'Sentinel: '.$sentinelVersion : 'Sentinel',
                            $sentinelState === 'off' ? 'No live metrics' : null,
                        ]),
                    ],
                ];
            @endphp
            <x-ui.section id="server-state-section" title="Core systems"
                info="What Coolify runs on this server. Docker runs on the host; the proxy and monitoring (Sentinel) run in Docker.">
                @if ($canUpdate)
                    <x-slot:actions>
                        <x-ui.button size="sm" square label="{{ $meta ? 'Refresh details' : 'Fetch server details' }}" wire:click="refreshServerMetadata" wire:loading.attr="disabled" wire:target="refreshServerMetadata" :disabled="! $functional" :tooltip="$functional ? null : 'Validate the connection first.'"><x-reicon name="refresh" variant="duotone" class="size-4" wire:loading.class="animate-spin" wire:target="refreshServerMetadata" /></x-ui.button>
                    </x-slot:actions>
                @endif
                {{-- Section 75rem or wider: one row, the cards share the width (Docker a bit more for
                     "Engine | Compose"). Narrower: two by two, so no text is cut. A container query, so the
                     sidebar width counts. --}}
                <div class="@container min-w-0">
                <div class="grid min-w-0 grid-cols-2 items-stretch gap-2 @min-[75rem]:grid-cols-[minmax(0,1fr)_minmax(0,1.25fr)_minmax(0,1fr)_minmax(0,1fr)]">
                    @foreach ($nodes as $nodeKey => $node)
                        <a href="{{ $node['href'] }}" {{ wireNavigate() }} data-state-card="{{ $nodeKey }}" @if (filled($node['title'] ?? null)) title="{{ $node['title'] }}" @endif
                            @class([
                                'flex min-w-0 items-center gap-3 rounded-xl border border-neutral-200 bg-neutral-50 p-3 transition-colors hover:border-neutral-300 dark:border-white/[0.07] dark:bg-white/[0.04] dark:hover:border-white/[0.14]',
                                'opacity-60' => $node['muted'] ?? false,
                            ])>
                            <span @class([
                                'flex size-9 shrink-0 items-center justify-center rounded-lg',
                                'bg-success/10 text-success' => $node['state'][1] === 'success',
                                'bg-warning/15 text-orange-500 dark:text-warning' => $node['state'][1] === 'warning',
                                'bg-error/10 text-error' => $node['state'][1] === 'error',
                                'bg-neutral-500/10 text-neutral-400 dark:text-fg-faint' => $node['state'][1] === 'neutral',
                            ])>
                                <x-reicon :name="$node['icon']" class="size-[18px]" />
                            </span>
                            <span class="min-w-0 flex-1">
                                <span class="block truncate text-[13px] font-medium text-neutral-950 dark:text-fg">{{ $node['name'] }}</span>
                                @foreach ($node['lines'] as $line)
                                    <span class="mt-0.5 block truncate text-[12px] text-neutral-500 dark:text-fg-dim">{{ $line }}</span>
                                @endforeach
                            </span>
                            {{-- The same status badge as the server cards and table, centered on the card height. --}}
                            <x-ui.badge class="shrink-0" :tone="$node['state'][1]">{{ $node['state'][0] }}</x-ui.badge>
                        </a>
                    @endforeach
                </div>
                </div>
            </x-ui.section>

            {{-- c. Usage: the gauges of the General page, loaded in the browser. --}}
            <x-ui.section id="server-usage-section" title="Resource usage"
                info="Live values from Sentinel. Load is the 1-minute load average against the CPU cores.">
                <x-slot:actions>
                    <x-server-usage-display :server="$server" />
                    <x-ui.button size="sm" :href="route('server.metrics', $route)" navigate>View all metrics <x-reicon name="arrow-right" class="size-3.5" /></x-ui.button>
                </x-slot:actions>
                <x-server-resource-gauges :server="$server" />
            </x-ui.section>

            {{-- d. Recent activity: deployments, Docker cleanups and server events, newest first. The shared table and
                 pager (as the Resources page); a row opens below itself for the old and new values and the details. --}}
            <x-ui.section id="server-activity-section" title="Recent activity"
                info="Deployments, Docker cleanups and changes on this server. Click a row for details.">
                @if ($activity->isEmpty())
                    <p class="text-[13px] text-neutral-500 dark:text-fg-dim">Nothing happened on this server yet.</p>
                @else
                    <x-ui.table label="Recent activity"
                        columns="9rem 9rem minmax(14rem,1fr) 7rem 7rem" class="transition-opacity"
                        wire:loading.class="opacity-50 pointer-events-none" wire:target="previousPage,nextPage,perPage">
                        <x-slot:head>
                            <x-ui.table.th class="pl-5">When</x-ui.table.th>
                            <x-ui.table.th>Who</x-ui.table.th>
                            <x-ui.table.th>What</x-ui.table.th>
                            <x-ui.table.th>Trigger</x-ui.table.th>
                            <x-ui.table.th>From</x-ui.table.th>
                        </x-slot:head>
                        @foreach ($activity as $row)
                                @php
                                    // A row opens only when it has more than the row shows (who, when and from are in the row).
                                    $hasDetails = $row['changes'] !== [] || $row['disk'] || $row['facts'] !== [] || $row['href'];
                                @endphp
                                <x-ui.table.row wire:key="activity-{{ $row['key'] }}" data-activity="{{ $row['key'] }}">
                                    {{-- "When" and the time start 20px in; the chevron sits in that space, out of the text column. --}}
                                    <x-ui.table.cell class="relative min-w-0 pl-5 text-[12px] text-neutral-600 dark:text-fg-dim" title="{{ $row['at']?->toDayDateTimeString() }}">
                                        @if ($hasDetails)
                                            <x-reicon name="chevron-down" ::class="open ? 'opacity-70' : '-rotate-90 opacity-30'" class="absolute top-1/2 left-0 size-3 -translate-y-1/2 transition" />
                                        @endif
                                        <span class="block truncate">{{ $row['at']?->diffForHumans() }}</span>
                                    </x-ui.table.cell>
                                    <x-ui.table.cell class="flex min-w-0 items-center gap-2 text-[12px] text-neutral-700 dark:text-fg">
                                        @if ($row['avatar'])
                                            <x-ui.avatar :name="$row['who']" :src="$row['avatar']['src']" :icon="$row['avatar']['icon']" :shape="$row['avatar']['shape']" :size="20" class="shrink-0" aria-hidden="true" />
                                        @endif
                                        <span class="truncate">{{ $row['who'] }}</span>
                                    </x-ui.table.cell>
                                    <x-ui.table.cell class="flex min-w-0 items-center gap-2">
                                        @if ($row['failed'])
                                            <span class="size-1.5 shrink-0 rounded-full bg-error" aria-label="Failed"></span>
                                        @endif
                                        <span @class(['shrink-0 font-medium', 'text-error' => $row['failed'], 'text-neutral-950 dark:text-fg' => ! $row['failed']])>{{ $row['what'] }}</span>
                                        @if ($row['snippet'])
                                            <span class="truncate text-neutral-500 dark:text-fg-dim">@foreach ($row['snippet'] as [$segType, $segText])<span @class([
                                                'rounded-sm px-0.5 text-error line-through decoration-error/50' => $segType === 'del',
                                                'rounded-sm bg-success/15 px-0.5 text-success' => $segType === 'ins',
                                            ])>{{ $segText }}</span>@endforeach</span>
                                        @elseif (filled($row['summary']))
                                            <span class="truncate text-neutral-500 dark:text-fg-dim">{{ $row['summary'] }}</span>
                                        @endif
                                    </x-ui.table.cell>
                                    <x-ui.table.cell class="truncate text-[12px] text-neutral-600 dark:text-fg-dim">{{ $row['trigger'] }}</x-ui.table.cell>
                                    <x-ui.table.cell class="flex min-w-0 items-center gap-1.5 text-[12px] text-neutral-600 dark:text-fg-dim">
                                        <x-reicon :name="$fromIcons[$row['from']] ?? 'servers'" class="size-4 shrink-0 opacity-70" />
                                        <span class="truncate">{{ $row['from'] }}</span>
                                    </x-ui.table.cell>
                                    @if ($hasDetails)
                                    <x-slot:details>
                                <div class="col-start-3 col-end-[-1] min-w-0 pt-1 pb-4" data-activity-details>
                                    {{-- Starts at the What column; as wide as its content (at least 28rem, at most the rest of the row). --}}
                                    <div class="w-fit max-w-full min-w-[28rem] overflow-hidden rounded-lg border border-neutral-200 dark:border-white/[0.07]">
                                        {{-- What changed: text as a word diff (removed red, added green), short values as old -> new. --}}
                                        @foreach ($row['changes'] as $change)
                                            <div class="border-b border-neutral-100 px-4 py-3 last:border-b-0 dark:border-white/[0.05]">
                                                <p class="mb-1.5 text-[11px] font-medium text-neutral-500 first-letter:uppercase dark:text-fg-dim">{{ $change['field'] }}</p>
                                                @if ($change['diff'])
                                                    <p class="text-[13px] leading-6 break-words text-neutral-800 dark:text-fg">@foreach ($change['diff'] as [$segType, $segText])<span @class([
                                                        'rounded-sm bg-error/10 px-0.5 text-error line-through decoration-error/50' => $segType === 'del',
                                                        'rounded-sm bg-success/15 px-0.5 text-success' => $segType === 'ins',
                                                    ])>{{ $segText }}</span>@endforeach</p>
                                                @else
                                                    <p class="flex flex-wrap items-center gap-2 text-[13px]">
                                                        <span class="rounded-md bg-error/10 px-1.5 py-0.5 break-all text-error line-through decoration-error/50">{{ $change['old'] }}</span>
                                                        <x-reicon name="arrow-right" class="size-3.5 text-neutral-400 dark:text-fg-faint" />
                                                        <span class="rounded-md bg-success/15 px-1.5 py-0.5 break-all text-success">{{ $change['new'] }}</span>
                                                    </p>
                                                @endif
                                            </div>
                                        @endforeach
                                        {{-- Docker cleanup: the disk before and after, with the freed part. --}}
                                        @if ($row['disk'])
                                            @php
                                                $freed = max(0, $row['disk']['before'] - $row['disk']['after']);
                                            @endphp
                                            <div class="border-b border-neutral-100 px-4 py-3 last:border-b-0 dark:border-white/[0.05]">
                                                <p class="mb-2 flex items-baseline justify-between text-[11px] font-medium text-neutral-500 dark:text-fg-dim">
                                                    <span>Disk usage</span>
                                                    <span class="text-[12px] text-neutral-800 dark:text-fg">{{ $row['disk']['before'] }}% → {{ $row['disk']['after'] }}%, <span class="text-success">freed {{ $freed }}%</span></span>
                                                </p>
                                                <div class="flex h-2 overflow-hidden rounded-full bg-neutral-200 dark:bg-white/[0.08]" role="img"
                                                    aria-label="Disk usage {{ $row['disk']['before'] }}% before, {{ $row['disk']['after'] }}% after">
                                                    <span class="h-full bg-coollabs dark:bg-brand-light" style="width: {{ min(100, $row['disk']['after']) }}%"></span>
                                                    <span class="h-full bg-success/60" style="width: {{ min(100 - min(100, $row['disk']['after']), $freed) }}%"></span>
                                                </div>
                                            </div>
                                        @endif
                                        @if ($row['facts'] !== [])
                                            <dl class="grid gap-x-4 gap-y-1.5 border-b border-neutral-100 px-4 py-3 text-[12px] last:border-b-0 dark:border-white/[0.05]" style="grid-template-columns: 6rem minmax(0, 1fr)">
                                                @foreach ($row['facts'] as [$factLabel, $factValue])
                                                    <dt class="text-neutral-500 dark:text-fg-dim">{{ $factLabel }}</dt>
                                                    <dd class="break-words whitespace-pre-line text-neutral-800 dark:text-fg">{{ $factValue }}</dd>
                                                @endforeach
                                            </dl>
                                        @endif
                                        {{-- Who, when, how. --}}
                                        <div class="flex flex-wrap items-center gap-x-4 gap-y-1 bg-neutral-50 px-4 py-2 text-[11px] text-neutral-500 dark:bg-white/[0.02] dark:text-fg-dim">
                                            <span class="inline-flex items-center gap-1.5">
                                                @if ($row['avatar'])
                                                    <x-ui.avatar :name="$row['who']" :src="$row['avatar']['src']" :icon="$row['avatar']['icon']" :shape="$row['avatar']['shape']" :size="16" aria-hidden="true" />
                                                @endif
                                                {{ $row['who'] }}
                                            </span>
                                            <span class="inline-flex items-center gap-1.5"><x-reicon name="calendar" class="size-4" />{{ $row['at']?->toDayDateTimeString() }} UTC</span>
                                            <span class="inline-flex items-center gap-1.5"><x-reicon :name="$fromIcons[$row['from']] ?? 'servers'" class="size-4" />{{ $row['trigger'] }} from {{ $row['from'] }}</span>
                                            @if ($row['href'])
                                                <a href="{{ $row['href'] }}" {{ wireNavigate() }} class="ml-auto font-medium text-neutral-800 hover:underline dark:text-fg">{{ $row['link'] }} →</a>
                                            @endif
                                        </div>
                                    </div>
                                </div>
                                    </x-slot:details>
                                    @endif
                                </x-ui.table.row>
                        @endforeach
                        <x-slot:footer>
                        <x-table-pagination :from="$activity->firstItem()" :to="$activity->lastItem()"
                            :total="$activity->total()" :current-page="$activity->currentPage()"
                            :last-page="$activity->lastPage()" wire-target="previousPage,nextPage,perPage"
                            previous-action="previousPage" next-action="nextPage">
                            <x-slot:pageSize>
                                <x-page-size-select model="perPage" livewire storage-key="coolify.page-size.server-activity" />
                            </x-slot:pageSize>
                        </x-table-pagination>
                        </x-slot:footer>
                    </x-ui.table>
                @endif
            </x-ui.section>
        </div>
    </div>
</div>
