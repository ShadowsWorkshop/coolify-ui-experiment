<div>
    <x-slot:title>
        {{ data_get_str($server, 'name')->limit(10) }} > Server Resources | Coolify
    </x-slot>

    <livewire:server.navbar :server="$server" />

    <div class="server-settings-workspace application-settings-workspace mt-4 grid w-full max-w-none min-w-0 gap-8 lg:mt-0 xl:grid-cols-[210px_minmax(0,1fr)] xl:gap-8">
        <x-server.sidebar :server="$server" activeMenu="resources" />
        <div class="application-settings-form min-w-0 w-full">
        <x-ui.section id="server-resources-section" title="Resources"
            info="The applications, databases and services that Coolify manages on this server.">
            <x-slot:actions>
                <x-table.search pill placeholder="Search resources by name" wire:model.live.debounce.300ms="search" />
                <x-ui.button size="sm" square label="Refresh statuses" wire:click="refreshStatus" wire:loading.attr="disabled" wire:target="refreshStatus"><x-reicon name="refresh" variant="duotone" class="size-4" wire:loading.class="animate-spin" wire:target="refreshStatus" /></x-ui.button>
                <x-canvas-view-toggle :views="['list' => ['List view', 'unordered-list']]"
                    :list-url="route('server.resources', ['server_uuid' => $server->uuid])"
                    :canvas-url="route('server.canvas', ['server_uuid' => $server->uuid])" />
            </x-slot:actions>

            <div class="relative">
            <div class="transition-all" wire:loading.class="pointer-events-none opacity-40 blur-[2px]"
                wire:loading.attr="inert" wire:target="search">
            @if ($resources->total() > 0)
                <x-ui.table label="Resources" class="transition-opacity"
                    wire:loading.class="opacity-50 pointer-events-none" wire:target="setSort"
                    columns="minmax(10rem,1.3fr) minmax(8rem,1fr) minmax(8rem,1fr) 8rem 9.5rem">
                    <x-slot:head>
                        <x-ui.table.th><x-ui.table.sort label="Name" asc="name_asc" desc="name_desc" action="setSort" :current="$sort" /></x-ui.table.th>
                        <x-ui.table.th><x-ui.table.sort label="Project" asc="project_asc" desc="project_desc" action="setSort" :current="$sort" /></x-ui.table.th>
                        <x-ui.table.th><x-ui.table.sort label="Environment" asc="environment_asc" desc="environment_desc" action="setSort" :current="$sort" /></x-ui.table.th>
                        <x-ui.table.th><x-ui.table.sort label="Type" asc="type_asc" desc="type_desc" action="setSort" :current="$sort" /></x-ui.table.th>
                        <x-ui.table.th><x-ui.table.sort label="Status" asc="status_asc" desc="status_desc" action="setSort" :current="$sort" /></x-ui.table.th>
                    </x-slot:head>
                    @foreach ($resources as $resource)
                        @php($resourceStatus = (string) data_get($resource, 'status', 'unknown'))
                        <x-ui.table.row wire:key="managed-{{ $resource->type() }}-{{ $resource->uuid }}">
                            <x-ui.table.cell class="flex items-center gap-2">
                                <span
                                    class="flex size-5 shrink-0 items-center justify-center overflow-hidden rounded text-neutral-500 dark:text-fg-dim">
                                    <x-resource-logo :resource="$resource" icon-class="size-3.5" />
                                </span>
                                <a class="block min-w-0 truncate text-[12px] font-medium text-neutral-950 hover:underline dark:text-fg"
                                    {{ wireNavigate() }} href="{{ $resource->link() }}">
                                    {{ $resource->name }}
                                </a>
                                @php($marker = $markers[\App\Services\ImageScan\ResourceScans::key($resource)] ?? null)
                                @if ($marker)
                                    <x-image-scan.marker :status="$marker['status']" :text="$marker['text']" :label="$marker['label']" :tooltip="$marker['tooltip']" />
                                @endif
                            </x-ui.table.cell>
                            <x-ui.table.cell label="Project" class="truncate text-[11px] text-neutral-600 dark:text-fg-dim">
                                {{ data_get($resource->project(), 'name') }}
                            </x-ui.table.cell>
                            <x-ui.table.cell label="Environment" class="truncate text-[11px] text-neutral-600 dark:text-fg-dim">
                                {{ data_get($resource, 'environment.name') }}
                            </x-ui.table.cell>
                            <x-ui.table.cell label="Type" class="text-[11px] text-neutral-600 dark:text-fg-dim">
                                {{ str($resource->type())->headline() }}
                            </x-ui.table.cell>
                            <x-ui.table.cell label="Status">
                                @if (method_exists($resource, 'stoppedAfterRestartLimit') && $resource->stoppedAfterRestartLimit())
                                    <x-application.restart-limit-warning :application="$resource" />
                                @else
                                    <x-status-badge :status="str($resourceStatus)->headline()"
                                        :type="str($resourceStatus)->contains('running')
                                            ? 'success'
                                            : (str($resourceStatus)->contains(['failed', 'exited']) ? 'error' : 'neutral')" />
                                @endif
                            </x-ui.table.cell>
                        </x-ui.table.row>
                    @endforeach
                    <x-slot:footer>
                        <x-table-pagination :from="$resources->firstItem()" :to="$resources->lastItem()"
                            :total="$resources->total()" :current-page="$resources->currentPage()"
                            :last-page="$resources->lastPage()" wire-target="previousPage,nextPage,perPage"
                            previous-action="previousPage" next-action="nextPage">
                            <x-slot:pageSize>
                                <x-page-size-select model="perPage" livewire storage-key="coolify.page-size.server-resources" />
                            </x-slot:pageSize>
                        </x-table-pagination>
                    </x-slot:footer>
                </x-ui.table>
            @else
                <div class="p-6">
                    <x-ui.empty size="sm" :title="trim($search) !== '' ? 'No matching resources' : 'No resources'"
                        :description="trim($search) !== '' ? 'Try another name or clear the search.' : 'Resources assigned to this server will appear here.'"
                        icon="projects" />
                </div>
            @endif
            </div>
                <x-table.loading target="search" text="Searching resources..." />
            </div>
        </x-ui.section>
        </div>
    </div>
</div>
