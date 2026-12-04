{{-- Sidebar update card: the version jump (current → latest), what the release brings (counts from the
     release notes), and the upgrade action. Data: $currentVersion, $latestVersion, $releaseSummary.
     Alpine: showProgress, modalOpen (upgradeModal); the dismissed state is $store.coolifyUpdate (resources/js/app.js). --}}
@php
    $rows = [
        ['star', 'text-violet-500 dark:text-violet-400', (int) data_get($releaseSummary, 'features', 0), 'New features'],
        ['bandage', 'text-sky-500 dark:text-sky-400', (int) data_get($releaseSummary, 'fixes', 0), 'Bug fixes'],
        ['hexagon-alert', 'update-card-icon-breaking text-amber-400', (int) data_get($releaseSummary, 'breaking', 0), 'Breaking changes'],
        ['shield-star', 'update-card-icon-security text-rose-500', (int) data_get($releaseSummary, 'security', 0), 'Security fixes'],
    ];
    $notesUrl = 'https://github.com/coollabsio/coolify/releases/tag/v'.ltrim($latestVersion, 'v');
@endphp
<div class="overflow-hidden rounded-[10px] border border-neutral-200 bg-white dark:border-white/[0.08] dark:bg-white/[0.03]">
    <div class="px-3 pt-2.5 pb-3">
        <div class="flex items-center justify-between">
            <span class="text-[12px] font-semibold text-black dark:text-fg"
                x-text="showProgress ? 'Updating…' : 'Update available'">Update available</span>
            <button type="button" x-show="!showProgress" title="Hide until the next version" aria-label="Dismiss"
                @click="$store.coolifyUpdate.dismiss()"
                class="-mr-1 shrink-0 rounded p-0.5 text-neutral-300 transition-colors hover:text-neutral-500 dark:text-white/25 dark:hover:text-white/55">
                <svg viewBox="0 0 12 12" fill="none" class="size-2.5" aria-hidden="true"><path d="M2 2l8 8M10 2 2 10" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" /></svg>
            </button>
        </div>
        <div class="mt-3 flex items-center gap-1.5">
            <span class="rounded-md bg-neutral-100 px-1.5 py-0.5 font-mono text-[11px] text-neutral-500 dark:bg-white/[0.05] dark:text-fg-dim">{{ $currentVersion }}</span>
            <span class="relative h-px flex-1 bg-gradient-to-r from-neutral-300 to-coollabs dark:from-white/15 dark:to-brand-light">
                <span class="absolute -right-0.5 -top-[3px] size-[7px] rotate-45 border-r border-t border-coollabs dark:border-brand-light"></span>
            </span>
            <span class="update-version-sparkle rounded-md px-1.5 py-0.5 font-mono text-[11px] font-semibold">{{ $latestVersion }}</span>
        </div>
    </div>
    <div class="px-1.5 pb-2.5">
        @foreach ($rows as [$icon, $tone, $count, $label])
            <div class="flex h-7 items-center gap-2 rounded-md px-1.5 text-[12px] text-neutral-500 dark:text-fg-dim">
                <x-reicon :name="$icon" class="size-4 shrink-0 {{ $tone }}" />
                <span class="min-w-[2ch] shrink-0 font-semibold tabular-nums text-black dark:text-fg">{{ $count }}</span>
                <span class="-ml-1 min-w-0 truncate">{{ $label }}</span>
            </div>
        @endforeach
    </div>
    <div class="flex items-center gap-1.5 border-t border-neutral-200 py-2 pl-2.5 pr-2 dark:border-white/[0.06]">
        <a href="{{ $notesUrl }}" target="_blank" rel="noopener"
            class="whitespace-nowrap text-[10.5px] text-neutral-500 hover:text-black dark:text-fg-dim dark:hover:text-fg">Release notes ↗</a>
        <x-ui.button variant="primary" size="sm" class="ml-auto !rounded-[10px]" x-on:click="modalOpen=true">
            <x-reicon name="bolt" variant="duotone" class="size-3.5 shrink-0" />
            <span x-text="showProgress ? 'Progress' : 'Upgrade'">Upgrade</span>
        </x-ui.button>
    </div>
</div>
