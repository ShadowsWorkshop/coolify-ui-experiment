<div x-data="{
    search: '',
    roleFilter: 'all',
    sortBy: 'name-asc',
    page: 1,
    perPage: 10,
    members: @js($members->map(fn ($member) => [
        'id' => $member->id,
        'name' => $member->name,
        'email' => $member->email,
        'role' => data_get($member, 'pivot.role'),
        'roleRank' => \App\Enums\Role::tryFrom((string) data_get($member, 'pivot.role'))?->rank() ?? 0,
        'twoFactor' => auth()->user()?->can('manageMembers', currentTeam()) ? filled($member->two_factor_confirmed_at) : null,
    ])->values()),
    get filteredMembers() {
        const query = this.search.trim().toLowerCase();

        const filtered = this.members.filter(member => {
            const matchesSearch = !query || [member.name, member.email, member.role]
                .some(value => String(value || '').toLowerCase().includes(query));
            const matchesRole = this.roleFilter === 'all' || member.role === this.roleFilter;

            return matchesSearch && matchesRole;
        });

        const [column, direction] = this.sortBy.split('-');
        const order = direction === 'desc' ? -1 : 1;
        const byName = (left, right) => String(left.name || '').localeCompare(String(right.name || ''));
        const compare = {
            name: byName,
            email: (left, right) => String(left.email || '').localeCompare(String(right.email || '')),
            role: (left, right) => left.roleRank - right.roleRank,
            twofa: (left, right) => Number(left.twoFactor) - Number(right.twoFactor),
        }[column] || byName;

        return filtered.sort((left, right) => order * compare(left, right) || byName(left, right));
    },
    get lastPage() {
        return Math.max(1, Math.ceil(this.filteredMembers.length / this.perPage));
    },
    get firstVisibleRow() {
        return this.filteredMembers.length === 0 ? 0 : ((this.page - 1) * this.perPage) + 1;
    },
    get lastVisibleRow() {
        return Math.min(this.page * this.perPage, this.filteredMembers.length);
    },
    isMemberVisible(id) {
        const start = (this.page - 1) * this.perPage;

        return this.filteredMembers
            .slice(start, start + this.perPage)
            .some(member => member.id === id);
    },
    memberOrder(id) {
        return this.filteredMembers.findIndex(member => member.id === id);
    },
    goToPage(page) {
        this.page = Math.min(Math.max(page, 1), this.lastPage);
    }
}">
    <x-slot:title>
        Team Members | Coolify
    </x-slot>

    <x-team.settings-layout>
    <div class="application-settings-form flex flex-col gap-6">
        <x-application.settings-section title="Members">
            <x-slot:actions>
                <x-table.search pill placeholder="Search members" x-model.debounce.150ms="search" x-on:input="page = 1" />
                <x-forms.listbox id="member-role-filter" size="sm" aria-label="Role" :wire="false" x-model="roleFilter"
                    x-effect="page = 1" :value="'all'" :options="[
                        ['value' => 'all', 'label' => 'All roles'],
                        ['value' => 'owner', 'label' => 'Owner'],
                        ['value' => 'admin', 'label' => 'Admin'],
                        ['value' => 'member', 'label' => 'Member'],
                    ]" />
                {{-- The table header, with its sort, is hidden below 901px. --}}
                <div class="min-[901px]:hidden">
                    <x-forms.listbox id="member-sort" size="sm" aria-label="Sort" :wire="false" x-model="sortBy"
                        x-effect="page = 1" :value="'name-asc'" :options="[
                            ['value' => 'name-asc', 'label' => 'Name A–Z'],
                            ['value' => 'name-desc', 'label' => 'Name Z–A'],
                            ['value' => 'email-asc', 'label' => 'Email A–Z'],
                            ['value' => 'email-desc', 'label' => 'Email Z–A'],
                            ['value' => 'role-desc', 'label' => 'Role'],
                        ]" />
                </div>
            </x-slot:actions>

            @can('manageMembers', currentTeam())
                <div
                    class="text-[12px] mb-3">
                    @if ($membersWithoutTwoFactorCount > 0)
                        <span class="text-warning-700 dark:text-warning">{{ $membersWithoutTwoFactorCount }} of {{ $members->count() }} {{ Str::plural('member', $members->count()) }} {{ $membersWithoutTwoFactorCount === 1 ? 'does' : 'do' }} not have two-factor authentication enabled.</span>
                    @else
                        <span class="text-neutral-500 dark:text-fg-dim">All members have two-factor authentication enabled.</span>
                    @endif
                </div>
            @endcan

            @php
                $canManageMembers = auth()->user()?->can('manageMembers', currentTeam());
            @endphp
            <x-ui.table label="Team members" x-cloak x-show="filteredMembers.length > 0"
                :columns="$canManageMembers ? 'minmax(11rem,1.15fr) minmax(12rem,1.55fr) 7rem 4rem 6rem' : 'minmax(11rem,1.15fr) minmax(12rem,1.55fr) 7rem 6rem'">
                <x-slot:head>
                    <x-ui.table.th><x-table.sort-header label="Name" asc="name-asc" desc="name-desc" then="page = 1" /></x-ui.table.th>
                    <x-ui.table.th><x-table.sort-header label="Email" asc="email-asc" desc="email-desc" then="page = 1" /></x-ui.table.th>
                    <x-ui.table.th><x-table.sort-header label="Role" asc="role-asc" desc="role-desc" first="desc" then="page = 1" /></x-ui.table.th>
                    @if ($canManageMembers)
                        <x-ui.table.th><x-table.sort-header label="2FA" asc="twofa-asc" desc="twofa-desc" then="page = 1" /></x-ui.table.th>
                    @endif
                    <x-ui.table.th align="right">Actions</x-ui.table.th>
                </x-slot:head>
                @foreach ($members as $member)
                    <livewire:team.member :member="$member" :wire:key="$member->id" />
                @endforeach
            <x-slot:footer>
<x-client-pagination total="filteredMembers.length" x-cloak x-show="filteredMembers.length > 0"
                summary="`${firstVisibleRow}-${lastVisibleRow} of ${filteredMembers.length}`"
                page-size-model="perPage" storage-key="coolify.page-size.team-members"
                previous-action="goToPage(page - 1)" next-action="goToPage(page + 1)"
                next-disabled="page >= lastPage" />
</x-slot:footer>
</x-ui.table>

            <div x-cloak x-show="filteredMembers.length === 0">
                <x-empty size="sm" title="No matching members"
                    description="Try a different name, email address, or role." />
            </div>

            
        </x-application.settings-section>

        @can('manageMembers', currentTeam())
            <livewire:team.member.access />
        @endcan

        @can('manageInvitations', currentTeam())
            <livewire:team.invite-link />
            <livewire:team.invitations :invitations="$invitations" />
        @endcan
    </div>
    </x-team.settings-layout>
</div>
