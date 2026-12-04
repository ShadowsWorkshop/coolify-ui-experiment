<x-ui.table.row wire:key="team-member-row-{{ $member->id }}" x-cloak x-show="isMemberVisible({{ $member->id }})"
    x-bind:style="{ order: memberOrder({{ $member->id }}) }">
    <x-ui.table.cell label="Name">
        <div class="flex items-center gap-2">
            <x-ui.avatar :name="$member->name ?: $member->email" :src="$member->avatar_path ? profile_avatar_url($member) : null"
                :size="28" shape="square" />
            <span class="truncate text-[13px] font-medium text-black dark:text-fg">{{ $member->name }}</span>
            @if ($member->id === Auth::id())
                <x-ui.badge variant="tag" tone="accent">You</x-ui.badge>
            @endif
        </div>
    </x-ui.table.cell>
    <x-ui.table.cell label="Email" class="min-w-0">
        <div class="truncate text-[12px] text-neutral-500 dark:text-fg-dim">{{ $member->email }}</div>
        @can('manageMembers', currentTeam())
            @if (data_get($member, 'pivot.role') === 'member')
                @php($accessSummary = App\Livewire\Team\Member\Access::summary(data_get($member, 'pivot.access')))
                <div class="mt-0.5 truncate text-[11px] text-neutral-400 dark:text-fg-faint" title="Access: {{ $accessSummary }}">
                    Access: {{ $accessSummary }}
                </div>
            @endif
        @endcan
    </x-ui.table.cell>
    <x-ui.table.cell label="Role">
        <button type="button"
            class="table-filter-value table-filter-badge inline-flex rounded-full border border-transparent bg-neutral-100 px-2 py-0.5 text-[10px] font-medium capitalize text-neutral-600 dark:bg-white/[0.03] dark:text-fg-dim"
            title="Filter by {{ data_get($member, 'pivot.role') }}"
            x-on:click="roleFilter = roleFilter === @js(data_get($member, 'pivot.role')) ? 'all' : @js(data_get($member, 'pivot.role')); page = 1">
            {{ data_get($member, 'pivot.role') }}
        </button>
    </x-ui.table.cell>
    @can('manageMembers', currentTeam())
        <x-ui.table.cell label="2FA" class="flex items-center">
            <x-two-factor-badge :enabled="filled($member->two_factor_confirmed_at)" />
        </x-ui.table.cell>
    @endcan
    <x-ui.table.actions>
        @can('manageMembers', currentTeam())
            @if ($member->id !== Auth::id())
                @if (data_get($member, 'pivot.role') === 'owner' && ! Auth::user()->isOwner())
                    <x-modal-confirmation title="Remove team member?" submitAction="remove"
                        :actions="['This user loses access to all resources of this team.']"
                        :confirmWithText="false" :confirmWithPassword="false"
                        step2ButtonText="Remove member">
                        <x-slot:trigger>
                            <x-ui.button variant="ghost" square danger class="shrink-0"
                                label="Remove {{ $member->name }}">
                                <x-ui.icon name="trash" :size="14" />
                            </x-ui.button>
                        </x-slot:trigger>
                    </x-modal-confirmation>
                @else
                    <x-table.row-actions label="Member actions">
                        @if (Auth::user()->isOwner())
                            @if (data_get($member, 'pivot.role') !== 'owner')
                                <x-table.row-action wire:click="makeOwner">Make owner</x-table.row-action>
                            @endif
                            @if (data_get($member, 'pivot.role') !== 'admin')
                                <x-table.row-action wire:click="makeAdmin">Make admin</x-table.row-action>
                            @endif
                            @if (data_get($member, 'pivot.role') !== 'member')
                                <x-table.row-action wire:click="makeReadonly">Make member</x-table.row-action>
                            @endif
                        @elseif (Auth::user()->isAdmin())
                            @if (data_get($member, 'pivot.role') === 'admin')
                                <x-table.row-action wire:click="makeReadonly">Make member</x-table.row-action>
                            @elseif (data_get($member, 'pivot.role') === 'member')
                                <x-table.row-action wire:click="makeAdmin">Make admin</x-table.row-action>
                            @endif
                        @endif
                        @if (data_get($member, 'pivot.role') === 'member')
                            <x-table.row-action
                                wire:click="$dispatch('open-member-access', { memberId: {{ $member->id }} })">
                                Edit access
                            </x-table.row-action>
                        @endif
                        <x-slot:danger>
                            <x-modal-confirmation title="Remove team member?" buttonFullWidth submitAction="remove"
                                :actions="['This user loses access to all resources of this team.']"
                                :confirmWithText="false" :confirmWithPassword="false"
                                step2ButtonText="Remove member">
                                <x-slot:trigger>
                                    <x-table.row-action>Remove member</x-table.row-action>
                                </x-slot:trigger>
                            </x-modal-confirmation>
                        </x-slot:danger>
                    </x-table.row-actions>
                @endif
            @endif
        @endcan
    </x-ui.table.actions>
</x-ui.table.row>
