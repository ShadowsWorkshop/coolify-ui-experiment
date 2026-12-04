@php
    // Preview and production variables are split into labelled groups instead of a
    // shared "Type" column, so the column is dropped and rows are headed by scope.
    $groupByScope = $showPreview;
    $showEnvironmentType = false;
    $activeFilterCount = count($variableFilters) + count($serviceFilters) + ($environmentFilter !== 'all' ? 1 : 0);
    $filterLabels = [
        'managed' => 'Managed', 'user' => 'User-defined', 'buildtime' => 'Buildtime',
        'runtime' => 'Runtime', 'multiline' => 'Multiline', 'literal' => 'Literal',
    ];
    $activeFilterLabels = collect($variableFilters)->map(fn ($filter) => $filterLabels[$filter] ?? $filter);
    $activeFilterLabels = $activeFilterLabels->merge($serviceFilters);
    if ($environmentFilter !== 'all') {
        $activeFilterLabels->push(str($environmentFilter)->headline()->toString());
    }
    $activeFilterText = $activeFilterLabels->implode(', ');
@endphp
<div class="flex flex-col gap-4" wire:init="loadEnvironmentVariables"
    x-on:focus-compose-environment-variable.window="const key = $event.detail.key; const focus = () => { const row = document.querySelector(`[data-env-key='${CSS.escape(key)}']`); if (!row) return false; row.scrollIntoView({ behavior: 'smooth', block: 'center' }); row.querySelector('[data-env-settings-trigger]')?.click(); return true; }; if (!focus()) { $wire.focusComposeEnvironmentVariable(key).then(() => requestAnimationFrame(focus)); }">
    <x-application.settings-section id="environment-variables-section" title="Environment variables"
        helper="Environment variables (secrets) for this resource.">
        @can('manageEnvironment', $resource)
            <x-slot:actions>
                <x-forms.button wire:click='switch' wire:loading.attr="disabled"
                    wire:target="loadEnvironmentVariables,switch">
                    {{ $view === 'normal' ? 'Developer view' : 'Normal view' }}
                </x-forms.button>
            </x-slot:actions>
        @endcan
        @if ($view === 'normal')
            <div class="flex w-full flex-col gap-4">
                @if ($resourceClass === 'App\Models\Application')
                    <div class="grid w-full items-end gap-4 sm:grid-cols-2">
                        @if (data_get($resource, 'build_pack') !== 'dockercompose')
                            <x-forms.listbox id="is_env_sorting_enabled" label="Environment variable order"
                                onChange="instantSave"
                                helper="Controls how environment variables are ordered in the list and written to the generated .env file on deploy."
                                :options="[
                                    ['value' => false, 'label' => 'Creation order'],
                                    ['value' => true, 'label' => 'Alphabetical'],
                                ]" :disabled="! auth()->user()->can('manageEnvironment', $resource)" />
                        @endif
                        <x-forms.listbox id="use_build_secrets" label="Build secrets" onChange="instantSave"
                            helper="Docker BuildKit secrets keep values out of the final image for enhanced security during builds. Requires Docker 18.09+ with BuildKit support."
                            :options="[
                                ['value' => false, 'label' => 'Standard build arguments'],
                                ['value' => true, 'label' => 'Docker BuildKit secrets'],
                            ]" :disabled="! auth()->user()->can('manageEnvironment', $resource)" />
                    </div>
                @endif
                <x-forms.checkbox instantSave="saveCoolifyDefaultVariables" id="include_coolify_default_variables"
                    label="Include Coolify default variables"
                    helper="Adds COOLIFY_APP_NAME, COOLIFY_PROJECT_NAME, COOLIFY_ENVIRONMENT_NAME and COOLIFY_SERVER_IP to the container at runtime. A variable that you define with the same name wins. Takes effect after the next deploy or restart."
                    :disabled="! auth()->user()->can('manageEnvironment', $resource)" />
                @if ($this->hasLogRedactionSetting())
                    <div class="grid w-full items-end gap-4 sm:grid-cols-2">
                        <x-forms.listbox id="redact_all_env_values_in_logs" label="Environment values in logs"
                            onChange="saveLogRedactionSetting"
                            helper="Hide every environment variable value in deployment logs, scheduled task output, copied or downloaded logs, and logs from the API and MCP. Live log streaming is not changed. Locked variables and known secret formats are always hidden."
                            :options="[
                                ['value' => true, 'label' => 'Hide all values'],
                                ['value' => false, 'label' => 'Hide locked values only'],
                            ]" :disabled="! auth()->user()->can('manageEnvironment', $resource)" />
                    </div>
                @endif
            </div>
        @else
            <form wire:submit.prevent='submit' class="flex w-full flex-col gap-4">
                @can('manageEnvironment', $resource)
                    <x-callout type="info" title="Note">
                        Inline comments with space before # (e.g., <code class="font-mono">KEY=value #comment</code>) are stripped.
                        To set flags, put <code class="font-mono"># coolify: literal buildtime=false runtime=false</code>
                        directly above a variable line. Without this line, the flags of a variable do not change.
                    </x-callout>
                    <x-forms.textarea rows="10" class="whitespace-pre-wrap font-sans" id="variables"
                        wire:model="variables" label="Production"></x-forms.textarea>
                    @if ($showPreview)
                        <x-forms.textarea rows="10" class="whitespace-pre-wrap font-sans" label="Preview deployments"
                            id="variablesPreview" wire:model="variablesPreview"></x-forms.textarea>
                    @endif
                    <x-unsaved-bar action="submit" />
                @else
                    <x-forms.textarea rows="10" class="whitespace-pre-wrap font-sans" id="variables"
                        wire:model="variables" label="Production" disabled></x-forms.textarea>
                    @if ($showPreview)
                        <x-forms.textarea rows="10" class="whitespace-pre-wrap font-sans" label="Preview deployments"
                            id="variablesPreview" wire:model="variablesPreview" disabled></x-forms.textarea>
                    @endif
                @endcan
            </form>
        @endif
    </x-application.settings-section>

    {{-- Toolbar: search left; filter and add right --}}
    @if ($view === 'normal')
        <x-table.toolbar class="mt-2" aria-busy="{{ ! $readyToLoad ? 'true' : 'false' }}">
            <x-table.search pill placeholder="Search environment variables"
                loading-target="search,loadEnvironmentVariables" wire:model.live.debounce.300ms="search"
                :disabled="! $readyToLoad" />
            <x-table.filter square :active-count="$activeFilterCount" :active-text="$activeFilterText"
                reset-action="clearFilters">
                        @foreach ([
                            'managed' => 'Managed',
                            'user' => 'User-defined',
                            'buildtime' => 'Buildtime',
                            'runtime' => 'Runtime',
                            'multiline' => 'Multiline',
                            'literal' => 'Literal',
                        ] as $value => $label)
                            <button type="button" class="listbox-option" role="option"
                                aria-selected="{{ in_array($value, $variableFilters, true) ? 'true' : 'false' }}"
                                wire:click="toggleVariableFilter('{{ $value }}')">
                                <span>{{ $label }}</span>
                                <x-ui.option-check />
                            </button>
                        @endforeach
                        @if ($showPreview)
                            <div class="my-1 border-t border-neutral-200 dark:border-white/10"></div>
                            @foreach (['all' => 'All environments', 'production' => 'Production', 'preview' => 'Preview'] as $value => $label)
                                <button type="button" class="listbox-option" role="option"
                                    aria-selected="{{ $environmentFilter === $value ? 'true' : 'false' }}"
                                    wire:click="setEnvironmentFilter('{{ $value }}')" @click="open = false">
                                    <span>{{ $label }}</span>
                                    @if ($environmentFilter === $value)
                                        <x-reicon name="check" class="ui-menu-check" />
                                    @endif
                                </button>
                            @endforeach
                        @endif
                        @if ($this->serviceFilterOptions !== [])
                            <div class="my-1 border-t border-neutral-200 dark:border-white/10"></div>
                            <div class="px-3 py-1 text-[11px] font-medium uppercase tracking-wide text-neutral-400 dark:text-fg-faint">Services</div>
                            @foreach ($this->serviceFilterOptions as $serviceName)
                                <button type="button" class="listbox-option" role="option"
                                    aria-selected="{{ in_array($serviceName, $serviceFilters, true) ? 'true' : 'false' }}"
                                    wire:click="toggleServiceFilter(@js($serviceName))">
                                    <span class="truncate">{{ $serviceName }}</span>
                                    <x-ui.option-check />
                                </button>
                            @endforeach
                        @endif
            </x-table.filter>
            {{-- The table header, with its Name sort, is hidden on small screens (app.css, max-width: 768px). --}}
            <div class="min-[769px]:hidden">
                <x-table.sort square>
                            @foreach (['default' => 'Default order', 'name_asc' => 'Name A–Z', 'name_desc' => 'Name Z–A'] as $value => $label)
                                <button type="button" class="listbox-option" wire:click="setTableSort('{{ $value }}')" @click="open = false">
                                    <span>{{ $label }}</span>
                                    @if ($tableSort === $value)<span>✓</span>@endif
                                </button>
                            @endforeach
                </x-table.sort>
            </div>
                @can('manageEnvironment', $resource)
                    {{-- Do not disable Add based on readyToLoad: modal-input uses wire:ignore, so a
                         disabled attribute painted on first load would never re-enable. --}}
                    <x-modal-input title="New Environment Variable" :closeOutside="false">
                        <x-slot:content>
                            <x-ui.button variant="primary" size="sm">
                                <x-reicon name="plus" class="size-3.5" />
                                Add
                            </x-ui.button>
                        </x-slot:content>
                        <livewire:project.shared.environment-variable.add :resource="$resource" />
                    </x-modal-input>
                @endcan
        </x-table.toolbar>
    @endif

    @if ($view === 'normal')
        @if (! $readyToLoad)
            <div id="environment-table-section"
                class="application-settings-section-body mt-1 w-full lg:p-6! scroll-mt-28" role="status">
                <span class="sr-only">Loading environment variables</span>
                <x-skeleton.table flush :rows="6" />
            </div>
        @else
            @php
                $totalRows = $this->environmentVariableRowCount;
                $currentPage = $this->currentEnvironmentVariablePage;
                $lastPage = $this->environmentVariableLastPage;
                $firstVisibleRow = $totalRows === 0 ? 0 : ($currentPage - 1) * $perPage + 1;
                $lastVisibleRow = min($currentPage * $perPage, $totalRows);
            @endphp
            <div id="environment-table-section"
                class="application-settings-section-body relative mt-1 w-full scroll-mt-28 lg:p-6!">
                @if ($this->isSearchActive && $totalRows === 0)
                    <x-empty size="sm" title="No environment variables found"
                        description="No variables match your search." />
                @elseif ($totalRows > 0)
                    <div class="relative">
<x-ui.table label="Environment variables" min-width="54.5rem" class="transition-all"
                                wire:loading.class="pointer-events-none opacity-40 blur-[2px]"
                                wire:target="toggleVariableFilter,toggleServiceFilter,clearFilters,setEnvironmentFilter,setTableSort,setEnvironmentVariablePage,previousEnvironmentVariablePage,nextEnvironmentVariablePage"
    :columns="'minmax(14rem,2.5fr) 5rem '.($showEnvironmentType ? '6rem ' : '').'4.5rem 5rem 5rem 4.5rem 7rem'">
<x-slot:head>
                            <x-ui.table.th><x-table.sort-header label="Name" asc="name_asc" desc="name_desc"
                                action="setTableSort" :current="$tableSort" /></x-ui.table.th>
                            <x-ui.table.th align="center">Managed</x-ui.table.th>
                            @if ($showEnvironmentType)
                                <x-ui.table.th>Type</x-ui.table.th>
                            @endif
                            <x-ui.table.th align="center">Literal</x-ui.table.th>
                            <x-ui.table.th align="center">Multiline</x-ui.table.th>
                            <x-ui.table.th align="center">Buildtime</x-ui.table.th>
                            <x-ui.table.th align="center">Runtime</x-ui.table.th>
                            <x-ui.table.th align="right">Actions</x-ui.table.th>
                        </x-slot:head>
                            @php $renderedScope = null; @endphp
                            @foreach ($this->environmentVariablePageRows as $row)
                            @if ($groupByScope && $row['scope'] !== $renderedScope)
                                @php $renderedScope = $row['scope']; @endphp
                                <div class="flex items-center gap-2 border-b border-neutral-200 bg-neutral-50 px-4 py-2 text-[12px] font-semibold text-neutral-700 dark:border-white/[0.08] dark:bg-white/[0.015] dark:text-fg">
                                    {{ $renderedScope === 'preview' ? 'Preview deployments' : 'Production' }}
                                </div>
                            @endif
                            @if ($row['kind'] === 'managed')
                                <livewire:project.shared.environment-variable.show wire:key="{{ $row['id'] }}"
                                    :env="$row['environmentVariable']" :type="$resource->type()"
                                    :composeInfo="$row['composeInfo']" :showEnvironmentType="$showEnvironmentType" />
                            @else
                                <livewire:project.shared.environment-variable.show-hardcoded
                                    wire:key="{{ $row['id'] }}" :env="$row['environmentVariable']"
                                    :isPreview="$row['scope'] === 'preview'" :showEnvironmentType="$showEnvironmentType"
                                    :resourceableType="get_class($resource)" :resourceableId="$resource->id" />
                            @endif
                            @endforeach
                            <x-slot:footer>
<x-table-pagination :from="$firstVisibleRow" :to="$lastVisibleRow" :total="$totalRows"
                            :current-page="$currentPage" :last-page="$lastPage"
                            wire-target="setEnvironmentVariablePage,previousEnvironmentVariablePage,nextEnvironmentVariablePage"
                            first-action="setEnvironmentVariablePage(1)"
                            previous-action="previousEnvironmentVariablePage"
                            next-action="nextEnvironmentVariablePage"
                            last-action="setEnvironmentVariablePage({{ $lastPage }})">
                            <x-slot:pageSize>
                                <x-page-size-select model="perPage" livewire storage-key="coolify.page-size.environment-variables" />
                            </x-slot:pageSize>
                        </x-table-pagination>
</x-slot:footer>
</x-ui.table>
<x-table.loading
                                target="toggleVariableFilter,toggleServiceFilter,clearFilters,setEnvironmentFilter,setTableSort,setEnvironmentVariablePage,previousEnvironmentVariablePage,nextEnvironmentVariablePage"
                                text="Loading environment variables..." />
</div>
                @else
                    <div class="relative min-h-40">
                        <div wire:loading.class="pointer-events-none opacity-40 blur-[2px]" wire:target="clearFilters">
                            <x-empty size="sm" title="No environment variables"
                                description="Add your first variable with the + Add button above."
                                icon-name="variables" />
                        </div>
                        <x-table.loading target="clearFilters" text="Loading environment variables..." />
                    </div>
                @endif
            </div>
        @endif
    @endif
</div>
