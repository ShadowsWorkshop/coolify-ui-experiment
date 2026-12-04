{{-- A server card (grid view of /servers and the map hover card). Alpine scope: `server` (a row of the
     servers page), plus openPatches() and $wire.toggleStar() of the page. --}}
<article {{ $attributes->class(['card-tile group relative flex min-h-28 flex-col p-3']) }}>
    <a :href="server.href" {{ wireNavigate() }} class="absolute inset-0 rounded-[inherit]"
        :aria-label="`Open ${server.name}`" :title="server.name"></a>
    {{-- Head (.server-card-head, a container): the name line (name, status badge, star), then the status line.
         On a narrow card the badge shows only its dot, and the status line starts with the state word, so
         the state is always text (resources/css/ui/data.css). --}}
    <div class="server-card-head" x-bind:data-state="server.badge?.state">
        <div class="flex min-w-0 items-center gap-2">
            <x-server-icon bind="server.iconUrl" :size="28" class="resource-glyph" />
            <div class="server-name-line">
                <h2 class="server-name min-w-0 truncate text-[15px]! leading-5! font-semibold! text-black dark:text-fg" x-text="server.name"></h2>
                <x-ui.badge class="server-card-badge shrink-0" x-show="server.badge" x-bind:data-tone="server.badge?.tone ?? 'neutral'"
                    x-bind:data-state="server.badge?.state"><span class="server-badge-label" x-text="server.badge?.label"></span></x-ui.badge>
            </div>
            <x-star-button item="server" class="server-card-star relative z-10 ml-auto shrink-0" />
        </div>
        {{-- Status line: the state word (only with a collapsed badge), then why the badge is not Online
             ("Proxy not running", "Coolify does not connect: unreachable 7+ days"). --}}
        <p class="server-status-line mt-1.5 line-clamp-2 text-[12px] leading-4 text-neutral-500 dark:text-fg-dim" x-show="server.badge"
            x-bind:data-text="server.badge?.note ? 'yes' : 'no'"><span class="server-status-note server-state-label" aria-hidden="true"
                x-bind:data-tone="server.badge?.tone" x-text="server.badge?.label"></span><span class="server-state-sep" aria-hidden="true"
                x-show="server.badge?.note"> · </span><span class="server-status-note" x-bind:data-tone="server.badge?.tone"
                x-text="server.badge?.note"></span></p>
    </div>
    <p class="mt-2 line-clamp-2 text-[13px] leading-5 text-neutral-500 dark:text-fg-dim" x-show="server.description"
        x-text="server.description"></p>

    <x-server-usage-rings uuid="server.uuid" target="server" class="mt-auto pt-3" />

    <div x-show="server.patchBadges.some(badge => badge.type !== 'success')"
        class="relative z-10 flex cursor-pointer flex-wrap gap-1.5 pt-2"
        role="link" tabindex="0" aria-label="Open patches" :data-tooltip="server.patchCheckedAt"
        @click.prevent.stop="openPatches(server.patchesHref)"
        @keydown.enter.prevent.stop="openPatches(server.patchesHref)">
        <template x-for="badge in server.patchBadges.filter(badge => badge.type !== 'success')" :key="badge.label">
            <x-status-badge :dynamic="true">
                <x-ui.badge.dot x-bind:data-tone="badge.type === 'warning' ? 'warning' : 'error'" />
                <span class="truncate" x-text="badge.label"></span>
            </x-status-badge>
        </template>
    </div>
</article>
