@props([
    'server',
    'proxyStatus' => null,
    'showSentinelStatus' => false,
    // App\Support\ServerHealth; the server navbar passes it, so its two badges share one check.
    'health' => null,
])

@php
    $health ??= \App\Support\ServerHealth::for($server, $proxyStatus);
    $serverReachable = $server->isFunctional();
    $proxyConfigurationPending = $server->proxySet() && $server->hasPendingProxyConfiguration();
    $traefikUpdateAvailable = $server->proxySet() && $server->hasCurrentTraefikOutdatedInfo();
    $proxyUpdateAvailable = $proxyConfigurationPending || $traefikUpdateAvailable;
    $proxyNeedsAttention = $server->proxySet()
        && (! in_array($proxyStatus, ['running'], true) || $proxyUpdateAvailable);
    $proxyStatusLabel = match (true) {
        $proxyConfigurationPending => 'Restart required',
        $traefikUpdateAvailable => 'Update available',
        default => str($proxyStatus ?: 'unknown')->headline(),
    };
    $sentinelStatus = $server->sentinelStatus();
    $sentinelStatusLabel = match ($sentinelStatus) {
        'waiting' => 'Waiting for first report',
        'in_sync' => 'In sync',
        default => 'Out of sync',
    };
    $summaryLabel = $health->label();
    $summaryType = $health->tone();
    $serverLabel = match ($health->state()) {
        'transferred' => 'Transferred',
        'disabled' => 'Disabled',
        'setup' => 'Not validated',
        default => $serverReachable ? 'Reachable' : 'Unreachable',
    };
    $resources = $health->resources;
@endphp

<div class="relative shrink-0" x-data="{ open: false }" @click.outside="open = false"
    @keydown.escape.window="open = false">
    <x-status-badge as="button" dynamic @click="open = !open" x-bind:aria-expanded="open" aria-haspopup="menu"
        class="cursor-pointer" data-server-health="{{ $health->state() }}">
        <span @class([
            'size-1.5 shrink-0 rounded-full',
            'bg-success' => $summaryType === 'success',
            'bg-warning' => $summaryType === 'warning',
            'bg-error' => $summaryType === 'error',
            'bg-neutral-400 dark:bg-fg-faint' => $summaryType === 'neutral',
        ])></span>
        <span class="truncate">{{ $summaryLabel }}</span>
        <span class="inline-flex transition-transform" :class="open && 'rotate-180'">
            <x-reicon name="chevron-down" class="size-3 opacity-55" />
        </span>
    </x-status-badge>

    <div x-cloak x-show="open" x-transition.origin.top.left
        class="listbox-panel top-8! right-auto! left-0! z-[90]! w-64! min-w-64!" role="menu">
        <div class="flex items-center gap-1 px-3 py-2 text-[11px] font-medium text-neutral-400 dark:text-fg-faint">
            <span>System status</span>
            @if ($server->proxySet() && auth()->user()?->can('manageProxy', $server))
                <x-ui.button variant="ghost" square label="Refresh status" class="size-5 disabled:cursor-wait"
                    wire:click="checkProxyStatus" wire:loading.attr="disabled" wire:target="checkProxyStatus">
                    <x-reicon name="refresh" class="size-3" wire:loading.class="animate-spin" wire:target="checkProxyStatus" />
                </x-ui.button>
            @endif
        </div>
        <div class="listbox-option cursor-default! gap-2.5!">
            <span @class([
                'size-1.5 shrink-0 rounded-full',
                'bg-success' => $serverReachable,
                'bg-warning' => ! $serverReachable && $health->state() === 'setup',
                'bg-error' => ! $serverReachable && $health->state() !== 'setup',
            ])></span>
            <span class="flex-1">Server</span>
            <span>{{ $serverLabel }}</span>
        </div>
        @if ($server->proxySet())
            <a href="{{ route('server.proxy', ['server_uuid' => $server->uuid]) }}" {{ wireNavigate() }}
                class="listbox-option gap-2.5!" @click="open = false" role="menuitem">
                <span @class([
                    'size-1.5 shrink-0 rounded-full',
                    'bg-success' => $proxyStatus === 'running' && ! $proxyUpdateAvailable,
                    'bg-warning' => $proxyNeedsAttention && ($proxyUpdateAvailable || in_array($proxyStatus, ['starting', 'restarting', 'stopping'], true)),
                    'bg-error' => $proxyNeedsAttention && ! $proxyUpdateAvailable && ! in_array($proxyStatus, ['starting', 'restarting', 'stopping'], true),
                ])></span>
                <span class="flex-1">Proxy</span>
                <span>{{ $proxyStatusLabel }}</span>
            </a>
        @endif
        @if ($showSentinelStatus)
            <a href="{{ route('server.sentinel', ['server_uuid' => $server->uuid]) }}" {{ wireNavigate() }}
                class="listbox-option gap-2.5!" @click="open = false" role="menuitem">
                <span @class([
                    'size-1.5 shrink-0 rounded-full',
                    'bg-success' => $sentinelStatus === 'in_sync',
                    'bg-neutral-400 dark:bg-fg-faint' => $sentinelStatus === 'waiting',
                    'bg-warning' => $sentinelStatus === 'out_of_sync',
                ])></span>
                <span class="flex-1">Sentinel</span>
                <span>{{ $sentinelStatusLabel }}</span>
            </a>
        @endif
        @if ($serverReachable)
            <a href="{{ route('server.resources', ['server_uuid' => $server->uuid]) }}" {{ wireNavigate() }}
                class="listbox-option gap-2.5!" @click="open = false" role="menuitem">
                <span @class([
                    'size-1.5 shrink-0 rounded-full',
                    'bg-success' => $resources['total'] > 0 && $resources['running'] === $resources['total'],
                    'bg-warning' => $resources['running'] !== $resources['total'],
                    'bg-neutral-400 dark:bg-fg-faint' => $resources['total'] === 0,
                ])></span>
                <span class="flex-1">Resources</span>
                <span>{{ $resources['total'] === 0 ? 'None yet' : $resources['running'].' of '.$resources['total'].' running' }}</span>
            </a>
        @endif
        @if ($health->items !== [])
            <a href="{{ route('server.show', ['server_uuid' => $server->uuid]) }}" {{ wireNavigate() }}
                class="listbox-option gap-2.5! border-t border-neutral-200 dark:border-white/[0.06]" @click="open = false" role="menuitem">
                <x-reicon name="alert-triangle" class="size-3 shrink-0 text-orange-500 dark:text-warning" />
                <span class="flex-1">See required actions</span>
                <span>{{ count($health->items) }}</span>
            </a>
        @endif
    </div>
</div>
