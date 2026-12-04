@props(['application', 'currentRoute', 'flush' => false, 'navOnly' => false])

@php
    $applicationRouteParameters = [
        'project_uuid' => $application->environment->project->uuid,
        'environment_uuid' => $application->environment->uuid,
        'application_uuid' => $application->uuid,
    ];
    $server = $application->destination->server;
    $isSwarm = $server->isSwarm();
    $isComposeApp = $application->build_pack === 'dockercompose';
    $canUseTerminal = ! $isSwarm && auth()->user()?->can('canAccessTerminal');
    $is = fn (string $route): bool => $currentRoute === $route;
    $startsWith = fn (string $prefix): bool => str($currentRoute)->startsWith($prefix);

    // Like the server sidebar: groups split by a line, a toggle holds its pages (children) and opens when one is active.
    $menuItems = [
        ['label' => 'Overview', 'route' => 'project.application.overview', 'icon' => 'dashboard', 'group' => 'Overview', 'active' => $is('project.application.overview')],
        ['label' => 'Terminal', 'route' => 'project.application.command', 'icon' => 'browser-terminal', 'group' => 'Overview', 'active' => $is('project.application.command'), 'navigate' => false, 'visible' => $canUseTerminal],

        ['label' => 'Configuration', 'route' => 'project.application.configuration', 'icon' => 'settings', 'group' => 'Settings', 'active' => $is('project.application.configuration')],
        ['label' => 'Domains', 'route' => 'project.application.domains', 'icon' => 'globe', 'group' => 'Settings', 'active' => $is('project.application.domains')],
        ['label' => 'Variables & Secrets', 'keywords' => 'environment env', 'route' => 'project.application.environment-variables', 'icon' => 'variables', 'group' => 'Settings', 'active' => $is('project.application.environment-variables')],
        ['label' => 'Storage', 'route' => 'project.application.persistent-storage', 'icon' => 'storages', 'group' => 'Settings', 'toggle' => true, 'children' => [
            ['label' => 'Persistent Storage', 'route' => 'project.application.persistent-storage', 'icon' => 'storages', 'active' => $is('project.application.persistent-storage')],
            ['label' => 'Files', 'route' => 'project.application.files', 'icon' => 'folder', 'active' => $is('project.application.files'), 'beta' => true, 'visible' => $canUseTerminal],
            ['label' => 'Backups', 'route' => 'project.application.backup.index', 'icon' => 'database', 'active' => $startsWith('project.application.backup')],
        ]],
        ['label' => 'Container', 'route' => 'project.application.networks', 'icon' => 'box2', 'group' => 'Settings', 'toggle' => true, 'children' => [
            // A compose application has the networks of its compose file; swarm services are not supported.
            ['label' => 'Networks', 'route' => 'project.application.networks', 'icon' => 'destinations', 'active' => $is('project.application.networks'), 'visible' => ! $isComposeApp && ! $isSwarm],
            ['label' => 'Swarm', 'route' => 'project.application.swarm', 'icon' => 'destinations', 'active' => $is('project.application.swarm'), 'visible' => $isSwarm],
        ]],

        ['label' => 'Deployments', 'route' => 'project.application.deployment.index', 'icon' => 'deploy-canvas', 'group' => 'Deploy', 'toggle' => true, 'children' => [
            ['label' => 'History', 'route' => 'project.application.deployment.index', 'icon' => 'time-back', 'active' => $startsWith('project.application.deployment')],
            ['label' => 'Rollback', 'route' => 'project.application.rollback', 'icon' => 'history', 'active' => $is('project.application.rollback')],
            ['label' => 'Previews', 'route' => 'project.application.preview-deployments', 'icon' => 'eye', 'active' => $is('project.application.preview-deployments'), 'visible' => $application->git_based() || $application->build_pack === 'dockerimage'],
            ['label' => 'Scaling', 'route' => 'project.application.servers', 'icon' => 'servers', 'active' => $is('project.application.servers'), 'badge' => true],
            ['label' => 'Webhooks', 'route' => 'project.application.webhooks', 'icon' => 'webhook', 'active' => $is('project.application.webhooks')],
            ['label' => 'Git Source', 'route' => 'project.application.source', 'icon' => 'sources', 'active' => $is('project.application.source'), 'visible' => $application->git_based()],
        ]],
        ['label' => 'Observability', 'route' => 'project.application.logs', 'icon' => 'graph', 'group' => 'Deploy', 'toggle' => true, 'children' => [
            ['label' => 'Logs', 'route' => 'project.application.logs', 'icon' => 'unordered-list', 'active' => $is('project.application.logs')],
            ['label' => 'Metrics', 'route' => 'project.application.metrics', 'icon' => 'graph', 'active' => $is('project.application.metrics')],
            ['label' => 'Analytics', 'route' => 'project.application.analytics', 'icon' => 'analytics', 'active' => $is('project.application.analytics')],
        ]],
        ['label' => 'Security', 'route' => 'project.application.vulnerabilities', 'icon' => 'shield-alert', 'group' => 'Deploy', 'active' => $is('project.application.vulnerabilities'),
            'security' => \App\Services\ImageScan\SecurityStatus::stored($application)->status->value],

        ['label' => 'Scheduled Tasks', 'route' => 'project.application.scheduled-tasks.show', 'icon' => 'calendar', 'group' => 'Operations', 'toggle' => true, 'children' => [
            ['label' => 'Tasks', 'route' => 'project.application.scheduled-tasks.show', 'icon' => 'calendar', 'active' => $is('project.application.scheduled-tasks.show')],
            ['label' => 'Run history', 'route' => 'project.application.scheduled-tasks.runs', 'icon' => 'time-back', 'active' => $startsWith('project.application.scheduled-tasks.run')],
        ]],
        ['label' => 'Operations', 'route' => 'project.application.resource-operations', 'icon' => 'server-update', 'group' => 'Operations', 'toggle' => true, 'children' => [
            ['label' => 'Clone & Move', 'route' => 'project.application.resource-operations', 'icon' => 'server-update', 'active' => $is('project.application.resource-operations')],
            ['label' => 'Maintenance Mode', 'route' => 'project.application.maintenance', 'icon' => 'bandage', 'active' => $is('project.application.maintenance')],
        ]],

        ['label' => 'Danger Zone', 'route' => 'project.application.danger', 'icon' => 'danger', 'group' => 'Danger Zone', 'active' => $is('project.application.danger')],
    ];

    $groupedMenuItems = collect($menuItems)
        ->filter(fn (array $item): bool => $item['visible'] ?? true)
        ->map(function (array $item): array {
            if (isset($item['children'])) {
                $item['children'] = array_values(array_filter($item['children'], fn (array $child): bool => $child['visible'] ?? true));
                $item['active'] = collect($item['children'])->contains('active', true);
            }

            return $item;
        })
        ->filter(fn (array $item): bool => ! isset($item['children']) || $item['children'] !== [])
        ->groupBy('group');

    // In-page sections: shown under an active top-level page (Configuration); the command palette (⌘K) finds all of them.
    $pageSections = [
        'project.application.configuration' => array_values(array_filter([
            ['id' => 'application-details-section', 'label' => 'Identity'],
            ['id' => 'access-section', 'label' => 'Access'],
            ['id' => 'build-pipeline-section', 'label' => $application->build_pack === 'dockerimage' ? 'Image & deploy' : 'Build & deploy'],
            ['id' => 'features-section', 'label' => 'Features'],
        ])),
        'project.application.webhooks' => array_values(array_filter([
            ['id' => 'deploy-webhook-section', 'label' => 'Deploy webhook'],
            $application->git_based() ? ['id' => 'manual-git-webhooks-section', 'label' => 'Manual Git webhooks'] : null,
        ])),
        'project.application.preview-deployments' => array_values(array_filter([
            ['id' => 'preview-template-section', 'label' => 'URL template'],
            $application->build_pack === 'dockerimage' ? ['id' => 'manual-preview-section', 'label' => 'Manual preview'] : null,
            ['id' => 'preview-deployments-section', 'label' => 'Deployments'],
        ])),
        'project.application.resource-operations' => [
            ['id' => 'clone-resource-section', 'label' => 'Clone resource'],
            ['id' => 'move-resource-section', 'label' => 'Move resource'],
        ],
    ];

    $settingsSearchItems = settingsSearchItems($groupedMenuItems, $applicationRouteParameters, $pageSections);
@endphp

@php
    // The main sidebar and the mobile drawer show this menu (see components/navbar.blade.php).
    registerMainNavContext(0, 'Dashboard', 'Back to the main menu', $application->name);
@endphp

{{-- Rendered twice: in the page (CSS hides it; it keeps the command palette items), and teleported into the main sidebar.
     navOnly renders only the sidebar copy, as the parent menu of a deeper page (e.g. a backup). --}}
@foreach ($navOnly ? ['main-nav'] : ['page', 'main-nav'] as $placement)
@if ($placement === 'main-nav')
@teleport('#main-nav-context-0')
<div class="nav-context-menu">
@else
<aside @class([
    'application-settings-navigation in-main-nav min-w-0',
    'is-flush' => $flush,
]) data-settings-search-items="{{ json_encode($settingsSearchItems) }}">
@endif
    <nav aria-label="Application sections" class="grid grid-cols-1 gap-0.5">
        @foreach ($groupedMenuItems as $groupLabel => $groupItems)
            @unless ($loop->first)
                <div class="my-2 border-t border-neutral-200 dark:border-white/[0.06]" aria-hidden="true"></div>
            @endunless
            @foreach ($groupItems as $menuItem)
                @php
                    $toggle = $menuItem['toggle'] ?? false;
                    $slug = str($menuItem['label'])->slug();
                    $sections = $toggle ? [] : ($pageSections[$menuItem['route']] ?? []);
                @endphp
                <div class="contents" wire:key="{{ $placement }}-application-menu-{{ $slug }}" @if ($toggle) x-data="{ open: @js((bool) $menuItem['active']) }" @endif>
                    @if ($toggle)
                        <button type="button" class="menu-item w-full text-left" x-on:click="open = ! open"
                            x-bind:aria-expanded="open ? 'true' : 'false'" aria-controls="{{ $placement }}-application-menu-{{ $slug }}-children">
                            <x-reicon :name="$menuItem['icon']" class="menu-item-icon" />
                            <span class="menu-item-label">{{ $menuItem['label'] }}</span>
                            <span class="ml-auto flex shrink-0 items-center gap-1.5">
                                <x-reicon name="chevron-down" class="size-3 shrink-0 opacity-30 transition-transform" x-bind:class="open ? '' : '-rotate-90'" />
                            </span>
                        </button>
                    @else
                        <a @class(['menu-item', 'menu-item-active' => $menuItem['active']])
                            @if ($menuItem['navigate'] ?? true) {{ wireNavigate() }} @endif
                            href="{{ route($menuItem['route'], $applicationRouteParameters) }}">
                            <x-reicon :name="$menuItem['icon']" class="menu-item-icon" />
                            <span class="menu-item-label">{{ $menuItem['label'] }}</span>
                            <x-image-scan.security-dot :status="$menuItem['security'] ?? null" />
                        </a>
                        {{-- Sub-sections belong to the current page only; collapse them for every other item so the sidebar stays short. --}}
                        @if ($menuItem['active'] && filled($sections))
                            <div class="nav-children flex flex-col gap-0.5 py-1" x-data="{ activeSection: '' }">
                                @foreach ($sections as $section)
                                    <button type="button" class="menu-subitem"
                                        :class="activeSection === '{{ $section['id'] }}' && 'menu-subitem-active'"
                                        x-on:click="activeSection = '{{ $section['id'] }}'; history.replaceState(null, '', '#{{ $section['id'] }}'); window.scrollToSettingsSection?.('{{ $section['id'] }}')">
                                        <span class="menu-item-label text-left">{{ $section['label'] }}</span>
                                    </button>
                                @endforeach
                            </div>
                        @endif
                    @endif
                    @if ($toggle)
                        {{-- As the server sidebar: the line runs under the centre of the parent's icon in the main
                             navigation, and under the start of the label in the page rail. --}}
                        <div x-show="open" x-cloak id="{{ $placement }}-application-menu-{{ $slug }}-children"
                            @class(['col-span-full grid grid-cols-1 gap-0.5 border-l border-neutral-200 pl-2 dark:border-white/[0.08]', $placement === 'main-nav' ? 'ml-[18.5px]' : 'ml-[9.5px]'])>
                            @foreach ($menuItem['children'] as $child)
                                <a wire:key="{{ $placement }}-application-menu-{{ str($menuItem['label'].'-'.$child['label'])->slug() }}"
                                    @class(['menu-item', 'menu-item-active' => $child['active']])
                                    @if ($child['navigate'] ?? true) {{ wireNavigate() }} @endif
                                    href="{{ route($child['route'], $applicationRouteParameters) }}">
                                    <x-reicon :name="$child['icon']" class="menu-item-icon" />
                                    <span class="menu-item-label">{{ $child['label'] }}</span>
                                    @if ($child['beta'] ?? false)
                                        <x-ui.badge variant="tag" tone="accent" class="ml-auto shrink-0">Beta</x-ui.badge>
                                    @endif
                                    @if ($child['badge'] ?? false)
                                        <span class="shrink-0">
                                            <livewire:project.application.server-status-badge :application="$application"
                                                :key="$placement.'-application-server-status-'.$application->uuid" />
                                        </span>
                                    @endif
                                </a>
                            @endforeach
                        </div>
                    @endif
                </div>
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
