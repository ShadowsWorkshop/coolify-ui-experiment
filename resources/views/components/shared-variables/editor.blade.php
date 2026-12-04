@props([
    'resource',
    'variables',
    'type',
    'title',
    'view',
    'variablesLabel',
    'readOnlyKeys' => [],
])

@php
    $alphabeticalPositions = $variables->sortBy('key')->values()->pluck('id')->flip();
    $sharedVariableRows = $variables
        ->map(fn($variable) => [
            'key' => mb_strtolower($variable->key),
            'comment' => mb_strtolower($variable->comment ?? ''),
            'scope' => mb_strtolower(str($type)->headline()),
        ])
        ->values();
    $canvasUrl = match ($type) {
        'team' => route('shared-variables.team.canvas'),
        'project' => route('shared-variables.project.canvas', ['project_uuid' => $resource->uuid]),
        'environment' => route('shared-variables.environment.canvas', ['project_uuid' => $resource->project->uuid, 'environment_uuid' => $resource->uuid]),
        'server' => route('shared-variables.server.canvas', ['server_uuid' => $resource->uuid]),
    };
@endphp

<x-shared-variables.layout>
<div class="application-settings-form w-full" x-data="{
    sharedSearch: '',
    sharedSort: 'alphabetical',
    sortOpen: false,
    rows: @js($sharedVariableRows),
    get filteredCount() {
        const query = this.sharedSearch.trim().toLowerCase();
        if (!query) return this.rows.length;
        return this.rows.filter(row => [row.key, row.comment, row.scope].some(value => value.includes(query))).length;
    }
}">
    <x-application.settings-section :title="$title">
        <x-slot:actions>
            @if ($view === 'normal')
                <x-table.search pill placeholder="Search variables" x-model.debounce.150ms="sharedSearch" />
                <x-table.sort square>
                            <button type="button" class="listbox-option"
                                @click="sharedSort = 'alphabetical'; close()">
                                <span>Alphabetical</span>
                                <svg x-show="sharedSort === 'alphabetical'" class="size-3.5 shrink-0" viewBox="0 0 24 24"
                                    fill="none">
                                    <path d="M5 12l5 5 9-11" stroke="currentColor" stroke-width="2"
                                        stroke-linecap="round" stroke-linejoin="round" />
                                </svg>
                            </button>
                            <button type="button" class="listbox-option"
                                @click="sharedSort = 'creation'; close()">
                                <span>Creation order</span>
                                <svg x-show="sharedSort === 'creation'" class="size-3.5 shrink-0" viewBox="0 0 24 24"
                                    fill="none">
                                    <path d="M5 12l5 5 9-11" stroke="currentColor" stroke-width="2"
                                        stroke-linecap="round" stroke-linejoin="round" />
                                </svg>
                            </button>
                </x-table.sort>
            @endif
            <x-forms.button type="button" size="sm" wire:click="switch" class="whitespace-nowrap">
                <x-reicon :name="$view === 'normal' ? 'browser-code' : 'unordered-list'" class="size-3.5" />
                <span class="max-sm:hidden">{{ $view === 'normal' ? 'Developer view' : 'Normal view' }}</span>
                <span class="sm:hidden">{{ $view === 'normal' ? 'Developer' : 'Normal' }}</span>
            </x-forms.button>
            <x-canvas-view-toggle :views="['list' => ['List view', 'unordered-list']]" :list-url="url()->current()"
                :canvas-url="$canvasUrl" />
            @if ($view === 'normal')
                @can('update', $resource)
                    <x-modal-input title="New Shared Variable">
                        <x-slot:content>
                            <x-ui.button variant="primary" size="sm">
                                <x-reicon name="plus" class="size-3.5" />
                                Add variable
                            </x-ui.button>
                        </x-slot:content>
                        <livewire:project.shared.environment-variable.add :shared="true" />
                    </x-modal-input>
                @endcan
            @endif
        </x-slot:actions>
        @if ($view === 'normal')

            @if ($variables->isEmpty())
                <div>
                    <x-ui.empty title="No shared variables"
                        description="Add a variable to make it available to resources in this scope."
                        icon="variables" size="sm" />
                </div>
            @else
                 <x-ui.table label="Shared variables" columns="minmax(12rem,1.6fr) 6rem minmax(8rem,1fr) 5rem 6.5rem">
<x-slot:head>
<x-ui.table.th>Name</x-ui.table.th>
<x-ui.table.th>Scope</x-ui.table.th>
<x-ui.table.th>{{ count($readOnlyKeys) ? 'Value / comment' : 'Comment' }}</x-ui.table.th>
<x-ui.table.th align="center">Multiline</x-ui.table.th>
<x-ui.table.th align="right">Actions</x-ui.table.th>
</x-slot:head>

                    @foreach ($variables as $env)
                        @if (in_array($env->key, $readOnlyKeys))
                            @php
$rowOrder = "`order: \${sharedSort === 'alphabetical' ? {$alphabeticalPositions[$env->id]} : {$loop->index}}`";
$rowVisible = \Illuminate\Support\Js::from(mb_strtolower($env->key . ' ' . ($env->comment ?? '') . ' ' . $type)).'.includes(sharedSearch.trim().toLowerCase())';
@endphp
<x-ui.table.row wire:key="shared-variable-{{ $type }}-{{ $env->id }}" :x-bind:style="$rowOrder" :x-show="$rowVisible">
                                    <x-ui.table.cell label="Name"  class="min-w-0">
                                        <div class="env-key-label truncate font-mono text-[13px]" title="{{ $env->key }}">{{ $env->key }}</div>
                                        <div class="text-[11px] text-neutral-500 dark:text-fg-dim">Built-in · Read-only</div>
                                    </x-ui.table.cell>
                                    <x-ui.table.cell label="Scope"  class="text-[13px] text-neutral-500 dark:text-fg-dim">{{ str($type)->headline() }}</x-ui.table.cell>
                                    <x-ui.table.cell label="Comment"  class="min-w-0 truncate font-mono text-[13px]" title="{{ $env->value }}">{{ $env->value }}</x-ui.table.cell>
                                    <x-ui.table.cell label="Multiline" align="center"  class="data-table-cell-dash">-</x-ui.table.cell>
                                    <x-ui.table.actions ><x-reicon name="keys" class="size-3.5" /></x-ui.table.actions>
                                </x-ui.table.row>
                        @else
                            <livewire:project.shared.environment-variable.show
                                wire:key="shared-variable-{{ $type }}-{{ $env->id }}" :env="$env"
                                :type="$type" :tableAlphabeticalOrder="$alphabeticalPositions[$env->id]"
                                :tableCreationOrder="$loop->index" />
                        @endif
                    @endforeach
                    <x-slot:footer><div class="flex min-h-11 items-center px-4 text-[11px] text-neutral-500 dark:text-fg-dim"><span x-text="`${filteredCount} ${filteredCount === 1 ? 'variable' : 'variables'}`"></span></div></x-slot:footer>
</x-ui.table>
            @endif
        @else
            @if ($variables->whereIn('key', $readOnlyKeys)->isNotEmpty())
                <div class="mb-4">
                    <div class="mb-2 text-[12px] text-neutral-500 dark:text-fg-dim">Built-in · Read-only</div>
                    @foreach ($variables->whereIn('key', $readOnlyKeys)->sortBy('key') as $env)
                        <div class="break-all font-mono text-[13px]">{{ $env->key }}={{ $env->value }}</div>
                    @endforeach
                </div>
            @endif
            <form wire:submit="submit" class="flex flex-col gap-4">
                <x-unsaved-bar action="submit" />
                <x-ui.notice tone="info" title="Note">
                    To make a variable literal, put <code class="font-mono"># coolify: literal</code> directly above
                    its line. Without this line, the flag does not change.
                </x-ui.notice>
                <x-forms.textarea canGate="update" :canResource="$resource" rows="20"
                    class="whitespace-pre-wrap" id="variables" wire:model="variables" monospace
                    :label="$variablesLabel" />
            </form>
        @endif
    </x-application.settings-section>
</div>
</x-shared-variables.layout>
