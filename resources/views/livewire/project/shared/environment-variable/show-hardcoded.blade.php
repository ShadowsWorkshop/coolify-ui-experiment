<x-ui.table.row x-show="typeof envFilter === 'undefined' || envFilter === 'all' || envFilter === '{{ $isPreview ? 'preview' : 'production' }}'">
        <x-ui.table.cell label="Name"  class="flex min-w-0 items-center gap-2">
            <button type="button" data-env-name-trigger
                class="env-key-label min-w-0 truncate text-left font-mono text-[13px] text-black dark:text-fg"
                title="{{ $key }}"
                @click="$el.closest('.data-table-row').querySelector('[data-env-settings-trigger]').click()">
                {{ $key }}
            </button>
            @if (filled($comment))
                <x-helper :helper="e($comment)" />
            @endif
            @if ($serviceName)
                <x-ui.badge variant="tag" class="shrink-0">{{ $serviceName }}</x-ui.badge>
            @endif
            <x-ui.badge variant="tag" class="shrink-0">{{ $composeType === 'derived' ? 'Derived in Compose' : 'Defined in Compose' }}</x-ui.badge>
        </x-ui.table.cell>
        <x-ui.table.cell label="Managed" align="center"  class="data-table-cell-check">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2"
                stroke="currentColor" class="size-4">
                <path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" />
            </svg>
        </x-ui.table.cell>
        @if ($showEnvironmentType)
            <x-ui.table.cell label="Type"  class="text-[13px] text-neutral-500 dark:text-fg-dim">{{ $isPreview ? 'Preview' : 'Production' }}</x-ui.table.cell>
        @endif
        <x-ui.table.cell label="Literal" align="center"  class="data-table-cell-dash">-</x-ui.table.cell>
        <x-ui.table.cell label="Multiline" align="center"  class="data-table-cell-dash">-</x-ui.table.cell>
        <x-ui.table.cell label="Buildtime" align="center"  class="data-table-cell-dash">-</x-ui.table.cell>
        <x-ui.table.cell label="Runtime" align="center"  class="data-table-cell-dash">-</x-ui.table.cell>
        <x-ui.table.actions>
            @unless ($isValueHidden)
                <x-copy-button resolve="$wire.copyValue()" label="Copy value" />
            @endunless
            <x-modal-input title="Environment variable details" :closeOutside="false">
                <x-slot:content>
                    <x-ui.button variant="ghost" size="sm" square data-env-settings-trigger class="shrink-0"
                        label="View environment variable">
                        <x-reicon name="settings" class="size-3.5" />
                    </x-ui.button>
                </x-slot:content>
                <div class="flex w-full flex-col gap-4">
                    <x-forms.input label="Name" :value="$key" readonly />
                    @if ($isValueHidden)
                        <x-forms.input label="Value" value="Hidden (only admins can view)" disabled class="italic" />
                    @else
                        <x-forms.input label="Value" :value="$value ?? ''" readonly />
                    @endif
                    @if (filled($comment))
                        <x-forms.input label="Comment" :value="$comment" readonly />
                    @endif
                    <x-callout type="info" :title="$composeType === 'derived' ? 'Derived in Compose' : 'Defined in Compose'">
                        @if ($composeType === 'derived')
                            This value is derived from
                            @foreach ($references as $reference)
                                <button type="button" data-compose-reference
                                    class="font-mono underline underline-offset-2"
                                    @click="$dispatch('focus-compose-environment-variable', { key: @js($reference) }); modalOpen = false">
                                    {{ $reference }}</button>{{ $loop->last ? '' : ',' }}
                            @endforeach.
                            Edit those variables or update the Compose file.
                        @else
                            This value is defined directly in Docker Compose. Update it in the Compose file.
                        @endif
                    </x-callout>
                </div>
            </x-modal-input>
        </x-ui.table.actions>
    </x-ui.table.row>
