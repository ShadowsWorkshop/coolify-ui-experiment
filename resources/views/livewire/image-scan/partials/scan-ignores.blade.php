@if ($ignores->isEmpty())
    <x-empty size="sm" title="No ignored findings." />
@else
    {{-- $framed: the table draws its own frame (a subsection); a flush section has its own edge. --}}
    <x-ui.table columns="minmax(10rem, 1.2fr) minmax(12rem, 2fr) 6.5rem 9rem 5rem" label="Ignored findings"
        :framed="$framed ?? false">
        <x-slot:head>
            <x-ui.table.th>Finding or package</x-ui.table.th>
            <x-ui.table.th>Reason</x-ui.table.th>
            <x-ui.table.th>Expires</x-ui.table.th>
            <x-ui.table.th>Set for</x-ui.table.th>
            <x-ui.table.th align="right">Actions</x-ui.table.th>
        </x-slot:head>
        @foreach ($ignores as $ignore)
            @php($isTeamWide = $ignore->resource_id === null)
            <x-ui.table.row wire:key="image-scan-ignore-{{ $ignore->uuid }}">
                <x-ui.table.cell>
                    <span class="block truncate text-[12px] text-black dark:text-fg">
                        @if ($ignore->vulnerability_id)
                            <span class="font-mono">{{ $ignore->vulnerability_id }}</span>
                        @else
                            All findings in <span class="font-mono">{{ $ignore->package }}</span>
                        @endif
                    </span>
                </x-ui.table.cell>
                <x-ui.table.cell label="Reason">
                    <span class="block truncate text-[12px] text-neutral-600 dark:text-fg-dim" title="{{ $ignore->reason }}">{{ $ignore->reason }}</span>
                </x-ui.table.cell>
                <x-ui.table.cell label="Expires">
                    <span class="text-[11px] text-neutral-500 dark:text-fg-dim">{{ $ignore->expires_at?->format('Y-m-d') ?? 'Never' }}</span>
                </x-ui.table.cell>
                <x-ui.table.cell label="Set for">
                    <span class="text-[11px] text-neutral-500 dark:text-fg-dim">{{ $isTeamWide ? 'All team resources' : ($ownerNames[$ignore->uuid] ?? 'This resource') }}</span>
                </x-ui.table.cell>
                <x-ui.table.actions>
                    @if ($isResource && $isTeamWide)
                        @if ($showsTeamSettingsLink)
                            <x-ui.button variant="ghost" size="sm" :href="route('team.image-scanning')" wire:navigate>
                                Team settings
                            </x-ui.button>
                        @endif
                    @elseif ($canEdit)
                        <x-modal-confirmation title="Remove this ignore?"
                            submitAction="removeIgnore('{{ $ignore->uuid }}')" :actions="[
                                'The finding counts again for the status, alerts, and Block deploys.',
                            ]"
                            :confirmWithText="false" :confirmWithPassword="false"
                            temporaryDisableTwoStepConfirmation step2ButtonText="Remove">
                            <x-slot:trigger>
                                <x-ui.button variant="ghost" size="sm" danger class="text-error">Remove</x-ui.button>
                            </x-slot:trigger>
                        </x-modal-confirmation>
                    @endif
                </x-ui.table.actions>
            </x-ui.table.row>
        @endforeach
    </x-ui.table>
@endif
