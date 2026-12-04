<div class="flex h-full flex-col">
    <x-slot:title>
        {{ $server ? $server->name.($containersView ? ' > Containers' : ' > Canvas') : 'Servers > Canvas' }} | Coolify
    </x-slot>
    @if ($server)
        {{-- Status, proxy actions and the server name dock in the top bar. --}}
        <livewire:server.navbar :server="$server" />
        {{-- Its menu shows in the main sidebar on xl (components/server/sidebar.blade.php); below xl a canvas has no room for it. --}}
        <x-server.sidebar :server="$server" :activeMenu="$containersView ? 'containers' : 'resources'" />
    @endif
    <div data-environment-canvas
        data-endpoint="{{ $server ? '/servers/'.$server->uuid.($containersView ? '/containers/canvas' : '/canvas') : '/servers/canvas' }}"
        data-team="{{ $teamId }}" data-user="{{ auth()->id() }}"
        class="relative min-h-0 flex-1" wire:ignore>
        @if ($server)
            <x-canvas-view-toggle data-ec-views on-canvas :views="['list' => ['List view', 'unordered-list']]"
                :list-url="route($containersView ? 'server.containers' : 'server.resources', ['server_uuid' => $server->uuid])"
                :canvas-url="route($containersView ? 'server.containers.canvas' : 'server.canvas', ['server_uuid' => $server->uuid])" />
        @else
            {{-- The canvas moves this group into its toolbar; the page actions come last, at the right end. --}}
            <div data-ec-views class="flex items-center gap-2">
                <x-canvas-view-toggle on-canvas
                    :list-url="route('server.index')" :canvas-url="route('server.canvas.index')" />
                @can('createAnyResource')
                    <x-ui.button variant="primary" :href="route('server.create')" navigate class="whitespace-nowrap">
                        <x-ui.icon name="plus" :size="14" />
                        New server
                    </x-ui.button>
                @endcan
            </div>
        @endif
    </div>
</div>
