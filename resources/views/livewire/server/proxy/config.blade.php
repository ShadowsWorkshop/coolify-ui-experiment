<div>
    <x-slot:title>
        {{ data_get_str($server, 'name')->limit(10) }} > Proxy config | Coolify
    </x-slot>

    <livewire:server.navbar :server="$server" />

    <div class="server-settings-workspace application-settings-workspace mt-4 grid w-full max-w-none min-w-0 gap-8 lg:mt-0 xl:grid-cols-[210px_minmax(0,1fr)] xl:gap-8">
        <x-server.sidebar :server="$server" activeMenu="proxy" activeSubMenu="config" />

        <div class="flex w-full min-w-0 flex-col gap-6">
            @if (! $functional)
                <x-ui.section title="Config files">
                    <x-ui.empty size="sm" icon="servers" title="No proxy to read" description="Validate this server and choose a proxy first." />
                </x-ui.section>
            @else
                @if ($server->hasPendingProxyConfiguration())
                    <x-ui.notice variant="row" tone="warning" icon="refresh" title="Restart required"
                        detail="docker-compose.yml differs from the one the proxy runs. Restart the proxy to apply it." />
                @endif

                {{-- a. Static configuration: Traefik's start options, the docker-compose.yml of the proxy. --}}
                <x-ui.section id="server-proxy-static-section" title="Static configuration"
                    info="The start options of the proxy: the docker-compose.yml that runs it. For Traefik, Coolify writes it from the Configuration page; to edit it by hand, set File management to Managed manually. The proxy needs a restart to use a change.">
                    <x-slot:actions>
                        @if ($editable)
                            <x-modal-confirmation title="Reset docker-compose.yml?" buttonTitle="Reset to defaults" submitAction="resetStatic"
                                :actions="['Reset docker-compose.yml to the default of Coolify.', 'Remove custom ports, entry points and other manual changes.']"
                                confirmationText="{{ $server->name }}" confirmationLabel="Confirm by entering the server name" shortConfirmationLabel="Server Name"
                                step2ButtonText="Reset the file" :confirmWithPassword="false" :confirmWithText="true" />
                        @endif
                        <x-ui.button size="sm" :href="route('server.proxy', ['server_uuid' => $server->uuid])" navigate>Open Configuration <x-reicon name="arrow-right" variant="duotone" class="size-3.5" /></x-ui.button>
                    </x-slot:actions>
                    @if (! $canSee)
                        <x-ui.empty size="sm" icon="file" title="Only people who can change this server see the configuration" description="The files can hold passwords and tokens." />
                    @elseif ($files === null)
                        <x-ui.empty size="sm" icon="alert-circle" title="Coolify could not read the files" description="Check the connection to the server, then refresh." />
                    @else
                        {{-- As Label management of an application: Coolify writes the file, or you edit it yourself. --}}
                        @if ($traefik)
                            <div class="mb-4 grid gap-4 sm:grid-cols-2">
                                <x-forms.listbox id="managed" label="File management" onChange="setManaged"
                                    helper="When Coolify manages the file, it writes it from the settings on the Configuration page, and your manual edits can be lost.<br><br>If you edit it yourself, be careful: a wrong file stops the proxy. The settings on the Configuration page are off then."
                                    :options="[
                                        ['value' => true, 'label' => 'Managed by Coolify (from the Configuration page)'],
                                        ['value' => false, 'label' => 'Managed manually (edit the file yourself)'],
                                    ]" />
                            </div>
                        @endif
                        @if ($editable)
                            {{-- The same file view as below, editable; the floating bar saves it. --}}
                            <form wire:submit="saveStatic" data-proxy-static-editor wire:key="proxy-static-editor">
                                <x-unsaved-bar action="saveStatic" targets="staticFile" />
                                <x-ui.files :files="['docker-compose.yml' => (string) $staticFile]" :root="$root" open="docker-compose.yml" :tree="false"
                                    editable model="staticFile" />
                            </form>
                        @elseif ($compose === null)
                            <x-ui.empty size="sm" icon="file" title="No docker-compose.yml yet" description="Coolify writes it when it starts the proxy." />
                        @else
                            {{-- The file view of the browser (n4's FileView), without the tree: no other file opens here. --}}
                            <x-ui.files :files="['docker-compose.yml' => $compose]" :root="$root" open="docker-compose.yml" :tree="false"
                                :file-actions="$traefik && $managed ? ['docker-compose.yml' => 'Read only · Managed by Coolify'] : []"
                                data-proxy-static wire:key="proxy-static-view" />
                        @endif
                    @endif
                </x-ui.section>

                {{-- b. Dynamic configuration: the files of dynamic/ in the file browser; add, edit and delete a file (the old
                     Dynamic Configurations page). The files that Coolify writes itself are Managed. --}}
                <x-ui.section id="server-proxy-dynamic-section" title="Dynamic configuration"
                    info="Routers, services and middlewares in files that the proxy loads at once, without a restart. Coolify writes coolify.yaml and the default error pages itself (Read only); add your own files here. Read-only for members: the files can hold passwords and tokens.">
                    <x-slot:actions>
                        <x-ui.button size="sm" square label="Refresh" tooltip="Refresh" wire:click="refresh" data-proxy-dynamic-refresh><x-reicon name="refresh" variant="duotone" class="size-3.5" /></x-ui.button>
                        @if ($canSee)
                            <x-ui.menu hover size="sm" label="Dynamic configuration actions" panel-class="min-w-40" data-proxy-dynamic-actions>
                                <x-slot:trigger>
                                    <x-ui.button size="sm">Actions <x-reicon name="chevron-down" class="size-3.5" /></x-ui.button>
                                </x-slot:trigger>
                                <x-ui.menu.item icon="plus" wire:click="editDynamic('')" data-proxy-dynamic-action="add">Add file</x-ui.menu.item>
                            </x-ui.menu>
                        @endif
                    </x-slot:actions>
                    @if (! $canSee)
                        <x-ui.empty size="sm" icon="file" title="Only people who can change this server see the files" description="The files can hold passwords and tokens." />
                    @elseif ($files === null)
                        <x-ui.empty size="sm" icon="alert-circle" title="Coolify could not read the files" description="Check the connection to the server, then refresh." />
                    @elseif ($dynamic === [])
                        <x-ui.empty size="sm" icon="file-content" title="No dynamic files yet" description="Add a file to extend the proxy at runtime." />
                    @else
                        @php
                            // Coolify's own files: a Managed tag; the others: Edit and Delete in the file header.
                            $managed = collect(\App\Support\ProxyConfigFiles::MANAGED)->map(fn ($path) => substr($path, 8))->all();
                            $fileActions = collect($dynamic)->mapWithKeys(fn ($content, $name) => [$name => in_array($name, $managed, true) ? 'Read only · Managed by Coolify' : [
                                ['key' => 'edit', 'label' => 'Edit '.$name, 'icon' => 'edit'],
                                ['key' => 'delete', 'label' => 'Delete '.$name, 'icon' => 'trash', 'danger' => true],
                            ]])->all();
                            $firstOwn = collect(array_keys($dynamic))->first(fn ($name) => ! in_array($name, $managed, true)) ?? array_key_first($dynamic);
                        @endphp
                        <div x-on:ui-files-action.window="if ($event.detail.action === 'edit') { $wire.editDynamic($event.detail.path) } else if ($event.detail.action === 'delete') { $wire.deleteFile = $event.detail.path; $dispatch('open-dialog', { id: 'proxy-dynamic-delete' }) }">
                            <x-ui.files :files="$dynamic" :root="$root.'/dynamic'" :open="$firstOwn" :file-actions="$fileActions"
                                data-proxy-files wire:key="proxy-dynamic-files-{{ md5(json_encode(array_keys($dynamic))) }}" />
                            <x-ui.confirm id="proxy-dynamic-delete" tone="danger" title="Delete the dynamic file?" confirm-label="Delete file"
                                description="The proxy stops using it at once. Coolify saves a version, so you can roll back to the file."
                                action="deleteDynamicFile" />
                        </div>
                    @endif
                </x-ui.section>

                {{-- c. Caddy: its pages (Traefik has them as features on Proxy › Configuration). --}}
                @if ($server->proxyType() === \App\Enums\ProxyTypes::CADDY->value)
                    <livewire:server.proxy.error-page :server="$server" wire:key="proxy-error-page-{{ $server->id }}" />
                @endif

                {{-- The editor of a dynamic file (add or edit), as the old Dynamic Configurations page. --}}
                @if ($canSee)
                    <x-ui.dialog size="xl" wire-open="editing" :title="$editFile === '' ? 'New dynamic file' : 'Edit '.$editFile"
                        description="The proxy loads it at once, without a restart.">
                        @if ($editing)
                            <livewire:server.proxy.new-dynamic-configuration :server_id="$server->id" :fileName="$editFile" :value="$editValue"
                                :newFile="$editFile === ''" :wire:key="'proxy-dynamic-editor-'.md5($editFile.'|'.$editValue)" />
                        @endif
                    </x-ui.dialog>
                @endif

            @endif
        </div>
    </div>
</div>
