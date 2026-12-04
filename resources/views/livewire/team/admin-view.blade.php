<div>
    <x-slot:title>
        Team Admin | Coolify
    </x-slot>

    <x-team.settings-layout>
    <div class="application-settings-form">
        <x-application.settings-section title="Instance users">
            <x-slot:actions>
                <form wire:submit.prevent="submitSearch" class="flex flex-wrap items-center gap-2">
                    <x-table.search pill placeholder="Search users" wire:model.live.debounce.300ms="search" />
                    <x-forms.listbox id="teamFilter" live size="sm" aria-label="Team" :options="[
                        ['value' => 'all', 'label' => 'All users'],
                        ['value' => 'current', 'label' => 'Current team'],
                        ['value' => 'outside', 'label' => 'Outside team'],
                    ]" />
                    <x-forms.listbox id="sort" live size="sm" aria-label="Sort" :options="[
                        ['value' => 'name_asc', 'label' => 'Name A–Z'],
                        ['value' => 'name_desc', 'label' => 'Name Z–A'],
                        ['value' => 'email_asc', 'label' => 'Email A–Z'],
                        ['value' => 'email_desc', 'label' => 'Email Z–A'],
                    ]" />
                </form>
            </x-slot:actions>

            @if ($users->isNotEmpty())
                <x-ui.table columns="minmax(0,1fr) minmax(0,1.4fr) 5rem" label="Instance users"
                    class="transition-opacity" wire:loading.class="opacity-50 pointer-events-none"
                    wire:target="setPage,previousPage,nextPage">
                    <x-slot:head>
                        <x-ui.table.th>Name</x-ui.table.th>
                        <x-ui.table.th>Email</x-ui.table.th>
                        <x-ui.table.th align="right">Actions</x-ui.table.th>
                    </x-slot:head>
                    @foreach ($users as $user)
                        <x-ui.table.row wire:key="instance-user-{{ $user->id }}">
                            <x-ui.table.cell label="Name" class="flex min-w-0 items-center gap-2">
                                <x-ui.avatar :name="$user->name ?: $user->email" :size="28" shape="square" />
                                <span class="truncate text-[13px] font-medium text-black dark:text-fg">
                                    {{ $user->name }}
                                </span>
                            </x-ui.table.cell>
                            <x-ui.table.cell label="Email" class="truncate text-[12px] text-neutral-500 dark:text-fg-dim">
                                {{ $user->email }}
                            </x-ui.table.cell>
                            <x-ui.table.actions>
                                <x-modal-confirmation title="Confirm User Deletion?"
                                    submitAction="delete({{ $user->id }})" :actions="[
                                        'The selected user and their default team resources will be permanently deleted.',
                                    ]"
                                    confirmationText="{{ $user->name }}"
                                    confirmationLabel="Enter the user name to confirm deletion"
                                    shortConfirmationLabel="User name">
                                    <x-slot:trigger>
                                        <x-ui.button variant="ghost" square danger class="shrink-0"
                                            label="Delete {{ $user->name }}">
                                            <x-ui.icon name="trash" :size="14" />
                                        </x-ui.button>
                                    </x-slot:trigger>
                                </x-modal-confirmation>
                            </x-ui.table.actions>
                        </x-ui.table.row>
                    @endforeach
                <x-slot:footer>
<x-table-pagination class="min-h-14 border-t border-neutral-200 dark:border-white/[0.08]"
                    :from="$users->firstItem() ?? 0" :to="$users->lastItem() ?? 0" :total="$users->total()"
                    :current-page="$users->currentPage()" :last-page="$users->lastPage()"
                    wire-target="setPage,previousPage,nextPage" first-action="setPage(1)"
                    previous-action="previousPage" next-action="nextPage"
                    last-action="setPage({{ $users->lastPage() }})">
                    <x-slot:pageSize>
                        <x-page-size-select model="perPage" livewire storage-key="coolify.page-size.team-admin" />
                    </x-slot:pageSize>
                </x-table-pagination>
</x-slot:footer>
</x-ui.table>

                
            @else
                <x-empty title="No users found" description="Try a different name or email address."
                    icon-name="teams" size="sm" />
            @endif
        </x-application.settings-section>
    </div>
    </x-team.settings-layout>
</div>
