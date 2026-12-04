{{-- "Config versions" of Proxy › Configuration (Livewire\Server\Proxy\ConfigVersions), newest first (n4 Versions): a row
     opens what it changed and the rollback (n4 VersionDialog). The section is the root: the left column of the Traefik page
     and the divider between sections need it as a sibling of the others. --}}
@php
    $cell = 'min-w-0 truncate text-[12px] text-neutral-600 dark:text-fg-dim';
@endphp
<x-ui.section id="server-proxy-versions-section" title="Config versions" wire:init="detectChanges" data-proxy-versions
        info="Every change of the files, newest first: by Coolify (a save, a rollback) or on the server ('Outside Coolify', found when this page opens). Open one to see what it changed or to roll back to it. The newest {{ \App\Models\ProxyConfigVersion::KEEP }} versions are kept.">
        @if ($versions->total() === 0)
            <x-ui.empty size="sm" icon="time-back" title="No config versions yet." />
        @else
            <x-ui.table label="Config versions" columns="9rem minmax(14rem,1fr) 9rem 8.5rem 8rem" class="transition-opacity"
                wire:loading.class="opacity-50 pointer-events-none" wire:target="previousPage,nextPage,perPage">
                <x-slot:head>
                    <x-ui.table.th class="pl-5">Version</x-ui.table.th>
                    <x-ui.table.th>Change</x-ui.table.th>
                    <x-ui.table.th>By</x-ui.table.th>
                    <x-ui.table.th>When</x-ui.table.th>
                    <x-ui.table.th>Result</x-ui.table.th>
                </x-slot:head>
                @foreach ($versions as $version)
                    <x-ui.table.row wire:key="proxy-version-{{ $version->id }}" clickable
                        class="cursor-pointer" wire:click="openVersion({{ $version->id }})" data-proxy-version="{{ $version->number }}">
                        <x-ui.table.cell class="flex min-w-0 items-center gap-2 pl-5">
                            <span class="font-medium text-neutral-950 tabular-nums dark:text-fg">v{{ $version->number }}</span>
                            @if ($version->number === $newest)
                                <x-ui.badge variant="tag" tone="accent">Active</x-ui.badge>
                            @endif
                        </x-ui.table.cell>
                        <x-ui.table.cell label="Change" class="min-w-0 truncate text-[12.5px] text-neutral-950 dark:text-fg" title="{{ $version->summary }}">{{ $version->summary }}</x-ui.table.cell>
                        <x-ui.table.cell label="By" class="{{ $cell }}">{{ $version->by ?? 'Coolify' }}</x-ui.table.cell>
                        <x-ui.table.cell label="When" class="{{ $cell }} tabular-nums" title="{{ $version->created_at->toDayDateTimeString() }}">{{ $version->created_at->format('M j, h:i A') }}</x-ui.table.cell>
                        <x-ui.table.cell label="Result" class="min-w-0">
                            @if ($version->result === 'rolled_back')
                                <x-ui.badge variant="text" tone="neutral">Rolled back</x-ui.badge>
                            @else
                                <x-ui.badge variant="text" tone="success">Applied</x-ui.badge>
                            @endif
                        </x-ui.table.cell>
                    </x-ui.table.row>
                @endforeach
                <x-slot:footer>
                    <x-table-pagination :from="$versions->firstItem()" :to="$versions->lastItem()" :total="$versions->total()"
                        :current-page="$versions->currentPage()" :last-page="$versions->lastPage()" wire-target="previousPage,nextPage,perPage"
                        previous-action="previousPage" next-action="nextPage">
                        <x-slot:pageSize>
                            <x-page-size-select model="perPage" livewire storage-key="coolify.page-size.server-proxy-versions" />
                        </x-slot:pageSize>
                    </x-table-pagination>
                </x-slot:footer>
            </x-ui.table>
        @endif
    {{-- One version: what it changed against the version before it, and "Roll back to vN" (n4 VersionDialog). --}}
    <x-ui.dialog size="xl" wire-open="dialog"
        :title="$opened ? 'v'.$opened->number.' · '.$opened->summary : 'Config version'"
        :description="$opened ? implode(' · ', array_filter([$opened->result === 'rolled_back' ? 'Rolled back' : 'Applied', $opened->by ?? 'Coolify', $opened->created_at->format('M j, h:i A'), $opened->number === $newest ? 'The proxy uses this version' : null])) : null">
        @if ($opened)
            <div class="grid gap-4" data-proxy-version-dialog>
                @if (! $canSee)
                    <x-ui.notice variant="row" tone="accent" title="Only people who can change this server see what a version changed"
                        detail="The files can hold passwords and tokens." />
                @elseif ($patch === '')
                    <x-ui.notice variant="row" tone="accent" title="No file changed" detail="The same files as v{{ $opened->number - 1 }}." />
                @else
                    <x-ui.diff :patch="$patch" />
                @endif
            </div>
        @endif
        <x-slot:footer>
            <x-ui.button x-on:click="open = false">Close</x-ui.button>
            @if ($opened && $canSee && $opened->number !== $newest)
                <x-ui.confirm title="Roll back to v{{ $opened->number }}?" confirm-label="Roll back" action="rollback({{ $opened->id }})"
                    description="The files go back to how they were in v{{ $opened->number }}: changes since then are undone, dynamic files added since are deleted and deleted ones come back. The proxy uses the dynamic files at once; a change of docker-compose.yml needs a proxy restart. This writes a new version; the ones after v{{ $opened->number }} stay in the history, so you can roll forward again later.">
                    <x-slot:trigger>
                        <x-ui.button variant="primary"  data-proxy-rollback="{{ $opened->number }}">Roll back to v{{ $opened->number }}</x-ui.button>
                    </x-slot:trigger>
                </x-ui.confirm>
            @endif
        </x-slot:footer>
    </x-ui.dialog>
</x-ui.section>
