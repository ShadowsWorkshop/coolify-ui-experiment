@php
    $currentTeam = auth()->user()->currentTeam();
@endphp
<div class="min-w-0">
    {{-- Expanded: inline switcher (team name + up/down chevron) --}}
    <div class="team-crumb relative flex min-w-0 items-center" :class="collapsed && 'lg:hidden'">
        {{-- Two parts, as the other crumbs: the name opens the team page, the arrow switches the team. --}}
        <a href="{{ route('team.index') }}" {{ wireNavigate() }} title="Go to team"
            class="team-crumb-link -ml-1 flex h-8 min-w-0 items-center gap-1.5 rounded-l-md pr-1 pl-2 transition-colors hover:bg-neutral-100 dark:hover:bg-white/[0.025]">
            <x-team.avatar :team="$currentTeam" class="size-5 text-[11px]" />
            <span class="whitespace-nowrap text-[13px] font-semibold text-black dark:text-fg">{{ $currentTeam->name }}</span>
        </a>
        <x-ui.menu align="start" label="Teams" panel-class="min-w-56 max-h-72 overflow-y-auto">
            <x-slot:trigger>
                <button type="button" title="Switch team" aria-label="Switch team"
                    class="flex h-8 shrink-0 items-center rounded-r-md px-0.5 transition-colors hover:bg-neutral-100 dark:hover:bg-white/[0.025]">
                    <svg class="size-4 shrink-0 text-neutral-400 dark:text-fg-faint" viewBox="0 0 24 24" fill="none">
                        <path d="M8 9l4-4 4 4M8 15l4 4 4-4" stroke="currentColor" stroke-width="1.6"
                            stroke-linecap="round" stroke-linejoin="round" />
                    </svg>
                </button>
            </x-slot:trigger>
            <x-ui.menu.heading>Teams</x-ui.menu.heading>
            @foreach (auth()->user()->teams as $team)
                <x-ui.menu.item radio :checked="$team->id === $currentTeam->id" wire:click="switch_to({{ $team->id }})">
                    <span class="flex min-w-0 items-center gap-2">
                        <x-team.avatar :team="$team" class="size-5 text-[11px]" />
                        <span class="min-w-0 flex-1 truncate">{{ $team->name }}</span>
                    </span>
                </x-ui.menu.item>
            @endforeach
            <x-ui.menu.separator />
            <x-modal-input title="New Team">
                <x-slot:content>
                    <x-ui.menu.item icon="plus" class="w-full">New team</x-ui.menu.item>
                </x-slot:content>
                <livewire:team.create :key="'team-switcher-create-expanded'" />
            </x-modal-input>
        </x-ui.menu>
    </div>

    {{-- Collapsed: square initial with a menu --}}
    <div class="hidden" :class="collapsed && 'lg:block'">
        <x-ui.menu align="start" label="Teams" panel-class="min-w-48 max-h-72 overflow-y-auto">
            <x-slot:trigger>
                <x-ui.button variant="ghost" square :label="'Team: '.$currentTeam->name">
                    <x-team.avatar :team="$currentTeam" class="size-6 text-[12px]" />
                </x-ui.button>
            </x-slot:trigger>
            <x-ui.menu.heading>Teams</x-ui.menu.heading>
            @foreach (auth()->user()->teams as $team)
                <x-ui.menu.item radio :checked="$team->id === $currentTeam->id" wire:click="switch_to({{ $team->id }})">
                    <span class="flex min-w-0 items-center gap-2">
                        <x-team.avatar :team="$team" class="size-5 text-[11px]" />
                        <span class="min-w-0 flex-1 truncate">{{ $team->name }}</span>
                    </span>
                </x-ui.menu.item>
            @endforeach
            <x-ui.menu.separator />
            <x-modal-input title="New Team">
                <x-slot:content>
                    <x-ui.menu.item icon="plus" class="w-full">New team</x-ui.menu.item>
                </x-slot:content>
                <livewire:team.create :key="'team-switcher-create-collapsed'" />
            </x-modal-input>
        </x-ui.menu>
    </div>
</div>
