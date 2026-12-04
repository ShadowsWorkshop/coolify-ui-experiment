<div>
    @can('manageInvitations', currentTeam())
        @if ($invitations->count() > 0)
            <x-application.settings-section title="Pending invitations"
                description="Invitation links that have not been accepted yet.">
                <x-ui.table columns="minmax(13rem,1fr) 7rem 10rem 4rem 4.5rem" min-width="600px"
                    label="Pending invitations" class="transition-opacity"
                    wire:loading.class="opacity-50 pointer-events-none" wire:target="setSort">
                    <x-slot:head>
                        <x-ui.table.th><x-table.sort-header label="Email" asc="email-asc" desc="email-desc" action="setSort"
                            :current="$sort" /></x-ui.table.th>
                        <x-ui.table.th><x-table.sort-header label="Method" asc="via-asc" desc="via-desc" action="setSort"
                            :current="$sort" /></x-ui.table.th>
                        <x-ui.table.th><x-table.sort-header label="Role" asc="role-asc" desc="role-desc" first="desc"
                            action="setSort" :current="$sort" /></x-ui.table.th>
                        <x-ui.table.th>Link</x-ui.table.th>
                        <x-ui.table.th align="right">Actions</x-ui.table.th>
                    </x-slot:head>
                    @foreach ($sortedInvitations as $invite)
                        <x-ui.table.row wire:key="team-invitation-{{ $invite->id }}">
                            <x-ui.table.cell label="Email" class="truncate text-[12px] font-medium text-black dark:text-fg">
                                {{ $invite->email }}
                            </x-ui.table.cell>
                            <x-ui.table.cell label="Method" class="text-[12px] capitalize text-neutral-500 dark:text-fg-dim">
                                {{ $invite->via }}
                            </x-ui.table.cell>
                            <x-ui.table.cell label="Role" class="min-w-0 text-[12px] text-neutral-500 dark:text-fg-dim">
                                <div class="capitalize">{{ $invite->role }}</div>
                                @if ($invite->role === 'member')
                                    @php $accessSummary = \App\Livewire\Team\Member\Access::summary($invite->access); @endphp
                                    <div class="truncate text-[11px] text-neutral-400 dark:text-fg-faint" title="{{ $accessSummary }}">
                                        {{ $accessSummary }}
                                    </div>
                                @endif
                            </x-ui.table.cell>
                            <x-ui.table.cell label="Link" class="flex items-center">
                                <x-ui.clipboard :value="$invite->link" label="Copy invitation link" />
                            </x-ui.table.cell>
                            <x-ui.table.actions>
                                <x-modal-confirmation title="Revoke invitation?"
                                    submitAction="deleteInvitation({{ $invite->id }})"
                                    :actions="['The invitation link for ' . $invite->email . ' stops working.']"
                                    :confirmWithText="false" :confirmWithPassword="false"
                                    step2ButtonText="Revoke invitation">
                                    <x-slot:trigger>
                                        <x-ui.button variant="ghost" square danger class="shrink-0"
                                            label="Revoke invitation for {{ $invite->email }}">
                                            <x-ui.icon name="trash" :size="14" />
                                        </x-ui.button>
                                    </x-slot:trigger>
                                </x-modal-confirmation>
                            </x-ui.table.actions>
                        </x-ui.table.row>
                    @endforeach
                </x-ui.table>
            </x-application.settings-section>
        @endif
    @endcan
</div>
