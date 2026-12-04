<div>
    <x-slot:title>
        Cloud-Init Scripts | Coolify
    </x-slot>

    <x-security.settings-layout>
        <x-application.settings-section title="Cloud-init scripts"
            description="Reusable initialization scripts for cloud servers.">
        <x-slot:actions>
            @can('create', App\Models\CloudInitScript::class)
                <x-modal-input title="New Cloud-Init Script">
                    <x-slot:content>
                        <x-ui.button variant="primary">
                            <x-ui.icon name="plus" :size="14" />
                            New script
                        </x-ui.button>
                    </x-slot:content>
                    <livewire:security.cloud-init-script-form />
                </x-modal-input>
            @endcan
        </x-slot:actions>


            @if ($scripts->isEmpty())
                <x-empty title="No cloud-init scripts"
                    description="Create a script to reuse it during server provisioning."
                    icon-name="file-content" size="sm" />
            @else
                <x-ui.table columns="minmax(0,1fr) 12rem 4.5rem" label="Cloud-init scripts">
                    <x-slot:head>
                        <x-ui.table.th class="pl-11">Script</x-ui.table.th>
                        <x-ui.table.th>Last updated</x-ui.table.th>
                        <x-ui.table.th align="right">Actions</x-ui.table.th>
                    </x-slot:head>
                    @foreach ($scripts as $script)
                        @can('view', $script)
                            <x-modal-input title="Edit Cloud-Init Script" isFullWidth :wireIgnore="false" :contentClicks="false"
                                wire:key="cloud-init-script-{{ $script->id }}"
                                class="border-b border-neutral-200 last:border-b-0 dark:border-white/[0.07]">
                                <x-slot:content>
                                    <x-ui.table.row class="min-h-14 w-full text-left">
                                        <x-ui.table.cell label="Script">
                                            <div class="flex min-w-0 items-center gap-3">
                                                <x-ui.avatar :name="$script->name" icon="file-content" shape="square" aria-hidden="true" />
                                                <h3 class="min-w-0 flex-1 truncate text-[13px]! leading-4! font-semibold! text-black dark:text-fg">
                                                    {{ $script->name }}
                                                </h3>
                                            </div>
                                        </x-ui.table.cell>
                                        <x-ui.table.cell label="Last updated">
                                            <span class="text-[10px] text-neutral-400 dark:text-fg-faint">
                                                Updated {{ $script->updated_at->diffForHumans() }}
                                            </span>
                                        </x-ui.table.cell>
                                        <x-ui.table.actions>
                                            <x-ui.button variant="ghost" square size="sm" :label="'Edit '.$script->name"
                                                x-on:click="modalOpen=true">
                                                <x-ui.icon name="settings" :size="14" />
                                            </x-ui.button>
                                        </x-ui.table.actions>
                                    </x-ui.table.row>
                                </x-slot:content>
                                <livewire:security.cloud-init-script.show :cloud_init_script_uuid="$script->uuid"
                                    :modalMode="true" :key="'cloud-init-editor-'.$script->uuid" />
                            </x-modal-input>
                        @endcan
                    @endforeach
                </x-ui.table>
            @endif
        </x-application.settings-section>

    </x-security.settings-layout>
</div>
