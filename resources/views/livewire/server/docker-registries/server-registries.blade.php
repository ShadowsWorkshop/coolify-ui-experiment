@php
    // Docker Hub is a row as every registry: "Not logged in" is fine there, public images need no login.
    $visibleRows = array_values($registries);
@endphp
{{-- $single: on the page of one server the section is "Registries"; on the Registries page of all servers it is the server. --}}
<x-ui.section :title="$single ? 'Registries' : $server->name" :href="$single ? null : route('server.show', ['server_uuid' => $server->uuid])"
    :info="$single ? 'The registry logins of this server and the resources that pull from each registry. Coolify reads them from the Docker config that deployments use. Log in here, or run docker login on the server.' : null">
    @unless ($single)
        <x-slot:media><x-ui.icon name="servers" :size="16" /></x-slot:media>
    @endunless
    <x-slot:actions>
        <x-ui.button size="sm" square label="Refresh registries" wire:click="loadRegistries" wire:loading.attr="disabled" wire:target="loadRegistries"><x-reicon name="refresh" variant="duotone" class="size-4" wire:loading.class="animate-spin" wire:target="loadRegistries" /></x-ui.button>
        @if ($server->isFunctional())
            <x-modal-input title="Add a registry"
                subtitle="Log in to a registry on {{ $server->name }}, or add one that needs no login.">
                <x-slot:content><x-ui.button>Add registry</x-ui.button></x-slot:content>
                <livewire:server.docker-registries.login :server="$server"
                    :key="'registry-login-'.$server->uuid" />
            </x-modal-input>
        @endif
    </x-slot:actions>

    @if ($error)
        <x-ui.notice tone="error" class="m-3">{{ $error }}</x-ui.notice>
    @endif

    @if (empty($visibleRows))
        @unless ($error)
            <x-ui.empty minimal title="Not logged in to any registry, and no resource on this server uses a private registry host." />
        @endunless
    @else
        <x-ui.table label="Registries on {{ $server->name }}" min-width="760px"
            columns="minmax(0,1fr) 9rem minmax(0,1fr) 4.5rem">
            <x-slot:head>
                <x-ui.table.th class="pl-5">Registry</x-ui.table.th>
                <x-ui.table.th>Status</x-ui.table.th>
                <x-ui.table.th>Used by</x-ui.table.th>
                <x-ui.table.th align="right">Actions</x-ui.table.th>
            </x-slot:head>
            @foreach ($visibleRows as $row)
                @php
                    $usedByCount = count($row['used_by']);
                    $usedBySummary = collect($row['used_by'])->countBy('type')
                        ->map(fn (int $count, string $type) => $count.' '.Str::plural(strtolower($type), $count))
                        ->implode(' · ');
                @endphp
                <x-ui.table.row wire:key="{{ $server->uuid }}-{{ $row['registry'] }}" data-registry="{{ $row['registry'] }}">
                    <x-ui.table.cell label="Registry" class="relative min-w-0 pl-5 text-[12px] font-medium text-neutral-950 dark:text-fg">
                        <x-reicon name="chevron-down" ::class="open ? 'opacity-70' : '-rotate-90 opacity-30'" class="absolute top-1/2 left-0 size-3 -translate-y-1/2 transition-transform" />
                        <span class="block truncate">{{ $row['registry'] }}</span>
                    </x-ui.table.cell>
                    <x-ui.table.cell label="Status">
                        @if ($row['logged_in'] && ($loginChecks[$row['registry']]['ok'] ?? true) === false)
                            <x-ui.badge variant="tag" dot tone="error" :title="$loginChecks[$row['registry']]['message']">Login failed</x-ui.badge>
                        @elseif ($row['no_auth'])
                            <x-ui.badge variant="tag" dot tone="success" title="Added without a login: the registry needs none.">No login needed</x-ui.badge>
                        @elseif ($row['logged_in'])
                            <x-ui.badge variant="tag" dot tone="success">{{ $row['source'] === 'credHelpers' ? 'Credential helper' : 'Logged in' }}</x-ui.badge>
                        @elseif ($error)
                            <x-ui.badge variant="tag" dot>Unknown</x-ui.badge>
                        @else
                            <x-ui.badge variant="tag" dot :tone="$row['registry'] === 'docker.io' ? 'neutral' : 'warning'"
                                :title="$row['registry'] === 'docker.io' ? 'Public images need no login. Log in for private images or higher pull limits.' : null">Not logged in</x-ui.badge>
                        @endif
                    </x-ui.table.cell>
                    <x-ui.table.cell label="Used by" class="truncate text-[12px] text-neutral-600 dark:text-fg-dim">
                        {{ $usedByCount === 0 ? 'Nothing on this server' : $usedBySummary }}
                    </x-ui.table.cell>
                    <x-ui.table.actions>
                        @if ($row['no_auth'])
                            <x-table.row-actions label="Registry actions">
                                <x-slot:danger>
                                    <x-modal-confirmation title="Remove {{ $row['registry'] }}?" buttonFullWidth
                                        submitAction="logout({{ $row['registry'] }})" :actions="[
                                            'Removes '.$row['registry'].' from the Docker config of '.$server->name.'.',
                                        ]" :confirmWithText="false" :confirmWithPassword="false">
                                        <x-slot:trigger>
                                            <x-table.row-action>Remove</x-table.row-action>
                                        </x-slot:trigger>
                                    </x-modal-confirmation>
                                </x-slot:danger>
                            </x-table.row-actions>
                        @elseif ($row['logged_in'] && $row['source'] === 'auths')
                            <x-table.row-actions label="Registry actions">
                                <x-table.row-action wire:click="testLogin({{ \Illuminate\Support\Js::from($row['registry']) }})" wire:loading.attr="disabled"
                                    wire:target="testLogin" title="Run docker login with the saved credentials">Test</x-table.row-action>
                                <x-modal-input title="Edit login for {{ $row['registry'] }}"
                                    subtitle="Runs docker login on {{ $server->name }} again. The new values replace the old login.">
                                    <x-slot:content>
                                        <x-table.row-action>Edit</x-table.row-action>
                                    </x-slot:content>
                                    <livewire:server.docker-registries.login :server="$server" :editRegistry="$row['registry']"
                                        :currentUsername="$row['username']"
                                        :key="'registry-edit-'.$server->uuid.'-'.$row['registry']" />
                                </x-modal-input>
                                <x-slot:danger>
                                    <x-modal-confirmation title="Delete the login for {{ $row['registry'] }}?" buttonFullWidth
                                        submitAction="logout({{ $row['registry'] }})" :actions="[
                                            'Runs docker logout on '.$server->name.' and removes the saved credentials.',
                                            'The server can no longer pull private images from this registry.',
                                            'Deployments that need this registry fail until you log in again.',
                                        ]" :confirmWithText="false" :confirmWithPassword="false">
                                        <x-slot:trigger>
                                            <x-table.row-action>Delete</x-table.row-action>
                                        </x-slot:trigger>
                                    </x-modal-confirmation>
                                </x-slot:danger>
                            </x-table.row-actions>
                        @elseif ($row['logged_in'])
                            <x-ui.button wire:click="testLogin(@js($row['registry']))" loading-target="testLogin"
                                title="Run docker login with the saved credentials">Test</x-ui.button>
                        @elseif (! $error && $server->isFunctional())
                            <x-modal-input title="Log in to {{ $row['registry'] }}"
                                subtitle="Runs docker login on {{ $server->name }}.">
                                <x-slot:content><x-ui.button size="sm">Log in</x-ui.button></x-slot:content>
                                <livewire:server.docker-registries.login :server="$server" :presetRegistry="$row['registry']"
                                    :key="'registry-login-'.$server->uuid.'-'.$row['registry']" />
                            </x-modal-input>
                        @endif
                    </x-ui.table.actions>
                    <x-slot:details>
                        <div class="col-start-1 col-end-[-1] min-w-0 pt-1 pb-4 pl-5" data-registry-details>
                            <x-ui.table label="Resources that use {{ $row['registry'] }}" columns="minmax(12rem,1fr) minmax(12rem,1.2fr) 8rem">
                                <x-slot:head>
                                    <x-ui.table.th>Resource</x-ui.table.th>
                                    <x-ui.table.th>Image</x-ui.table.th>
                                    <x-ui.table.th>Type</x-ui.table.th>
                                </x-slot:head>
                                @forelse ($row['used_by'] as $user)
                                    <x-ui.table.row wire:key="{{ $server->uuid }}-{{ $row['registry'] }}-{{ $loop->index }}">
                                        <x-ui.table.cell class="truncate text-[12px] font-medium text-neutral-950 dark:text-fg">
                                            @if ($user['link'])
                                                <a href="{{ $user['link'] }}" {{ wireNavigate() }} class="hover:underline">{{ $user['name'] }}</a>
                                            @else
                                                {{ $user['name'] }}
                                            @endif
                                        </x-ui.table.cell>
                                        <x-ui.table.cell label="Image" class="truncate text-[12px] text-neutral-600 dark:text-fg-dim" title="{{ $user['image'] ?? '' }}">{{ $user['image'] ?? '–' }}</x-ui.table.cell>
                                        <x-ui.table.cell label="Type" class="truncate text-[12px] text-neutral-600 dark:text-fg-dim">{{ $user['type'] }}</x-ui.table.cell>
                                    </x-ui.table.row>
                                @empty
                                    <x-ui.table.empty text="No resource on this server pulls from this registry." />
                                @endforelse
                            </x-ui.table>
                        </div>
                    </x-slot:details>
                </x-ui.table.row>
            @endforeach
        </x-ui.table>
    @endif

</x-ui.section>
