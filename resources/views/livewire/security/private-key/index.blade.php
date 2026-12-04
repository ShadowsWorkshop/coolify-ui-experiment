<div>
    <x-slot:title>
        Keys & Tokens | Coolify
    </x-slot>

    <x-security.settings-layout>
        <x-application.settings-section title="Private keys"
            description="SSH keys used to connect servers and private repositories.">
        <x-slot:actions>
            @can('create', App\Models\PrivateKey::class)
                <x-modal-confirmation title="Confirm unused SSH Key Deletion?"
                    isErrorButton submitAction="cleanupUnusedKeys"
                    :actions="['All unused SSH keys (marked with unused) are permanently deleted.']"
                    :confirmWithText="false" :confirmWithPassword="false">
                    <x-slot:trigger>
                        <x-ui.button variant="danger" class="whitespace-nowrap">
                            <span class="max-sm:hidden">Delete unused keys</span>
                            <span class="sm:hidden">Delete unused</span>
                        </x-ui.button>
                    </x-slot:trigger>
                </x-modal-confirmation>

                <x-ui.menu hover label="New private key" panel-class="w-52 min-w-52">
                    <x-slot:trigger>
                        <x-ui.button variant="primary" class="whitespace-nowrap">
                            <x-ui.icon name="plus" :size="14" />
                            <span class="max-sm:hidden">New private key</span>
                            <span class="sm:hidden">New key</span>
                            <x-ui.icon name="chevron-down" :size="12" class="opacity-55" />
                        </x-ui.button>
                    </x-slot:trigger>
                    <x-ui.menu.item icon="keys" wire:click="generatePrivateKey('ed25519')">
                        Generate ED25519
                    </x-ui.menu.item>
                    <x-ui.menu.item icon="keys" wire:click="generatePrivateKey('rsa')">
                        Generate RSA
                    </x-ui.menu.item>
                    <x-modal-input title="Add Private Key Manually">
                        <x-slot:content>
                            <x-ui.menu.item icon="plus">Add manually</x-ui.menu.item>
                        </x-slot:content>
                        <livewire:security.private-key.create :modal_mode="true" />
                    </x-modal-input>
                </x-ui.menu>
            @endcan
        </x-slot:actions>


    @if ($privateKeys->isEmpty())
        <x-empty title="No private keys yet"
            description="Generate or add an SSH key to connect Coolify to servers and private repositories."
            icon-name="keys" />
    @else
        <x-ui.table columns="minmax(0,1.2fr) minmax(0,1fr) 7rem 4.5rem" label="Private keys">
            <x-slot:head>
                <x-ui.table.th class="pl-11">Private key</x-ui.table.th>
                <x-ui.table.th>Description</x-ui.table.th>
                <x-ui.table.th align="center">Status</x-ui.table.th>
                <x-ui.table.th align="right">Actions</x-ui.table.th>
            </x-slot:head>
            @foreach ($privateKeys as $key)
                @can('view', $key)
                    <x-ui.table.row wire:key="private-key-{{ $key->id }}" class="min-h-14">
                        <x-ui.table.cell label="Private key">
                            <div class="flex min-w-0 items-center gap-3">
                                <x-ui.avatar :name="$key->name" icon="keys" shape="square" aria-hidden="true" />
                                <h3 class="min-w-0 flex-1 truncate text-[13px]! leading-4! font-semibold! text-black dark:text-fg">
                                    {{ data_get($key, 'name') }}
                                </h3>
                            </div>
                        </x-ui.table.cell>
                        <x-ui.table.cell label="Description">
                            <p class="truncate text-[12px] text-neutral-500 dark:text-fg-dim">
                                {{ $key->description ?: '-' }}
                            </p>
                        </x-ui.table.cell>
                        <x-ui.table.cell label="Status" align="center">
                            @if ($key->isInUse())
                                <x-status-badge label="In use" type="success" />
                            @else
                                <x-status-badge label="Unused" type="warning" />
                            @endif
                        </x-ui.table.cell>
                        <x-ui.table.actions>
                            <x-ui.button variant="ghost" square size="sm" :label="'Edit '.$key->name"
                                x-on:click="$dispatch('open-private-key-editor', { name: {{ Js::from($key->name) }}, description: {{ Js::from($key->description ?? '') }} })"
                                wire:click="openEditor('{{ $key->uuid }}')">
                                <x-ui.icon name="settings" :size="14" />
                            </x-ui.button>
                        </x-ui.table.actions>
                    </x-ui.table.row>
                @else
                    <x-ui.table.row wire:key="private-key-{{ $key->id }}" class="min-h-14 cursor-not-allowed opacity-65"
                        title="You do not have permission to view this private key">
                        <x-ui.table.cell label="Private key">
                            <div class="flex min-w-0 items-center gap-3">
                                <x-ui.avatar :name="$key->name" icon="keys" shape="square" aria-hidden="true" />
                                <h3 class="min-w-0 flex-1 truncate text-[13px]! leading-4! font-semibold! text-black dark:text-fg">
                                    {{ data_get($key, 'name') }}
                                </h3>
                            </div>
                        </x-ui.table.cell>
                        <x-ui.table.cell label="Description">
                            <p class="truncate text-[12px] text-neutral-500 dark:text-fg-dim">{{ $key->description ?: '-' }}</p>
                        </x-ui.table.cell>
                        <x-ui.table.cell label="Status" align="center">
                            <div class="flex flex-wrap justify-center gap-2">
                                <x-status-badge label="View only" type="neutral" />
                                @if (!$key->isInUse())
                                    <x-status-badge label="Unused" type="warning" />
                                @endif
                            </div>
                        </x-ui.table.cell>
                        <x-ui.table.actions />
                    </x-ui.table.row>
                @endcan
            @endforeach
        </x-ui.table>
    @endif

    <x-modal-input title="Edit Private Key" :wireIgnore="false" :contentClicks="false"
        @open-private-key-editor.window="modalOpen=true; $nextTick(() => { $refs.loadingPrivateKeyName.value = $event.detail.name; $refs.loadingPrivateKeyDescription.value = $event.detail.description })">
        <x-slot:content><span class="hidden" aria-hidden="true"></span></x-slot:content>
        <div wire:loading.flex wire:target="openEditor" aria-label="Loading private key editor"
            class="w-full flex-col gap-4">
            <div class="grid gap-4 lg:grid-cols-2">
                <x-forms.input label="Name" required x-ref="loadingPrivateKeyName" />
                <x-forms.input label="Description" x-ref="loadingPrivateKeyDescription" />
                <div class="lg:col-span-2">
                    <x-forms.input label="Public key" loading
                        helper="Copy this value to ~/.ssh/authorized_keys on the target server." />
                </div>
                <div class="lg:col-span-2">
                    <div class="mb-1.5 flex items-center justify-between gap-3">
                        <label class="text-[13px] font-medium">Private key <span class="text-helper">*</span></label>
                        <span class="text-[11px] font-medium text-neutral-400 dark:text-fg-faint">Edit key</span>
                    </div>
                    <x-forms.input loading :allowToPeak="false" />
                </div>
            </div>
            <div class="flex items-center justify-between gap-2 pt-4 mt-3">
                <x-forms.button disabled isError>Delete</x-forms.button>
                <x-forms.button disabled isHighlighted>Save changes</x-forms.button>
            </div>
        </div>
        @if ($selectedPrivateKeyUuid)
            <div wire:loading.remove wire:target="openEditor">
                <livewire:security.private-key.show :private_key_uuid="$selectedPrivateKeyUuid"
                    :key="'private-key-editor-'.$selectedPrivateKeyUuid" />
            </div>
        @endif
    </x-modal-input>
        </x-application.settings-section>

    </x-security.settings-layout>
</div>
