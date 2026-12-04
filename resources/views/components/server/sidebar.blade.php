@props(['server', 'activeMenu', 'activeSubMenu' => null])

@php
    $serverRouteParameters = ['server_uuid' => $server->uuid];
    $sentinelStatus = $server->sentinelStatus();
    $proxyNotRunning = $server->proxySet() && ($server->proxy->status ?? 'unknown') !== 'running';
    $sentinelStatusStartedAt = $server->sentinel_waiting_since ?? \Illuminate\Support\Carbon::parse($server->sentinel_updated_at);
    $sentinelTimeoutSeconds = $server->sentinel_waiting_since !== null
        ? $server->firstSentinelReportTimeoutSeconds()
        : $server->waitBeforeDoingSshCheck();
    $sentinelExpiresInMilliseconds = max(
        0,
        ($sentinelStatusStartedAt->copy()->addSeconds($sentinelTimeoutSeconds)->timestamp - now()->timestamp) * 1000,
    );
    $sentinelVisible = ! $server->isSwarm() && $server->canHostResources() && auth()->user()?->can('viewSentinel', $server);
    $serverMenuItems = [
        [
            'label' => 'Overview',
            'route' => 'server.show',
            'active' => $activeMenu === 'overview',
            'icon' => 'dashboard',
            'group' => 'Overview',
        ],
        [
            'label' => 'Terminal',
            'route' => 'server.command',
            'active' => $activeMenu === 'terminal',
            'icon' => 'browser-terminal',
            'group' => 'Overview',
            'navigate' => false,
            'visible' => auth()->user()?->can('canAccessTerminal'),
            'disabled' => ! $server->isFunctional(),
        ],
        [
            'label' => 'General',
            'route' => 'server.general',
            'active' => $activeMenu === 'general',
            'icon' => 'settings',
            'group' => 'Settings',
        ],
        [
            'label' => 'Connection',
            'route' => 'server.connection',
            'active' => $activeMenu === 'connection',
            'icon' => 'bolt',
            'group' => 'Settings',
        ],
        [
            'label' => 'Cloud Token',
            'route' => 'server.cloud-provider-token',
            'active' => $activeMenu === 'cloud-provider-token',
            'icon' => 'subscription',
            'group' => 'Settings',
            'visible' => (bool) ($server->hetzner_server_id || $server->vultr_instance_id || $server->digitalocean_droplet_id || $server->hostinger_virtual_machine_id),
        ],
        [
            'label' => 'Security',
            'route' => 'server.security',
            'toggle' => true,
            'active' => $activeMenu === 'security',
            'icon' => 'shield-alert',
            'group' => 'Settings',
            'visible' => auth()->user()?->can('update', $server),
            'warning' => filled($server->settings->ssh_host_key_pending),
            'children' => [
                ['label' => 'Overview', 'route' => 'server.security', 'active' => $activeMenu === 'security' && $activeSubMenu === 'overview', 'icon' => 'widget'],
                ['label' => 'Updates', 'route' => 'server.security.patches', 'active' => $activeMenu === 'security' && $activeSubMenu === 'patches', 'icon' => 'refresh', 'visible' => $server->isFunctional()],
                ['label' => 'Automation', 'route' => 'server.security.automation', 'active' => $activeMenu === 'security' && $activeSubMenu === 'automation', 'icon' => 'bolt', 'visible' => $server->isFunctional()],
                ['label' => 'Vulnerabilities', 'route' => 'server.security.vulnerabilities', 'active' => $activeMenu === 'security' && $activeSubMenu === 'vulnerabilities', 'icon' => 'shield-alert', 'visible' => $server->isFunctional()],
                ['label' => 'Scanner', 'route' => 'server.security.scanner', 'active' => $activeMenu === 'security' && $activeSubMenu === 'scanner', 'icon' => 'search', 'visible' => $server->isFunctional()],
                ['label' => 'Login Guard', 'route' => 'server.security.login-guard', 'active' => $activeMenu === 'security' && $activeSubMenu === 'login-guard', 'icon' => 'lock'],
                ['label' => 'CA certificate', 'route' => 'server.ca-certificate', 'active' => $activeMenu === 'security' && $activeSubMenu === 'ca-certificate', 'icon' => 'shield-star'],
            ],
        ],
        [
            'label' => 'Proxy',
            'route' => $server->proxyType() === \App\Enums\ProxyTypes::TRAEFIK->value ? 'server.proxy.overview' : 'server.proxy',
            'toggle' => true,
            'active' => $activeMenu === 'proxy',
            'icon' => 'network',
            'group' => 'Platform',
            'visible' => ! $server->isSwarmWorker() && $server->canHostResources(),
            'warning' => $server->hasCurrentTraefikOutdatedInfo(),
            'disabled' => ! $server->isFunctional(),
            'tracks_proxy_configuration' => true,
            'children' => [
                ['label' => 'Overview', 'route' => 'server.proxy.overview', 'active' => $activeMenu === 'proxy' && $activeSubMenu === 'overview', 'icon' => 'widget', 'visible' => $server->proxyType() === \App\Enums\ProxyTypes::TRAEFIK->value],
                ['label' => 'Configuration', 'route' => 'server.proxy', 'active' => $activeMenu === 'proxy' && $activeSubMenu === 'configuration', 'icon' => 'settings'],
                ['label' => 'Routing', 'route' => 'server.proxy.routing', 'active' => $activeMenu === 'proxy' && $activeSubMenu === 'routing', 'icon' => 'globe', 'visible' => $server->proxySet()],
                ['label' => 'Config Files', 'route' => 'server.proxy.config', 'active' => $activeMenu === 'proxy' && $activeSubMenu === 'config', 'icon' => 'folder', 'visible' => $server->proxySet()],
                ['label' => 'TLS Certificates', 'route' => 'server.proxy.certificates', 'active' => $activeMenu === 'proxy' && $activeSubMenu === 'certificates', 'icon' => 'shield-star', 'visible' => $server->proxyType() === \App\Enums\ProxyTypes::TRAEFIK->value],
                ['label' => 'Requests', 'route' => 'server.proxy.requests', 'active' => $activeMenu === 'proxy' && $activeSubMenu === 'requests', 'icon' => 'analytics', 'visible' => $server->proxyType() === \App\Enums\ProxyTypes::TRAEFIK->value],
                ['label' => 'Errors', 'route' => 'server.proxy.errors', 'active' => $activeMenu === 'proxy' && $activeSubMenu === 'errors', 'icon' => 'alert-circle', 'visible' => $server->proxyType() === \App\Enums\ProxyTypes::TRAEFIK->value],
                ['label' => 'Metrics', 'route' => 'server.proxy.metrics', 'active' => $activeMenu === 'proxy' && $activeSubMenu === 'metrics', 'icon' => 'graph', 'visible' => $server->proxyType() === \App\Enums\ProxyTypes::TRAEFIK->value],
                ['label' => 'Logs', 'route' => 'server.proxy.logs', 'active' => $activeMenu === 'proxy' && $activeSubMenu === 'logs', 'icon' => 'file-content', 'visible' => $server->proxySet(), 'navigate' => false],
            ],
        ],
        [
            'label' => 'Swarm',
            'route' => 'server.swarm',
            'active' => $activeMenu === 'swarm',
            'icon' => 'layers',
            'group' => 'Platform',
            'visible' => $server->team->usesSwarm() && ! $server->isBuildServer() && ! $server->settings->is_cloudflare_tunnel,
        ],
        [
            // Server role, wildcard domain and build limits.
            'label' => 'Deployments',
            'route' => 'server.deployments',
            'active' => $activeMenu === 'deployments',
            'icon' => 'deploy-canvas',
            'group' => 'Platform',
        ],
        [
            'label' => 'Resources',
            'route' => 'server.resources',
            'active' => $activeMenu === 'resources',
            'icon' => 'projects',
            'group' => 'Platform',
            'disabled' => ! $server->isFunctional(),
        ],
        [
            'label' => 'GitHub Runners',
            'route' => 'server.github-runners',
            'active' => $activeMenu === 'github-runners',
            'icon' => 'play-circle',
            'group' => 'Platform',
            'visible' => ! $server->isLocalhost(),
            'beta' => true,
            'disabled' => ! $server->isFunctional(),
        ],
        [
            'label' => 'Docker',
            // The settings search opens Cleanup; in the menu, Docker only opens and closes its list.
            'route' => 'server.docker-cleanup',
            'toggle' => true,
            'active' => in_array($activeMenu, ['docker-cleanup', 'docker-images', 'registries', 'destinations', 'containers', 'volumes'], true),
            'icon' => 'docker',
            'group' => 'Operations',
            'disabled' => ! $server->isFunctional(),
            'children' => [
                ['label' => 'Cleanup', 'route' => 'server.docker-cleanup', 'active' => $activeMenu === 'docker-cleanup', 'icon' => 'broom'],
                ['label' => 'Images', 'route' => 'server.docker-images', 'active' => $activeMenu === 'docker-images', 'icon' => 'layers'],
                ['label' => 'Registries', 'route' => 'server.registries', 'active' => $activeMenu === 'registries', 'icon' => 'folder', 'visible' => auth()->user()?->can('update', $server)],
                ['label' => 'Destinations', 'route' => 'server.destinations', 'active' => $activeMenu === 'destinations', 'icon' => 'destinations'],
                ['label' => 'Containers', 'route' => 'server.containers', 'active' => $activeMenu === 'containers', 'icon' => 'box2'],
                ['label' => 'Volumes', 'route' => 'server.volumes', 'active' => $activeMenu === 'volumes', 'icon' => 'database'],
            ],
        ],
        [
            // Like Docker: a toggle that holds the monitoring pages.
            'label' => 'Observability',
            'route' => 'server.metrics',
            'toggle' => true,
            'active' => in_array($activeMenu, ['metrics', 'analytics', 'alerts', 'log-drains', 'sentinel'], true),
            // Sentinel (inside) is out of sync: the warning shows on the item.
            'tracks_sentinel_status' => true,
            'icon' => 'graph',
            'group' => 'Operations',
            'disabled' => ! $server->isFunctional(),
            'children' => [
                ['label' => 'Metrics', 'route' => 'server.metrics', 'active' => $activeMenu === 'metrics', 'icon' => 'graph'],
                ['label' => 'Analytics', 'route' => 'server.analytics', 'active' => $activeMenu === 'analytics', 'icon' => 'analytics', 'visible' => ! $server->isSwarm() && ! $server->isBuildServer()],
                // When Coolify notifies the team (disk usage today; CPU and memory later).
                ['label' => 'Alerts', 'route' => 'server.alerts', 'active' => $activeMenu === 'alerts', 'icon' => 'notifications'],
                ['label' => 'Log Drains', 'route' => 'server.log-drains', 'active' => $activeMenu === 'log-drains', 'icon' => 'file-content'],
                // Sentinel collects the metrics: its settings and its logs (were the Sentinel item).
                ['label' => 'Sentinel', 'route' => 'server.sentinel', 'active' => $activeMenu === 'sentinel' && $activeSubMenu === 'configuration', 'icon' => 'shield-star', 'visible' => $sentinelVisible],
                ['label' => 'Sentinel logs', 'route' => 'server.sentinel.logs', 'active' => $activeMenu === 'sentinel' && $activeSubMenu === 'logs', 'icon' => 'file-content', 'visible' => $sentinelVisible],
            ],
        ],
        [
            'label' => 'Transfer',
            'route' => 'server.transfer',
            'active' => $activeMenu === 'transfer',
            'icon' => 'arrow-right',
            'beta' => true,
            'group' => 'Operations',
            'visible' => ! $server->isLocalhost() && auth()->user()?->can('update', $server),
            'disabled' => ! $server->isFunctional(),
        ],
        [
            'label' => 'Danger Zone',
            'route' => 'server.delete',
            'active' => $activeMenu === 'danger',
            'icon' => 'danger',
            'group' => 'Danger Zone',
            // Coolify host (id 0) cannot be deleted. Other servers may still use
            // host.docker.internal (e.g. Lima VMs) and must keep the Danger menu.
            'visible' => ! $server->is_coolify_host,
        ],
    ];

    $serverMenuItems = collect($serverMenuItems)
        ->filter(fn (array $item): bool => $item['visible'] ?? true)
        ->values();
    $groupedServerMenuItems = $serverMenuItems->groupBy('group');
@endphp

@php
    // The main sidebar and the mobile drawer show this menu (see components/navbar.blade.php).
    registerMainNavContext(0, 'Servers', 'Back to the main menu', $server->name);
@endphp

{{-- Rendered twice: in the page (CSS hides it; it keeps the command palette items), and teleported into the main sidebar.
     Both copies keep their own warning state (proxy, Sentinel). --}}
@foreach (['page', 'main-nav'] as $placement)
@if ($placement === 'main-nav')
@teleport('#main-nav-context-0')
<div class="nav-context-menu"
    x-data="{
        proxyConfigurationPending: @js($server->hasPendingProxyConfiguration()),
        traefikOutdated: @js($server->hasCurrentTraefikOutdatedInfo()),
        proxyNotRunning: @js($proxyNotRunning),
        sentinelOutOfSync: @js($server->isSentinelEnabled() && $sentinelStatus === 'out_of_sync'),
        sentinelExpiryTimer: null,
        scheduleSentinelExpiry(delay) {
            clearTimeout(this.sentinelExpiryTimer);
            if (!this.sentinelOutOfSync) {
                this.sentinelExpiryTimer = setTimeout(() => this.sentinelOutOfSync = true, delay);
            }
        }
    }"
    x-init="scheduleSentinelExpiry(@js($sentinelExpiresInMilliseconds))"
    @proxy-configuration-state-changed.window="
        proxyConfigurationPending = $event.detail.pending;
        traefikOutdated = $event.detail.traefikOutdated;
        proxyNotRunning = $event.detail.proxyNotRunning;
    "
    @sentinel-status-changed.window="
        sentinelOutOfSync = $event.detail.outOfSync;
        scheduleSentinelExpiry($event.detail.expiresInMilliseconds);
    ">
@else
<aside class="application-settings-navigation in-main-nav min-w-0"
    data-settings-search-items="{{ json_encode(settingsSearchItems($groupedServerMenuItems, $serverRouteParameters)) }}"
    x-data="{
        proxyConfigurationPending: @js($server->hasPendingProxyConfiguration()),
        traefikOutdated: @js($server->hasCurrentTraefikOutdatedInfo()),
        proxyNotRunning: @js($proxyNotRunning),
        sentinelOutOfSync: @js($server->isSentinelEnabled() && $sentinelStatus === 'out_of_sync'),
        sentinelExpiryTimer: null,
        scheduleSentinelExpiry(delay) {
            clearTimeout(this.sentinelExpiryTimer);
            if (!this.sentinelOutOfSync) {
                this.sentinelExpiryTimer = setTimeout(() => this.sentinelOutOfSync = true, delay);
            }
        }
    }"
    x-init="scheduleSentinelExpiry(@js($sentinelExpiresInMilliseconds))"
    @proxy-configuration-state-changed.window="
        proxyConfigurationPending = $event.detail.pending;
        traefikOutdated = $event.detail.traefikOutdated;
        proxyNotRunning = $event.detail.proxyNotRunning;
    "
    @sentinel-status-changed.window="
        sentinelOutOfSync = $event.detail.outOfSync;
        scheduleSentinelExpiry($event.detail.expiresInMilliseconds);
    ">
@endif
    <nav aria-label="Server configuration sections"
        class="grid grid-cols-1 gap-0.5">
        @foreach ($groupedServerMenuItems as $groupLabel => $groupItems)
            @unless ($loop->first)
                <div class="my-2 border-t border-neutral-200 dark:border-white/[0.06]"
                    aria-hidden="true"></div>
            @endunless
            @foreach ($groupItems as $menuItem)
                @if ($menuItem['disabled'] ?? false)
                    <span wire:key="{{ $placement }}-server-settings-link-{{ str($menuItem['label'])->slug() }}"
                        class="menu-item cursor-not-allowed opacity-40" aria-disabled="true"
                        title="Validate the server connection first.">
                        <x-reicon :name="$menuItem['icon']" class="menu-item-icon" />
                        <span class="menu-item-label">{{ $menuItem['label'] }}</span>
                    </span>
                @else
                    @php
                        $toggle = $menuItem['toggle'] ?? false;
                    @endphp
                    <div class="contents" @if ($toggle) x-data="{ open: @js((bool) $menuItem['active']) }" @endif>
                    @if ($toggle)
                        <button type="button" wire:key="{{ $placement }}-server-settings-link-{{ str($menuItem['label'])->slug() }}"
                            class="menu-item w-full text-left" x-on:click="open = ! open" x-bind:aria-expanded="open ? 'true' : 'false'"
                            aria-controls="{{ $placement }}-server-menu-{{ str($menuItem['label'])->slug() }}">
                            <x-reicon :name="$menuItem['icon']" class="menu-item-icon" />
                            <span class="menu-item-label">{{ $menuItem['label'] }}</span>
                            {{-- Right side: the warning (proxy, Sentinel, host key), then the chevron. --}}
                            <span class="ml-auto flex shrink-0 items-center gap-1.5">
                                @if ($menuItem['tracks_proxy_configuration'] ?? false)
                                    <x-reicon name="alert-triangle" x-cloak
                                        x-show="proxyConfigurationPending || traefikOutdated || proxyNotRunning"
                                        class="size-3.5 shrink-0 text-orange-500 dark:text-warning" />
                                @elseif ($menuItem['tracks_sentinel_status'] ?? false)
                                    <x-reicon name="alert-triangle" x-cloak x-show="sentinelOutOfSync"
                                        class="size-3.5 shrink-0 text-orange-500 dark:text-warning" />
                                @elseif ($menuItem['warning'] ?? false)
                                    <x-reicon name="alert-triangle" class="size-3.5 shrink-0 text-orange-500 dark:text-warning" />
                                @endif
                                <x-reicon name="chevron-down" class="size-3 shrink-0 opacity-30 transition-transform" x-bind:class="open ? '' : '-rotate-90'" />
                            </span>
                        </button>
                    @else
                        <a wire:key="{{ $placement }}-server-settings-link-{{ str($menuItem['label'])->slug() }}"
                            @class([
                                'menu-item',
                                'menu-item-active' => $menuItem['active'],
                            ])
                            @if ($menuItem['navigate'] ?? true) {{ wireNavigate() }} @endif
                            href="{{ route($menuItem['route'], $serverRouteParameters) }}">
                            <x-reicon :name="$menuItem['icon']" class="menu-item-icon" />
                            <span class="menu-item-label">{{ $menuItem['label'] }}</span>
                            @if ($menuItem['tracks_proxy_configuration'] ?? false)
                                <x-reicon name="alert-triangle" x-cloak
                                    x-show="proxyConfigurationPending || traefikOutdated || proxyNotRunning"
                                    class="ml-auto size-3.5 shrink-0 text-orange-500 dark:text-warning" />
                            @elseif ($menuItem['tracks_sentinel_status'] ?? false)
                                <x-reicon name="alert-triangle" x-cloak x-show="sentinelOutOfSync"
                                    class="ml-auto size-3.5 shrink-0 text-orange-500 dark:text-warning" />
                            @elseif ($menuItem['warning'] ?? false)
                                <x-reicon name="alert-triangle"
                                    class="ml-auto size-3.5 shrink-0 text-orange-500 dark:text-warning" />
                            @elseif ($menuItem['beta'] ?? false)
                                <x-ui.badge variant="tag" tone="accent" class="ml-auto shrink-0">Beta</x-ui.badge>
                            @endif
                        </a>
                    @endif
                    @if (isset($menuItem['children']) && ($toggle || $menuItem['active']))
                        {{-- The line runs under the centre of the parent's icon (the row's 10px padding + half of the 18px icon −
                             half of the 1px line), and the sub-items start after it, as the child list of the main navigation.
                             The page rail has no icons: there it runs under the start of the label. --}}
                        <div @if ($toggle) x-show="open" x-cloak id="{{ $placement }}-server-menu-{{ str($menuItem['label'])->slug() }}" @endif
                            @class(['col-span-full grid grid-cols-1 gap-0.5 border-l border-neutral-200 pl-2 dark:border-white/[0.08]', $placement === 'main-nav' ? 'ml-[18.5px]' : 'ml-[9.5px]'])>
                            @foreach (collect($menuItem['children'])->filter(fn (array $child): bool => $child['visible'] ?? true) as $child)
                                @if (blank($child['route'] ?? null))
                                    <span wire:key="{{ $placement }}-server-settings-child-{{ str($menuItem['label'].'-'.$child['label'])->slug() }}"
                                        class="menu-item cursor-default" aria-disabled="true" title="Coming soon">
                                        <x-reicon :name="$child['icon']" class="menu-item-icon opacity-40" />
                                        <span class="menu-item-label opacity-40">{{ $child['label'] }}</span>
                                        @if ($child['soon'] ?? false)
                                            <x-ui.badge variant="tag" tone="neutral" class="ml-auto shrink-0">Soon</x-ui.badge>
                                        @endif
                                    </span>
                                    @continue
                                @endif
                                <a wire:key="{{ $placement }}-server-settings-child-{{ str($menuItem['label'].'-'.$child['label'])->slug() }}"
                                    @class(['menu-item', 'menu-item-active' => $child['active']])
                                    @if ($child['navigate'] ?? true) {{ wireNavigate() }} @endif
                                    href="{{ route($child['route'], $serverRouteParameters) }}">
                                    <x-reicon :name="$child['icon']" class="menu-item-icon" />
                                    <span class="menu-item-label">{{ $child['label'] }}</span>
                                    @if ($child['beta'] ?? false)
                                        <x-ui.badge variant="tag" tone="accent" class="ml-auto shrink-0">Beta</x-ui.badge>
                                    @endif
                                </a>
                            @endforeach
                        </div>
                    @endif
                    </div>
                @endif
            @endforeach
        @endforeach
    </nav>
@if ($placement === 'main-nav')
</div>
@endteleport
@else
</aside>
@endif
@endforeach
