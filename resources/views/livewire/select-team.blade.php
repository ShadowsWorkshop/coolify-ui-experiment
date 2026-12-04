<x-auth.shell title="Select a team"
    description="Choose the team you want to work in. Your choice is remembered for next time.">
    <div class="flex flex-col gap-2">
        @foreach ($teams as $team)
            <button type="button" wire:click="selectTeam({{ $team->id }})"
                class="group flex items-center gap-3 rounded-lg border border-neutral-200 px-3 py-2.5 text-left transition-colors hover:border-neutral-300 hover:bg-neutral-50 dark:border-white/[0.08] dark:hover:border-white/[0.16] dark:hover:bg-white/[0.02]">
                <x-ui.avatar :name="$team->name" shape="square" class="shrink-0" aria-hidden="true" />
                <span class="min-w-0 flex-1 truncate text-[13px] font-semibold text-black dark:text-fg">
                    {{ $team->name }}
                </span>
                <x-reicon name="arrow-right" class="size-4 shrink-0 text-neutral-400 dark:text-fg-faint" />
            </button>
        @endforeach
    </div>
</x-auth.shell>
