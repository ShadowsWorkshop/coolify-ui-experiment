<div>
    <x-slot:title>Server Variables | Coolify</x-slot>

    <x-shared-variables.layout>
        <div class="w-full" x-data="{
            search: '',
            viewMode: localStorage.getItem('shared-variables-servers-view') || 'grid',
            matches(values) {
                const query = this.search.trim().toLowerCase();
                return !query || values.some(value => String(value || '').toLowerCase().includes(query));
            }
        }">
            @if ($servers->isEmpty())
                <x-empty title="No servers yet" description="Add a server before creating server-wide variables." icon-name="servers" />
            @else
                <x-shared-variables.view-controls label="servers" storage-key="shared-variables-servers-view" />

                <div x-cloak x-show="viewMode === 'grid'" class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    @foreach ($servers as $server)
                        <x-ui.card x-show="matches({{ Js::from([$server->name, $server->description, $server->ip]) }})"
                            :name="$server->name" :description="$server->description ?: $server->ip" icon="servers"
                            :href="route('shared-variables.server.show', ['server_uuid' => $server->uuid])">
                            <x-slot:pinned>
                                <x-status-badge :status="$server->isFunctional() ? 'Reachable' : 'Validation required'" :type="$server->isFunctional() ? 'success' : 'warning'" />
                            </x-slot:pinned>
                        </x-ui.card>
                    @endforeach
                </div>

                <x-ui.table x-show="viewMode === 'list'" columns="1rem minmax(0,1fr) auto" :collapse="false" label="Servers">
                    @foreach ($servers as $server)
                        <x-ui.table.row x-show="matches({{ Js::from([$server->name, $server->description, $server->ip]) }})"
                            :href="route('shared-variables.server.show', ['server_uuid' => $server->uuid])">
                            <x-ui.table.cell><x-reicon name="servers" class="size-4 text-neutral-500 dark:text-fg-dim" /></x-ui.table.cell>
                            <x-ui.table.cell class="min-w-0"><div class="truncate text-[13px] font-medium">{{ $server->name }}</div><div class="truncate text-[11px] text-neutral-500 dark:text-fg-faint">{{ $server->description ?: $server->ip }}</div></x-ui.table.cell>
                            <x-ui.table.cell><x-status-badge :status="$server->isFunctional() ? 'Reachable' : 'Validation required'" :type="$server->isFunctional() ? 'success' : 'warning'" /></x-ui.table.cell>
                        </x-ui.table.row>
                    @endforeach
                </x-ui.table>
            @endif
        </div>
    </x-shared-variables.layout>
</div>
