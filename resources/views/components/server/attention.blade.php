{{--
    "Action required" of a server: what to fix, most urgent first, with an Active and an Ignored tab. An item is a
    notice row with "Ignore" (it moves to Ignored and stops counting) and a link to where it is fixed. Used by the
    server Overview (App\Support\ServerHealth) and Security › Overview (App\Support\ServerSecurityAttention). The
    page's Livewire component has ignoreAttention($key) and restoreAttention($key).
    <x-server.attention id="server-attention-section" :items="$health->items" :ignored="$health->ignored"
        :can-update="$canUpdate" storage-key="coolify.page-size.server-attention" />
--}}
@props([
    'id',
    'title' => 'Action required',
    'info' => 'What to fix on this server, most urgent first.',
    // list<array{key, tone, icon, title, reason, href, link, click?}>; `code` in backticks in a reason shows as inline code; the ignored ones also have `ignored` (at, by).
    // `click`: an Alpine expression for a button (labelled `link`) instead of the link, for a fix on the same page.
    'items' => [],
    'ignored' => [],
    'canUpdate' => false,
    // Where the page sizes of the two lists are kept (the ignored list adds "-ignored").
    'storageKey',
    'emptyTitle' => 'Everything is fine',
    'emptyTestid' => 'server-all-good',
])

<div x-data="{ tab: 'active' }" class="min-w-0">
    <x-ui.section :id="$id" :title="$title" :info="$info">
        <x-slot:actions>
            <div role="tablist" aria-label="Attention items"
                class="inline-flex rounded-lg border border-neutral-200 p-0.5 text-[12px] dark:border-white/[0.08]">
                @foreach (['active' => ['Active', count($items)], 'ignored' => ['Ignored', count($ignored)]] as $tabKey => [$tabLabel, $tabCount])
                    <button type="button" role="tab" data-attention-tab="{{ $tabKey }}" @click="tab = '{{ $tabKey }}'"
                        :aria-selected="tab === '{{ $tabKey }}'"
                        :class="tab === '{{ $tabKey }}' ? 'bg-neutral-100 text-neutral-950 dark:bg-white/[0.08] dark:text-fg' : 'text-neutral-500 hover:text-neutral-900 dark:text-fg-dim dark:hover:text-fg'"
                        class="inline-flex items-center gap-1.5 rounded-md px-2.5 py-1 font-medium transition-colors">
                        {{ $tabLabel }}
                        <span class="tabular-nums opacity-60">{{ $tabCount }}</span>
                    </button>
                @endforeach
            </div>
        </x-slot:actions>

        <div x-show="tab === 'active'" role="tabpanel">
            @if ($items === [])
                <x-ui.notice variant="row" tone="success" :title="$emptyTitle" data-testid="{{ $emptyTestid }}" />
            @else
                <div x-data="{ page: 1, pageSize: 5, total: {{ count($items) }}, get totalPages() { return Math.max(1, Math.ceil(this.total / this.pageSize)) } }">
                <div class="flex flex-col gap-2">
                    @foreach ($items as $item)
                        @php
                            // `code` in a reason shows as inline code; the rest is escaped.
                            $reasonHtml = new \Illuminate\Support\HtmlString(preg_replace('/`([^`]+)`/', '<code class="ui-code">$1</code>', e($item['reason'])));
                        @endphp
                        <x-ui.notice x-show="Math.ceil({{ $loop->iteration }} / pageSize) === page" variant="row" :tone="$item['tone']" :icon="$item['icon']" :title="$item['title']" :detail="$reasonHtml"
                            data-attention="{{ $item['key'] }}" wire:key="attention-{{ $item['key'] }}">
                            <x-slot:action>
                                @if ($canUpdate)
                                    <x-ui.button size="sm" variant="ghost" wire:click="ignoreAttention('{{ $item['key'] }}')"
                                        loading-target="ignoreAttention">Ignore</x-ui.button>
                                @endif
                                @if ($item['href'])
                                    {{-- A link to a section of this page is a plain anchor. --}}
                                    <x-ui.button size="sm" :href="$item['href']" :navigate="! str_starts_with($item['href'], '#')">{{ $item['link'] }} <x-reicon name="arrow-right" class="size-3.5" /></x-ui.button>
                                @elseif (filled($item['click'] ?? null))
                                    <x-ui.button size="sm" x-on:click="{{ $item['click'] }}">{{ $item['link'] }}</x-ui.button>
                                @endif
                            </x-slot:action>
                        </x-ui.notice>
                    @endforeach
                </div>
                <x-client-pagination total="total" class="mt-3" page-size-model="pageSize" :options="[5, 10, 25]"
                    :storage-key="$storageKey" summary="`${(page - 1) * pageSize + 1}–${Math.min(page * pageSize, total)} of ${total}`" />
                </div>
            @endif
        </div>

        <div x-show="tab === 'ignored'" x-cloak role="tabpanel">
            @if ($ignored === [])
                <p class="text-[13px] text-neutral-500 dark:text-fg-dim">No ignored items. Ignore an item to stop it from counting in the server status.</p>
            @else
                <div x-data="{ page: 1, pageSize: 5, total: {{ count($ignored) }}, get totalPages() { return Math.max(1, Math.ceil(this.total / this.pageSize)) } }">
                <div class="flex flex-col gap-2">
                    @foreach ($ignored as $item)
                        @php
                            $ignoredAt = filled($item['ignored']['at'] ?? null) ? \Illuminate\Support\Carbon::parse($item['ignored']['at']) : null;
                        @endphp
                        <x-ui.notice x-show="Math.ceil({{ $loop->iteration }} / pageSize) === page" variant="row" tone="neutral" :icon="$item['icon']" :title="$item['title']"
                            :detail="'Ignored'.(filled($item['ignored']['by'] ?? null) ? ' by '.$item['ignored']['by'] : '').($ignoredAt ? ' '.$ignoredAt->diffForHumans() : '').'. '.$item['reason']"
                            data-ignored="{{ $item['key'] }}" wire:key="ignored-{{ $item['key'] }}">
                            @if ($canUpdate)
                                <x-slot:action>
                                    <x-ui.button size="sm" wire:click="restoreAttention('{{ $item['key'] }}')"
                                        loading-target="restoreAttention">Unignore</x-ui.button>
                                </x-slot:action>
                            @endif
                        </x-ui.notice>
                    @endforeach
                </div>
                <x-client-pagination total="total" class="mt-3" page-size-model="pageSize" :options="[5, 10, 25]"
                    :storage-key="$storageKey.'-ignored'" summary="`${(page - 1) * pageSize + 1}–${Math.min(page * pageSize, total)} of ${total}`" />
                </div>
            @endif
        </div>
    </x-ui.section>
</div>
