@php use App\Enums\ProxyTypes; @endphp

<div class="application-settings-form flex w-full flex-col gap-6">
    @if ($server->proxyType())
        @if ($part !== 'routing')
        {{-- The proxy of the server, as Connection type: the chosen one in the spotlight, the others on the switch board. --}}
        @php
            $proxyTypes = [
                'TRAEFIK' => ['label' => 'Traefik', 'line' => 'The default proxy of Coolify', 'icon' => 'network'],
                'CADDY' => ['label' => 'Caddy', 'line' => 'The Caddy integration of Coolify', 'icon' => 'shield-star'],
                'NONE' => ['label' => 'None', 'line' => 'You run your own proxy, outside Coolify', 'icon' => 'sliders'],
            ];
            $canSwitch = auth()->user()?->can('update', $server) ?? false;
        @endphp
        {{-- Traefik with its settings: the layout of the Connection page (.cx-page): this section and the sections of
             Traefik at the left, the flow of a request at the right (resources/css/ui/traefik-features.css, .tfp). --}}
        @php
            $traefikPage = $server->proxyType() === ProxyTypes::TRAEFIK->value && (auth()->user()?->can('view', $server) ?? false)
                && \App\Support\TraefikSettings::mode($server) === 'managed';
        @endphp
        @if ($traefikPage)
            <div class="cx-page tfp" data-traefik-page>
        @endif
        <x-ui.section id="server-proxy-overview-section" title="Proxy type"
            info="The reverse proxy of this server: it sends each domain to its resource and gets the HTTPS certificates. To switch, stop the proxy first; the new proxy starts with its default configuration.">
            <x-ui.type-switch :options="$proxyTypes" :value="$server->proxyType()" noun="proxy" model="'{{ $server->proxyType() }}'"
                choose="$wire.switchTo = type; $dispatch('open-dialog', { id: 'proxy-switch-confirm' })" :locked="$canSwitch ? 'false' : 'true'" data-proxy-type />
            @if ($server->proxy->last_applied_settings && $server->proxy->last_saved_settings !== $server->proxy->last_applied_settings)
                <x-ui.notice variant="row" tone="warning" icon="refresh" class="mt-4" title="Restart required" detail="The saved configuration differs from the running one. Restart the proxy to use it." />
            @elseif ($server->hasPendingProxyConfiguration())
                <x-ui.notice variant="row" tone="warning" icon="refresh" class="mt-4" title="Restart required" detail="Restart the proxy to apply TLS certificate changes." />
            @endif
        </x-ui.section>
        {{-- Traefik: its settings, right after the type (their own form: forms do not nest). Routing behavior comes last. --}}
        @if ($server->proxyType() === ProxyTypes::TRAEFIK->value)
            @can('view', $server)
                <livewire:server.proxy.traefik-configuration :server="$server" wire:key="traefik-configuration-{{ $server->id }}" />
            @endcan
        @endif
        @if ($traefikPage)
            {{-- The last section of the left column. --}}
            @if ($server->proxySet())
                <livewire:server.proxy.config-versions :server="$server" wire:key="proxy-config-versions-{{ $server->id }}" />
            @endif
            </div>
        @endif
        @if ($canSwitch)
            <x-ui.confirm id="proxy-switch-confirm" title="Switch the proxy?" confirm-label="Switch proxy" action="switchProxy"
                description="Coolify starts the new proxy with its default configuration; a custom configuration of the old proxy is not kept. Redeploy your resources after the switch when their labels are for the active proxy only." />
        @endif
        @endif
        @if ($selectedProxy !== 'NONE')
            <form wire:submit="submit" class="contents">
                <x-unsaved-bar action="submit" />

                <fieldset class="contents" wire:loading.attr="disabled"
                    wire:target="submit,resetProxyConfiguration">

                {{-- The Traefik version: notices for an unpinned, outdated or old minor version (Managed and Manual). --}}
                @if ($part !== 'routing' && $server->proxyType() === ProxyTypes::TRAEFIK->value && ($this->traefikVersionForWarning === 'latest' || $this->isTraefikOutdated || $this->newerTraefikBranchAvailable))
                    <div class="flex flex-col gap-3" data-traefik-version-notices>
                            @if ($this->traefikVersionForWarning === 'latest')
                                <x-ui.notice tone="warning" title="Unpinned Traefik version">
                                    The proxy uses the <span class="font-mono">latest</span> tag. Pin
                                    <span class="font-mono">traefik:{{ $this->latestTraefikVersion }}</span>
                                    for predictable updates.
                                </x-ui.notice>
                            @endif
                            @if ($this->isTraefikOutdated)
                                <x-ui.notice tone="warning" title="Traefik patch update available">
                                    {{ $server->detected_traefik_version ? 'Running version' : 'Configured image' }}
                                    v{{ ltrim($this->traefikVersionForWarning, 'v') }}. The latest patch
                                    for this branch is {{ $this->latestTraefikVersion }}. Test the update before applying it
                                    to production servers.
                                    <a class="font-medium underline"
                                        href="https://coolify.io/docs/core/networking/proxy/traefik/update"
                                        target="_blank">Learn how to update Traefik.</a>
                                </x-ui.notice>
                            @endif
                            @if ($this->newerTraefikBranchAvailable)
                                <x-ui.notice tone="info" title="New Traefik minor version available">
                                    {{ $this->newerTraefikBranchAvailable }} is available (latest patch:
                                    {{ $this->latestNewerTraefikVersion }}). Review the Traefik changelog for breaking
                                    changes before upgrading.
                                    <a class="font-medium underline"
                                        href="https://coolify.io/docs/core/networking/proxy/traefik/update"
                                        target="_blank">Learn how to update Traefik.</a>
                                </x-ui.notice>
                            @endif
                    </div>
                @endif

                @if ($part !== 'routing' && $server->proxyType() === 'CADDY' && $this->outdatedCaddyImage)
                    <x-server.caddy-image-outdated-callout :image="$this->outdatedCaddyImage" />
                @endif

                {{-- On Proxy › Routing (part "routing"). --}}
                @if ($part === 'routing')
                @php
                    $isTraefik = $server->proxyType() === ProxyTypes::TRAEFIK->value;
                    // The resolvers of Proxy › Configuration; while docker-compose.yml is managed manually, the name is typed.
                    $resolverNames = $isTraefik && \App\Support\TraefikSettings::mode($server) === 'managed'
                        ? collect(\App\Support\TraefikSettings::for($server)['resolvers'])->pluck('name')->push($certificateResolver)->filter()->unique()->values()
                        : null;
                @endphp
                <x-ui.section id="server-proxy-routing-section" title="Routing behavior"
                    info="What holds for every route that Coolify makes for a resource, and what a request gets when no route matches it. Traefik routes a container that has the labels of Coolify (traefik.enable=true) and is on a Docker network of Coolify; Coolify adds the labels when you deploy a resource that has a domain.">
                    <div class="grid gap-4">
                        {{-- One row: the labels of a resource | the certificate resolver | a request without a route. --}}
                        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                            <x-forms.listbox id="generateExactLabels" label="Labels of a resource"
                                helper="The labels that Coolify adds to a resource with a domain, so the proxy routes to it. For all proxies: you can switch the proxy and the routes keep working. For the active proxy only: fewer labels, but redeploy every resource after you switch the proxy."
                                onChange="instantSave" :options="[
                                    ['value' => false, 'label' => 'For Traefik and Caddy'],
                                    ['value' => true, 'label' => 'For the active proxy only'],
                                ]" />
                            @if ($isTraefik)
                                @if ($resolverNames !== null)
                                    <x-forms.listbox id="certificateResolver" label="Certificate resolver" onChange="instantSave"
                                        helper="The resolver that gets the certificates of the HTTPS routes that Coolify makes (Proxy › Configuration has the resolvers). None: Traefik uses your own certificates, for example Cloudflare Origin CA certificates in a dynamic configuration file. Redeploy the resources to apply a change."
                                        :options="[...$resolverNames->map(fn ($name) => ['value' => $name, 'label' => $name])->all(), ['value' => null, 'label' => 'None: your own certificates']]" />
                                @else
                                    <x-forms.input canGate="update" :canResource="$server" placeholder="letsencrypt"
                                        id="certificateResolver" label="Certificate resolver"
                                        helper="The resolver of your docker-compose.yml that gets the certificates of the HTTPS routes that Coolify makes. Empty: Traefik uses your own certificates. Redeploy the resources to apply a change." />
                                @endif
                            @endif
                            <x-forms.listbox id="unknown" label="A request without a route" onChange="saveUnknown"
                                helper="What a visitor gets for a hostname that no route has, and for a resource that is stopped, deploying or unhealthy. An error page: a page that you can change, with status 503. A redirect: the browser goes to your URL. The plain answer of the proxy: 404 from Traefik, with no page."
                                :options="[
                                    ['value' => 'page', 'label' => 'An error page (503)'],
                                    ['value' => 'redirect', 'label' => 'A redirect to a URL'],
                                    ['value' => 'plain', 'label' => 'The plain answer of the proxy'],
                                ]" />
                        </div>
                        @if ($unknown === 'redirect')
                            <x-forms.input canGate="update" :canResource="$server" placeholder="https://example.com" id="redirectUrl" label="Redirect URL"
                                helper="Every request without a route goes to this URL. Empty: the error page shows." />
                        @elseif ($unknown === 'page' && ! $server->isSwarm())
                            {{-- Traefik: the Error page feature opens; Caddy has the pages on Config Files. --}}
                            <x-ui.notice variant="row" tone="accent" icon="file" title="Visitors get the error page"
                                :detail="$isTraefik ? 'Change it in Proxy › Configuration.' : 'Change it in Config Files.'" data-proxy-error-page-link>
                                <x-slot:action>
                                    <x-ui.button size="sm" :href="$isTraefik ? route('server.proxy', ['server_uuid' => $server->uuid, 'feature' => 'errorpage']) : route('server.proxy.config', ['server_uuid' => $server->uuid]).'#server-proxy-error-page-section'" navigate>Change the page <x-reicon name="arrow-right" variant="duotone" class="size-3.5" /></x-ui.button>
                                </x-slot:action>
                            </x-ui.notice>
                        @endif
                    </div>
                </x-ui.section>
                @endif

                </fieldset>
            </form>

        @elseif($part === 'routing')
        @elseif($selectedProxy === 'NONE')
            <x-ui.section title="Custom proxy"
                helper="Coolify will not manage a reverse proxy for this server.">
                <x-ui.notice tone="info" title="Custom proxy selected">
                    Configure and operate the proxy outside Coolify.
                </x-ui.notice>
            </x-ui.section>
        @else
            <x-ui.section title="Proxy configuration"
                helper="Choose the reverse proxy implementation for this server.">
                @can('update', $server)
                    <div class="grid gap-3 lg:grid-cols-3">
                        @foreach ([
                            ['value' => 'NONE', 'title' => 'Custom', 'description' => 'Manage the proxy outside Coolify.'],
                            ['value' => 'TRAEFIK', 'title' => 'Traefik', 'description' => 'Use the default Coolify proxy.'],
                            ['value' => 'CADDY', 'title' => 'Caddy', 'description' => 'Use the Coolify Caddy integration.'],
                        ] as $proxyOption)
                            <x-ui.button variant="none" wire:click="selectProxy('{{ $proxyOption['value'] }}')"
                                class="rounded-lg p-4 text-left ring-1 ring-neutral-200 transition-colors hover:bg-neutral-50 dark:ring-white/[0.08] dark:hover:bg-white/[0.02]">
                                <p class="text-sm font-medium text-neutral-950 dark:text-fg">
                                    {{ $proxyOption['title'] }}
                                </p>
                                <p class="mt-1 text-xs leading-5 text-neutral-500 dark:text-fg-dim">
                                    {{ $proxyOption['description'] }}
                                </p>
                            </x-ui.button>
                        @endforeach
                    </div>
                @else
                    <x-ui.notice tone="danger" title="Insufficient permissions">
                        You do not have permission to select a proxy for this server.
                    </x-ui.notice>
                @endcan
            </x-ui.section>
        @endif
        {{-- Caddy, and Traefik with a docker-compose.yml managed by hand: one column, so the versions come last. --}}
        @if ($part !== 'routing' && ! $traefikPage && $server->proxySet())
            @can('view', $server)
                <livewire:server.proxy.config-versions :server="$server" wire:key="proxy-config-versions-{{ $server->id }}" />
            @endcan
        @endif
    @elseif ($part !== 'routing')
        <x-ui.section title="Proxy configuration"
            helper="Choose the reverse proxy implementation for this server.">
            @can('update', $server)
                <div class="grid gap-3 lg:grid-cols-3">
                    @foreach ([
                        ['value' => 'NONE', 'title' => 'Custom', 'description' => 'Manage the proxy outside Coolify.'],
                        ['value' => 'TRAEFIK', 'title' => 'Traefik', 'description' => 'Use the default Coolify proxy.'],
                        ['value' => 'CADDY', 'title' => 'Caddy', 'description' => 'Use the Coolify Caddy integration.'],
                    ] as $proxyOption)
                        <x-ui.button variant="none" wire:click="selectProxy('{{ $proxyOption['value'] }}')"
                            class="rounded-lg p-4 text-left ring-1 ring-neutral-200 transition-colors hover:bg-neutral-50 dark:ring-white/[0.08] dark:hover:bg-white/[0.02]">
                            <p class="text-sm font-medium text-neutral-950 dark:text-fg">{{ $proxyOption['title'] }}</p>
                            <p class="mt-1 text-xs leading-5 text-neutral-500 dark:text-fg-dim">
                                {{ $proxyOption['description'] }}
                            </p>
                        </x-ui.button>
                    @endforeach
                </div>
            @endcan
        </x-ui.section>
    @endif
</div>
