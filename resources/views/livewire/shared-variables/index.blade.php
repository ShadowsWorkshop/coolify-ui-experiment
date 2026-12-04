<div>
    <x-slot:title>
        Shared Variables | Coolify
    </x-slot>

    @php
        $scopeCards = [
            'team' => ['Team wide', 'teams', route('shared-variables.team.index'), 'Every resource of this team.', null],
            'project' => ['Project wide', 'projects', route('shared-variables.project.index'), 'Every environment of a project.', 'project'],
            'environment' => ['Environment wide', 'layers', route('shared-variables.environment.index'), 'Resources in one environment.', 'environment'],
            'server' => ['Server wide', 'servers', route('shared-variables.server.index'), 'Resources deployed on one server.', 'server'],
        ];
    @endphp

    <x-shared-variables.layout>
        <div class="flex w-full flex-col gap-4">
            {{-- Scopes, with how many variables each has and on how many owners. --}}
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ($scopeCards as $scope => [$label, $icon, $href, $description, $ownerNoun])
                    @php $counts = $overview['scopes'][$scope]; @endphp
                    <x-ui.card :name="$label" :href="$href" :icon="$icon" :value="$counts['variables']">
                        @if ($ownerNoun && $counts['variables'] > 0)
                            {{ str('variable')->plural($counts['variables']) }} on {{ $counts['owners'] }} {{ str($ownerNoun)->plural($counts['owners']) }}.
                        @else
                            {{ $description }}
                        @endif
                    </x-ui.card>
                @endforeach
            </div>

            @if ($overview['missing'] > 0)
                <x-ui.notice tone="warning" role="note">
                    <p>
                        {{ $overview['missing'] }} {{ str('reference')->plural($overview['missing']) }} in resource variables
                        {{ $overview['missing'] === 1 ? 'points' : 'point' }} to a shared variable that does not exist. Open a scope canvas to find
                        {{ $overview['missing'] === 1 ? 'it' : 'them' }}.
                    </p>
                </x-ui.notice>
            @endif

            <div class="grid grid-cols-1 gap-3 lg:grid-cols-3">
                {{-- Most used: links open the variable on its scope canvas. --}}
                <x-ui.section title="Most used" flush>
                    @if ($overview['used']->isEmpty())
                        <p class="px-3 py-4 text-[12px] text-neutral-500 dark:text-fg-faint">No resource uses a shared variable yet.</p>
                    @else
                        <x-ui.rows variant="list" padded>
                            @foreach ($overview['used'] as $variable)
                                <x-ui.rows.row :href="$variable['link']">
                                    <span class="block truncate font-mono text-[12px] text-black dark:text-fg">{{ $variable['key'] }}</span>
                                <span class="block truncate text-[11px] text-neutral-500 dark:text-fg-faint">{{ $variable['owner'] }}</span>
                                    <x-slot:actions>
                                        <span class="text-[11px] text-neutral-500 tabular-nums dark:text-fg-dim">{{ $variable['resources'] }} {{ str('resource')->plural($variable['resources']) }}</span>
                                    </x-slot:actions>
                                </x-ui.rows.row>
                            @endforeach
                        </x-ui.rows>
                    @endif
                </x-ui.section>

                <x-ui.section title="Recently changed" flush>
                    @if ($overview['recent']->isEmpty())
                        <p class="px-3 py-4 text-[12px] text-neutral-500 dark:text-fg-faint">No shared variables yet.</p>
                    @else
                        <x-ui.rows variant="list" padded>
                            @foreach ($overview['recent'] as $variable)
                                <x-ui.rows.row :href="$variable['link']">
                                    <span class="block truncate font-mono text-[12px] text-black dark:text-fg">{{ $variable['key'] }}</span>
                                <span class="block truncate text-[11px] text-neutral-500 dark:text-fg-faint">{{ $variable['owner'] }}</span>
                                    <x-slot:actions>
                                        <span class="text-[11px] text-neutral-500 dark:text-fg-dim">{{ $variable['updated_at']?->diffForHumans(short: true) }}</span>
                                    </x-slot:actions>
                                </x-ui.rows.row>
                            @endforeach
                        </x-ui.rows>
                    @endif
                </x-ui.section>

                {{-- Not referenced by any resource: candidates to use or to clean up. --}}
                <x-ui.section title="Not used" flush>
                    <x-slot:badges>
                        <span class="text-[11px] font-normal text-neutral-400 tabular-nums dark:text-fg-faint">{{ $overview['unused']->count() }}</span>
                    </x-slot:badges>
                    @if ($overview['unused']->isEmpty())
                        <p class="px-3 py-4 text-[12px] text-neutral-500 dark:text-fg-faint">Every shared variable is in use.</p>
                    @else
                        <x-ui.rows variant="list" padded class="max-h-72 overflow-y-auto">
                            @foreach ($overview['unused'] as $variable)
                                <x-ui.rows.row :href="$variable['link']">
                                    <span class="block truncate font-mono text-[12px] text-black dark:text-fg">{{ $variable['key'] }}</span>
                                <span class="block truncate text-[11px] text-neutral-500 dark:text-fg-faint">{{ $variable['owner'] }}</span>
                                    <x-slot:actions>
                                        <x-ui.badge variant="outline">{{ str($variable['scope'])->headline() }}</x-ui.badge>
                                    </x-slot:actions>
                                </x-ui.rows.row>
                            @endforeach
                        </x-ui.rows>
                    @endif
                </x-ui.section>
            </div>
        </div>
    </x-shared-variables.layout>
</div>
