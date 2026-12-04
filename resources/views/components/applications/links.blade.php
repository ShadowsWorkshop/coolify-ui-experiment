@props(['application', 'fullWidth' => false, 'compact' => false])

@php
    $hasLinks =
        (data_get($application, 'fqdn') ||
            collect(json_decode($application->docker_compose_domains))->contains(
                fn ($fqdn) => !empty(data_get($fqdn, 'domain')),
            ) ||
            data_get($application, 'previews', collect([]))->count() > 0 ||
            data_get($application, 'ports_mappings_array')) &&
        data_get($application, 'settings.is_raw_compose_deployment_enabled') !== true;

    $linkItemClasses = 'ui-menu-item listbox-option justify-start! gap-2.5!';
@endphp

<x-ui.menu hover :align="$compact ? 'start' : 'end'" label="Application links" :class="$fullWidth ? 'w-full' : ''"
    :panel-class="'' . ($fullWidth ? 'min-w-0!' : ($compact ? 'w-max! min-w-60! max-w-[min(28rem,calc(100vw-2rem))]!' : 'min-w-60! max-w-96!'))"
    x-effect="$dispatch('resource-actions-toggled', { open })">
    <x-slot:trigger>
    <button type="button" title="Open application links"
        @class([
            'app-tab shrink-0 gap-1' => !$fullWidth && !$compact,
            'button w-full justify-between' => $fullWidth,
            'inline-flex h-6 shrink-0 items-center gap-1.5 rounded-full border border-neutral-200 bg-neutral-100 px-2 text-xs font-medium leading-none text-neutral-700 dark:border-white/[0.12] dark:bg-white/[0.035] dark:text-white' => $compact,
        ])>
        <span class="inline-flex items-center gap-2">
            @unless ($compact)
                <x-reicon name="external-link" class="size-3.5 shrink-0 opacity-70" />
            @endunless
            Links
        </span>
        <span class="inline-flex transition-transform" :class="open && 'rotate-180'">
            <x-reicon name="chevron-down" class="size-3 opacity-55" />
        </span>
    </button>
    </x-slot:trigger>
        @if ($hasLinks)
            @if (data_get($application, 'gitBrancLocation'))
                <a role="menuitem" tabindex="-1" target="_blank" class="{{ $linkItemClasses }}" href="{{ $application->gitBranchLocation }}">
                    <x-git-icon git="{{ $application->source?->getMorphClass() }}" />
                    <span class="min-w-0 truncate">Git Repository</span>
                </a>
            @endif
            @if (data_get($application, 'build_pack') === 'dockercompose')
                @foreach (collect(json_decode($application->docker_compose_domains)) as $fqdn)
                    @if (data_get($fqdn, 'domain'))
                        @foreach (explode(',', data_get($fqdn, 'domain')) as $domain)
                            <a role="menuitem" tabindex="-1" class="{{ $linkItemClasses }}" target="_blank" href="{{ getFqdnWithoutPort($domain) }}">
                                <span class="deployment-badge deployment-badge-production">Production</span>
                                <span class="min-w-0 truncate">{{ getFqdnWithoutPort($domain) }}</span>
                            </a>
                        @endforeach
                    @endif
                @endforeach
            @endif
            @if (data_get($application, 'fqdn'))
                @foreach (str(data_get($application, 'fqdn'))->explode(',') as $fqdn)
                    <a role="menuitem" tabindex="-1" class="{{ $linkItemClasses }}" target="_blank" href="{{ getFqdnWithoutPort($fqdn) }}">
                        <span class="deployment-badge deployment-badge-production">Production</span>
                        <span class="min-w-0 truncate">{{ getFqdnWithoutPort($fqdn) }}</span>
                    </a>
                @endforeach
            @endif
            @if (data_get($application, 'previews', collect())->count() > 0)
                @if (data_get($application, 'build_pack') === 'dockercompose')
                    @foreach ($application->previews as $preview)
                        @foreach (collect(json_decode($preview->docker_compose_domains)) as $fqdn)
                            @if (data_get($fqdn, 'domain'))
                                @foreach (explode(',', data_get($fqdn, 'domain')) as $domain)
                                    <a role="menuitem" tabindex="-1" class="{{ $linkItemClasses }}" target="_blank"
                                        href="{{ getFqdnWithoutPort($domain) }}">
                                        <span class="deployment-badge deployment-badge-preview">PR #{{ data_get($preview, 'pull_request_id') }}</span>
                                        <span class="min-w-0 truncate">{{ getFqdnWithoutPort($domain) }}</span>
                                    </a>
                                @endforeach
                            @endif
                        @endforeach
                    @endforeach
                @else
                    @foreach (data_get($application, 'previews') as $preview)
                        @if (data_get($preview, 'fqdn'))
                            <a role="menuitem" tabindex="-1" class="{{ $linkItemClasses }}" target="_blank"
                                href="{{ getFqdnWithoutPort(data_get($preview, 'fqdn')) }}">
                                <span class="deployment-badge deployment-badge-preview">PR #{{ data_get($preview, 'pull_request_id') }}</span>
                                <span class="min-w-0 truncate">{{ getFqdnWithoutPort(data_get($preview, 'fqdn')) }}</span>
                            </a>
                        @endif
                    @endforeach
                @endif
            @endif
            @if (data_get($application, 'ports_mappings_array'))
                @foreach ($application->ports_mappings_array as $port)
                    @if ($application->destination->server->id === 0)
                        <a role="menuitem" tabindex="-1" class="{{ $linkItemClasses }}" target="_blank"
                            href="http://localhost:{{ explode(':', $port)[0] }}">
                            <span class="min-w-0 truncate">Port {{ $port }}</span>
                        </a>
                    @else
                        <a role="menuitem" tabindex="-1" class="{{ $linkItemClasses }}" target="_blank"
                            href="http://{{ formatHostForUrl($application->destination->server->ip) }}:{{ explode(':', $port)[0] }}">
                            <span class="min-w-0 truncate">{{ formatHostForUrl($application->destination->server->ip) }}:{{ explode(':', $port)[0] }}</span>
                        </a>
                        @if (count($application->additional_servers) > 0)
                            @foreach ($application->additional_servers as $server)
                                <a role="menuitem" tabindex="-1" class="{{ $linkItemClasses }}" target="_blank"
                                    href="http://{{ formatHostForUrl($server->ip) }}:{{ explode(':', $port)[0] }}">
                                    <span class="min-w-0 truncate">{{ formatHostForUrl($server->ip) }}:{{ explode(':', $port)[0] }}</span>
                                </a>
                            @endforeach
                        @endif
                    @endif
                @endforeach
            @endif
        @else
            <div class="listbox-option justify-start! cursor-default!">No links available</div>
        @endif
</x-ui.menu>
