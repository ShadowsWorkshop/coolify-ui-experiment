<div>
    @if ($resource->getMorphClass() === 'App\Models\Application')
        {{-- Scaling: how the application runs (one container, replicas on one server, or several servers; replicas and
             several servers do not go together), the settings of that way, and the servers in one table (primary
             first) with a dialog to add one. resources/css/ui/scaling.css --}}
        @php
            $isCompose = $resource->build_pack === 'dockercompose';
            $serverReason = $resource->additionalServersUnavailableReason(ignoreReplicas: true);
            $replicaReason = $resource->replicasUnavailableReason();
            $primaryName = data_get($resource, 'destination.server.name');
            $modes = [
                'single' => ['label' => 'One container', 'line' => "One container on {$primaryName}.", 'icon' => 'box2'],
                'replicas' => ['label' => 'Replicas', 'line' => "Several containers on {$primaryName}. The proxy shares the requests.", 'icon' => 'layers'],
                'servers' => ['label' => 'Several servers', 'line' => 'One container on each server. The DNS shares the requests.', 'icon' => 'servers'],
            ];
            $needsImage = $resource->additional_networks->isNotEmpty() && str($resource->docker_registry_image_name)->isEmpty();
            $rows = collect([[
                'primary' => true,
                'network' => $resource->destination,
                'server' => $resource->destination->server,
                // The status column holds the primary server; the status accessor mixes in the other servers.
                'status' => (string) $resource->getRawOriginal('status'),
            ]])->merge($resource->additional_networks->map(fn ($network) => [
                'primary' => false,
                'network' => $network,
                'server' => $network->server,
                'status' => (string) data_get($network, 'pivot.status'),
            ]));
            $canUpdate = auth()->user()->can('update', $resource);
            $canDeploy = auth()->user()->can('deploy', $resource);
            $canAdd = $canUpdate && $mode === 'servers' && ! $serverReason && ! $isCompose;
            $configurationUrl = route('project.application.configuration', [
                'project_uuid' => data_get($resource, 'environment.project.uuid'),
                'environment_uuid' => data_get($resource, 'environment.uuid'),
                'application_uuid' => $resource->uuid,
            ]);
        @endphp

        <div class="flex flex-col gap-6">
            @unless ($isCompose)
                <x-ui.section id="scaling-section" title="Scaling"
                    info="Run more containers to take more requests and to keep the application up when one container stops. Replicas run on one server; several servers run one container each. The two do not go together. A change starts with the next deploy.">
                    <x-ui.type-switch :options="$modes" :value="$mode" noun="mode" model="$wire.mode"
                        choose="$wire.chooseMode(type)" :locked="$canUpdate ? 'false' : 'true'" data-scaling-mode />
                </x-ui.section>
            @endunless

            @if ($mode === 'replicas' && ! $isCompose)
                {{-- Replicas: the number of containers and how the proxy shares the requests between them, with the
                     controls of the Load balancer of a proxy route (route-editor, .tfr and .f2b classes). One form,
                     saved with the unsaved bar. --}}
                @php
                    $isCaddy = $resource->destination?->server?->proxyType() === \App\Enums\ProxyTypes::CADDY->value;
                    $check = '<svg viewBox="0 0 12 12" fill="none"><path d="m2.6 6.2 2.2 2.2 4.6-4.8" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"/></svg>';
                @endphp
                <form wire:submit="saveReplicas" class="contents">
                    @can('update', $resource)
                        <x-unsaved-bar action="saveReplicas" targets="replicas,balancer.strategy,balancer.sticky,balancer.sticky_max_age,balancer.passive_failures,balancer.passive_window" />
                    @endcan
                    <x-ui.section id="replicas-section" title="Replicas configuration"
                        info="Each container gets the same image, variables and volumes. The proxy sends each request to one of the running containers, and a deploy replaces them all after they pass the health check. Changes start with the next deploy.">
                        <fieldset class="tfr-section sc-replicas" @cannot('update', $resource) disabled @endcannot data-replicas-form>
                            <div class="tfr-group">
                                <div class="tfr-row">
                                    <x-forms.input id="replicas" type="number" min="2" max="{{ \App\Models\Application::MAX_REPLICAS }}" label="Containers"
                                        helper="The number of containers on {{ $primaryName }}, 2 to {{ \App\Models\Application::MAX_REPLICAS }}." />
                                </div>
                                @if ($resource->persistentStorages()->exists())
                                    <p class="sc-note !mt-0"><x-reicon name="info-circle" class="size-3.5 shrink-0" />All containers use the same volumes. Use replicas only when the application can share its files, for example not with an SQLite database.</p>
                                @endif
                            </div>
                            <div class="tfr-group f2b">
                                <x-ui.field label="How the proxy picks a container" group
                                    :helper="$isCaddy ? 'Caddy has no Fastest: it uses the least busy container. A sticky cookie takes the place of the choice.' : null">
                                    <div class="f2b-presets tfr-strategies">
                                        @foreach (\App\Support\ReplicaBalancer::STRATEGIES as $strategyKey => [$strategyName, $strategyLine, $strategyIcon])
                                            <button type="button" class="f2b-preset" data-replica-strategy="{{ $strategyKey }}" x-on:click="$wire.balancer.strategy = '{{ $strategyKey }}'"
                                                x-bind:aria-pressed="($wire.balancer.strategy || 'wrr') === '{{ $strategyKey }}' ? 'true' : 'false'">
                                                <span class="cxm f2b-tile" aria-hidden="true"><x-reicon :name="$strategyIcon" variant="duotone" /></span>
                                                <span class="f2b-text"><b>{{ $strategyName }}</b><span>{{ $strategyLine }}</span></span>
                                                <span class="f2b-check" aria-hidden="true">{!! $check !!}</span>
                                            </button>
                                        @endforeach
                                    </div>
                                </x-ui.field>
                            </div>
                            <div class="tfr-group">
                                <p class="tfr-sub">Keep a visitor on one container</p>
                                <div class="tfr-row">
                                    <x-forms.listbox id="balancer.sticky" label="Sticky sessions"
                                        helper="A cookie keeps a visitor on the same container, for apps that keep the login or a cart in memory. Off: each request can go to another container."
                                        :options="[['value' => false, 'label' => 'Off'], ['value' => true, 'label' => 'On, with a cookie']]" />
                                    @unless ($isCaddy)
                                        <div x-show="$wire.balancer.sticky" x-cloak>
                                            @include('livewire.server.proxy.route-editor-preset', ['model' => 'balancer.sticky_max_age', 'label' => 'Keep the cookie',
                                                'helper' => 'How long the visitor stays on the same container. Session: until the browser closes.', 'presets' => [0 => 'Session', 3600 => '1 hour', 86400 => '1 day', 2592000 => '30 days'], 'unit' => 'seconds', 'min' => 1, 'max' => 31536000])
                                        </div>
                                    @endunless
                                </div>
                            </div>
                            <div class="tfr-group">
                                <p class="tfr-sub">Take out a container that fails</p>
                                <div class="tfr-row">
                                    @include('livewire.server.proxy.route-editor-preset', ['model' => 'balancer.passive_failures', 'label' => 'After failed requests',
                                        'helper' => 'The proxy takes a container out when this many requests to it fail one after the other (no connection, or a 5xx answer). Off: it keeps sending requests.',
                                        'presets' => [0 => 'Off', 1 => '1', 3 => '3', 5 => '5'], 'unit' => 'requests', 'min' => 1, 'max' => 100])
                                    <div x-show="Number($wire.balancer.passive_failures) > 0" x-cloak>
                                        @include('livewire.server.proxy.route-editor-preset', ['model' => 'balancer.passive_window', 'label' => 'Within, and out for',
                                            'helper' => 'The failures must come within this time; then the container stays out for the same time.', 'presets' => [10 => '10 s', 30 => '30 s', 60 => '1 min'], 'unit' => 'seconds', 'min' => 1, 'max' => 3600])
                                    </div>
                                </div>
                            </div>
                        </fieldset>
                    </x-ui.section>
                </form>
            @endif

            <x-ui.section id="servers-section" :title="$mode === 'servers' ? 'Servers' : 'Server'"
                :info="$mode === 'servers' ? 'Each server runs one container behind its own proxy. Point the DNS of the domains (or a load balancer) at every server. The primary server builds the image; the other servers pull it from the registry.' : 'The server the application runs on. To change it, use Several servers: add the new server, make it primary, then remove the old one.'">
                @if ($canAdd)
                    <x-slot:actions>
                        <x-ui.button size="sm" x-on:click="$wire.addServerDialog = true"><x-reicon name="plus" class="size-3.5" />Add server</x-ui.button>
                    </x-slot:actions>
                @endif

                @if ($needsImage)
                    <x-callout type="warning" title="Set a registry image" class="mb-4">
                        The other servers pull the image that the primary server builds. Set a Docker registry image in
                        <a class="underline" href="{{ $configurationUrl }}#build-pipeline-section" {{ wireNavigate() }}>Build &amp; deploy</a>,
                        then deploy.
                    </x-callout>
                @endif

                <x-ui.table label="Servers" columns="minmax(12rem,1.2fr) 8rem minmax(8rem,1fr) minmax(8rem,1fr) 3rem" min-width="680px">
                    <x-slot:head>
                        <x-ui.table.th>Server</x-ui.table.th>
                        <x-ui.table.th>Status</x-ui.table.th>
                        <x-ui.table.th>IP address</x-ui.table.th>
                        <x-ui.table.th>Network</x-ui.table.th>
                        <x-ui.table.th align="right"><span class="sr-only">Actions</span></x-ui.table.th>
                    </x-slot:head>
                    @foreach ($rows as $row)
                        @php
                            $server = $row['server'];
                            $network = $row['network'];
                            $status = str($row['status']);
                            $isRunning = $status->startsWith('running');
                            [$statusLabel, $statusTone] = match (true) {
                                $status->isEmpty() && ! $row['primary'] => ['Not deployed', 'neutral'],
                                $status->contains('unhealthy') => ['Unhealthy', 'warning'],
                                $isRunning => ['Running', 'success'],
                                $status->startsWith('degraded') => ['Degraded', 'warning'],
                                $status->startsWith(['starting', 'restarting']) => [$status->before(':')->headline()->value(), 'warning'],
                                $status->startsWith('exited') => ['Stopped', 'neutral'],
                                default => ['Unknown', 'neutral'],
                            };
                        @endphp
                        <x-ui.table.row wire:key="scaling-{{ $server->id }}-{{ $network->id }}" data-scaling-server="{{ $server->name }}">
                            <x-ui.table.cell class="min-w-0">
                                <span class="flex min-w-0 items-center gap-2">
                                    <a href="{{ route('server.show', ['server_uuid' => $server->uuid]) }}" {{ wireNavigate() }} class="sc-link truncate font-medium">{{ $server->name }}</a>
                                    @if ($row['primary'] && $rows->count() > 1)
                                        <x-ui.badge variant="tag" tone="accent" title="Builds the image and takes the deployments first">Primary</x-ui.badge>
                                    @endif
                                </span>
                            </x-ui.table.cell>
                            <x-ui.table.cell label="Status"><x-ui.badge variant="tag" dot :tone="$statusTone">{{ $statusLabel }}</x-ui.badge></x-ui.table.cell>
                            <x-ui.table.cell label="IP address" class="min-w-0"><span class="truncate tabular-nums">{{ $server->ip }}</span></x-ui.table.cell>
                            <x-ui.table.cell label="Network" class="min-w-0"><span class="truncate">{{ $network->network }}</span></x-ui.table.cell>
                            <x-ui.table.actions class="justify-end">
                                <x-ui.menu hover label="Server actions" panel-class="w-52! min-w-52!">
                                    <x-slot:trigger>
                                        <x-ui.button variant="ghost" square size="sm" label="Actions of {{ $server->name }}"><x-reicon name="dots-horizontal" class="size-4" /></x-ui.button>
                                    </x-slot:trigger>
                                    <x-ui.menu.item icon="servers" :href="route('server.show', ['server_uuid' => $server->uuid])">Open server</x-ui.menu.item>
                                    @if ($canDeploy && $rows->count() > 1)
                                        <x-ui.menu.item icon="play-circle" wire:click="redeploy({{ $network->id }}, {{ $server->id }})">Deploy to this server</x-ui.menu.item>
                                    @endif
                                    @if ($canUpdate && ! $row['primary'])
                                        <x-ui.menu.item icon="shield-star" wire:click="promote({{ $network->id }}, {{ $server->id }})">Make primary</x-ui.menu.item>
                                    @endif
                                    @if (($canDeploy && $isRunning && $rows->count() > 1) || ($canUpdate && ! $row['primary']))
                                        <x-slot:danger>
                                            @if ($canDeploy && $isRunning && $rows->count() > 1)
                                                <x-ui.menu.item icon="stop" danger wire:click="stop({{ $server->id }})">Stop on this server</x-ui.menu.item>
                                            @endif
                                            @if ($canUpdate && ! $row['primary'])
                                                <x-ui.menu.item icon="trash" danger @click="document.getElementById('scaling-remove-{{ $network->id }}')?.click()">Remove</x-ui.menu.item>
                                            @endif
                                        </x-slot:danger>
                                    @endif
                                </x-ui.menu>
                                @if ($canUpdate && ! $row['primary'])
                                    <span class="hidden" aria-hidden="true">
                                        <x-modal-confirmation title="Remove {{ $server->name }}?" isErrorButton buttonTitle="Remove"
                                            submitAction="removeServer({{ $network->id }},{{ $server->id }})"
                                            :actions="['The application stops on this server.', 'Coolify no longer deploys it there.']"
                                            confirmationText="{{ $server->name }}" confirmationLabel="Enter the server name to confirm"
                                            shortConfirmationLabel="Server name">
                                            <x-slot:trigger><button id="scaling-remove-{{ $network->id }}" type="button"></button></x-slot:trigger>
                                        </x-modal-confirmation>
                                    </span>
                                @endif
                            </x-ui.table.actions>
                        </x-ui.table.row>
                    @endforeach
                </x-ui.table>

                @if ($isCompose)
                    <p class="sc-note"><x-reicon name="info-circle" class="size-3.5 shrink-0" />Docker Compose applications run on one server, with one container per service.</p>
                @elseif ($mode === 'servers' && $serverReason)
                    <p class="sc-note"><x-reicon name="info-circle" class="size-3.5 shrink-0" />{{ $serverReason }}</p>
                @elseif ($mode === 'servers' && $rows->count() === 1 && $canAdd)
                    <p class="sc-note"><x-reicon name="info-circle" class="size-3.5 shrink-0" />Add a server: the application starts on it with the next deploy.</p>
                @endif
            </x-ui.section>

            @if ($canAdd)
                <x-ui.dialog size="md" wire-open="addServerDialog" title="Add a server" flush
                    description="The application also runs on the server after the next deploy.">
                    <div x-data="{ q: '', get words() { return this.q.toLowerCase().split(/[\s-]+/).filter(Boolean) }, hit(text) { return this.words.every((w) => text.includes(w)) } }" class="flex flex-col">
                        @if ($networks->count() > 6)
                            <div class="sc-search">
                                <x-reicon name="search" class="size-4 shrink-0 text-neutral-400 dark:text-fg-faint" />
                                <input type="search" x-model="q" placeholder="Search servers" aria-label="Search servers"
                                    x-init="$watch('open', (v) => v && $nextTick(() => $el.focus()))" />
                            </div>
                        @endif
                        @forelse ($networks as $network)
                            @php $mismatch = $resource->proxyMismatchReason($network->server); @endphp
                            <div class="sc-pick" wire:key="scaling-pick-{{ $network->id }}"
                                data-search="{{ strtolower($network->server->name.' '.$network->server->ip.' '.$network->network) }}"
                                x-show="hit($el.dataset.search)">
                                <span class="sc-pick-icon"><x-reicon name="servers" class="size-4" /></span>
                                <div class="min-w-0 flex-1">
                                    <p class="truncate text-sm font-medium text-black dark:text-fg">{{ $network->server->name }}</p>
                                    <p class="truncate text-xs text-neutral-500 dark:text-fg-dim">{{ $network->server->ip }} · Network {{ $network->network }}</p>
                                </div>
                                @if ($mismatch)
                                    <x-ui.badge variant="tag" tone="warning" title="{{ $mismatch }}">Other proxy</x-ui.badge>
                                @else
                                    <x-ui.button size="sm" wire:click="addServer({{ $network->id }}, {{ $network->server->id }})"
                                        loading-target="addServer({{ $network->id }}, {{ $network->server->id }})">Add</x-ui.button>
                                @endif
                            </div>
                        @empty
                            <x-empty size="sm" title="No servers to add"
                                description="Every usable server already runs this application. Add a server in Servers first."
                                icon-name="servers" />
                        @endforelse
                        @if ($networks->isNotEmpty())
                            <p class="sc-none" x-cloak
                                x-show="words.length && ! [...$root.querySelectorAll('[data-search]')].some((r) => hit(r.dataset.search))">No server matches.</p>
                        @endif
                    </div>
                </x-ui.dialog>
            @endif
        </div>
    @else
        {{-- Databases and services are single-server only; match the application primary card without multi-server UI. --}}
        @php
            $primaryStatus = str($resource->realStatus());
            $primaryStatusType = match (true) {
                $primaryStatus->startsWith('running') => 'success',
                $primaryStatus->startsWith('exited') => 'error',
                $primaryStatus->startsWith(['starting', 'restarting']) => 'warning',
                default => 'neutral',
            };
            $primaryStatusLabel = $primaryStatus->before(':')->headline()->value() ?: 'Unknown';
        @endphp

        <div class="flex flex-col gap-6">
            <x-application.settings-section id="primary-server-section" title="Primary server"
                helper="The server and network used by this resource.">
                <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                    <div class="flex min-w-0 items-center gap-3">
                        <div
                            class="flex size-10 shrink-0 items-center justify-center rounded-lg bg-neutral-100 text-neutral-500 ring-1 ring-neutral-200 dark:bg-white/[0.025] dark:text-fg-dim dark:ring-white/[0.07]">
                            <x-reicon name="servers" class="size-5" />
                        </div>
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <h4 class="truncate text-sm font-semibold text-black dark:text-fg">
                                    {{ data_get($resource, 'destination.server.name') }}
                                </h4>
                                <x-ui.badge variant="tag" tone="accent">Primary</x-ui.badge>
                            </div>
                            <p class="mt-1 flex flex-wrap items-center gap-1.5 text-[13px] text-neutral-500 dark:text-fg-dim">
                                <span>Network</span>
                                <x-ui.code>{{ data_get($resource, 'destination.network') }}</x-ui.code>
                            </p>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center gap-2 sm:justify-end">
                        <x-ui.button href="{{ route('server.show', ['server_uuid' => data_get($resource, 'destination.server.uuid')]) }}" navigate>Open server</x-ui.button>
                        @if (method_exists($resource, 'stoppedAfterRestartLimit'))
                            <x-application.restart-limit-warning :application="$resource" />
                        @endif
                        @if ($primaryStatus->startsWith('running'))
                            <x-status.running :status="$primaryStatus->value()" />
                        @elseif ($primaryStatus->startsWith(['starting', 'restarting']))
                            <x-status.restarting :status="$primaryStatus->value()" />
                        @elseif ($primaryStatus->startsWith('exited'))
                            <x-status.stopped :status="$primaryStatus->value()" />
                        @else
                            <x-status-badge :status="$primaryStatusLabel" :type="$primaryStatusType" />
                        @endif
                    </div>
                </div>
            </x-application.settings-section>
        </div>
    @endif
</div>
