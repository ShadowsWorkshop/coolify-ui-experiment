@php
    $groupLabel = 'px-2 pb-1 pt-2 text-[10px] font-medium uppercase tracking-wider text-neutral-400 dark:text-fg-faint';
@endphp

<div class="contents">
    @if ($scans->isNotEmpty())
        <x-application.settings-section id="packages-section" title="Packages and SBOM" collapsible
            helper="The software packages that Coolify found in the image, with their versions and licenses. The SBOM (software bill of materials) is the full list of these packages in a standard format (CycloneDX or SPDX). Download it for audits or for other security tools.">
            <x-slot:actions>
                <x-table.search pill placeholder="Search packages" loading-target="search"
                    wire:model.live.debounce.300ms="search" />
                @if (count($typeOptions) > 0)
                    <x-table.filter square title="Type" :active-count="count($types)" reset-action="resetFilters">
                        <span class="{{ $groupLabel }}">Type</span>
                        @foreach ($typeOptions as $option)
                            @php $selected = in_array($option, $types, true); @endphp
                            <button type="button" class="listbox-option" role="option"
                                aria-selected="{{ $selected ? 'true' : 'false' }}"
                                wire:click="toggleType({{ \Illuminate\Support\Js::from($option) }})">
                                <span class="truncate">{{ $option }}</span>
                                <x-ui.option-check />
                            </button>
                        @endforeach
                    </x-table.filter>
                @endif
                <x-ui.menu hover size="sm" label="Download SBOM" panel-class="min-w-56">
                    <x-slot:trigger>
                        <x-ui.button size="sm" >
                            <x-reicon name="download" class="size-3.5" />
                            Download SBOM
                            <x-reicon name="chevron-down" class="size-3.5" />
                        </x-ui.button>
                    </x-slot:trigger>
                    @foreach ($downloads as $download)
                        @if (count($downloads) > 1)
                            <x-ui.menu.heading class="max-w-72 truncate" title="{{ $download['image'] }}">{{ $download['image'] }}</x-ui.menu.heading>
                        @endif
                        <x-ui.menu.item :href="$download['cyclonedx']" :navigate="false" download>CycloneDX 1.6 JSON</x-ui.menu.item>
                        <x-ui.menu.item :href="$download['spdx']" :navigate="false" download>SPDX 2.3 JSON</x-ui.menu.item>
                    @endforeach
                </x-ui.menu>
            </x-slot:actions>

            {{-- The image picker is too wide for the header: it stays in a band (it shows only for 2 or more images). --}}
            @if (count($imageOptions) > 1)
                <x-table.toolbar class="mb-3">
                    <x-image-scan.image-select :options="$imageOptions" :selected="$images" action="showImage" />
                </x-table.toolbar>
            @endif

            @if ($truncated)
                <div class="mb-3">
                    <x-callout type="info" title="Too many packages">Only the first 10,000 are shown.</x-callout>
                </div>
            @endif

            <div class="relative">
                <x-table.loading target="search,toggleType,toggleImage,showImage,resetFilters,previousPage,nextPage,perPage" />
                @if ($items->isEmpty())
                    <x-empty size="sm" :title="$total === 0 ? 'No packages found.' : 'No matching packages'"
                        :description="$total === 0 ? null : 'Try another search, or reset the filters.'" />
                @else
                    <x-ui.table label="Packages" :min-width="$showsImage ? '46rem' : null"
                        :columns="$showsImage
                            ? 'minmax(10rem, 1.3fr) minmax(8rem, 1fr) 6rem minmax(8rem, 1fr) minmax(8rem, 1fr)'
                            : 'minmax(10rem, 1.4fr) minmax(8rem, 1fr) 6rem minmax(8rem, 1fr)'">
                        <x-slot:head>
                            <x-ui.table.th>Package</x-ui.table.th>
                            <x-ui.table.th>Version</x-ui.table.th>
                            <x-ui.table.th class="image-scan-secondary">Type</x-ui.table.th>
                            @if ($showsImage)
                                <x-ui.table.th class="image-scan-secondary">Image</x-ui.table.th>
                            @endif
                            <x-ui.table.th class="image-scan-secondary">License</x-ui.table.th>
                        </x-slot:head>
                        @foreach ($items as $package)
                            <x-ui.table.row wire:key="sbom-package-{{ $package['key'] }}">
                                <x-ui.table.cell>
                                    <span class="block truncate text-[12px] font-medium text-neutral-950 dark:text-fg"
                                        title="{{ $package['purl'] ?: $package['name'] }}">{{ $package['name'] }}</span>
                                </x-ui.table.cell>
                                <x-ui.table.cell label="Version">
                                    <span class="block truncate font-mono text-[11px] text-neutral-600 dark:text-fg-dim">{{ $package['version'] }}</span>
                                </x-ui.table.cell>
                                <x-ui.table.cell label="Type" class="image-scan-secondary">
                                    <span class="block truncate text-[11px] text-neutral-600 dark:text-fg-dim">{{ $package['type'] }}</span>
                                </x-ui.table.cell>
                                @if ($showsImage)
                                    <x-ui.table.cell label="Image" class="image-scan-secondary">
                                        <span class="block truncate text-[11px] text-neutral-500 dark:text-fg-faint" title="{{ $package['image'] }}">{{ $package['image'] }}</span>
                                    </x-ui.table.cell>
                                @endif
                                <x-ui.table.cell label="License" class="image-scan-secondary">
                                    <span class="block truncate text-[11px] text-neutral-600 dark:text-fg-dim"
                                        title="{{ implode(', ', $package['licenses']) }}">{{ implode(', ', $package['licenses']) }}</span>
                                </x-ui.table.cell>
                            </x-ui.table.row>
                        @endforeach
                    </x-ui.table>
                @endif
            </div>

            <x-table-pagination :from="$items->firstItem() ?? 0" :to="$items->lastItem() ?? 0" :total="$items->total()"
                :current-page="$items->currentPage()" :last-page="$items->lastPage()"
                wire-target="previousPage,nextPage,perPage" previous-action="previousPage('packagesPage')"
                next-action="nextPage('packagesPage')">
                <x-slot:pageSize>
                    <x-page-size-select model="perPage" livewire storage-key="coolify.page-size.image-scan-packages" />
                </x-slot:pageSize>
            </x-table-pagination>
        </x-application.settings-section>
    @endif
</div>
