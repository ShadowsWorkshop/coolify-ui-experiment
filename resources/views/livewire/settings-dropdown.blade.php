<div x-data="{
    search: '',
    allEntries: [],
    page: 1,
    perPage: 1,
    init() {
        // Load all entries when component initializes
        this.allEntries = @js($entries->toArray());
    },
    markEntryAsRead(tagName) {
        // Update the entry in our local Alpine data
        const entry = this.allEntries.find(e => e.tag_name === tagName);
        if (entry) {
            entry.is_read = true;
        }
        // Call Livewire to update server-side
        $wire.markAsRead(tagName);
    },
    markAllEntriesAsRead() {
        // Update all entries in our local Alpine data
        this.allEntries.forEach(entry => {
            entry.is_read = true;
        });
        // Call Livewire to update server-side
        $wire.markAllAsRead();
    },
    get filteredEntries() {
        let entries = [...this.allEntries];

        // Apply search filter if search term exists
        if (this.search && this.search.trim() !== '') {
            const searchLower = this.search.trim().toLowerCase();
            entries = entries.filter(entry => {
                return (entry.title?.toLowerCase().includes(searchLower) ||
                    entry.content?.toLowerCase().includes(searchLower) ||
                    entry.tag_name?.toLowerCase().includes(searchLower));
            });
        }

        // Always sort: unread first, then by published date (newest first)
        return entries.sort((a, b) => {
            // First sort by read status (unread first)
            if (a.is_read !== b.is_read) {
                return a.is_read ? 1 : -1; // unread (false) comes before read (true)
            }
            // Then sort by published date (newest first)
            return new Date(b.published_at) - new Date(a.published_at);
        });
    },
    get paginatedEntries() {
        const start = (this.page - 1) * this.perPage;

        return this.filteredEntries.slice(start, start + this.perPage);
    },
    get lastPage() {
        return Math.max(1, Math.ceil(this.filteredEntries.length / this.perPage));
    },
    get firstVisibleEntry() {
        return this.filteredEntries.length === 0 ? 0 : ((this.page - 1) * this.perPage) + 1;
    },
    get lastVisibleEntry() {
        return Math.min(this.page * this.perPage, this.filteredEntries.length);
    },
    goToPage(page) {
        this.page = Math.min(Math.max(page, 1), this.lastPage);
    }
}" class="{{ in_array($trigger, ['changelog-sidebar', 'account-menu'], true) ? 'w-full' : '' }}">
    @if ($trigger === 'changelog-sidebar')
        <button wire:click="openWhatsNewModal" type="button" title="What's New" aria-label="What's New"
            class="relative text-left menu-item">
            <svg class="menu-item-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                    d="M9.813 15.904 9 18.75l-.813-2.846a4.5 4.5 0 0 0-3.091-3.091L2.25 12l2.846-.813a4.5 4.5 0 0 0 3.091-3.091L9 5.25l.813 2.846a4.5 4.5 0 0 0 3.091 3.091L15.75 12l-2.846.813a4.5 4.5 0 0 0-3.091 3.091ZM18.259 8.715 18 9.75l-.259-1.035a3.375 3.375 0 0 0-2.456-2.456L14.25 6l1.035-.259a3.375 3.375 0 0 0 2.456-2.456L18 2.25l.259 1.035a3.375 3.375 0 0 0 2.456 2.456L21.75 6l-1.035.259a3.375 3.375 0 0 0-2.456 2.456ZM16.894 20.567 16.5 21.75l-.394-1.183a2.25 2.25 0 0 0-1.423-1.423L13.5 18.75l1.183-.394a2.25 2.25 0 0 0 1.423-1.423l.394-1.183.394 1.183a2.25 2.25 0 0 0 1.423 1.423l1.183.394-1.183.394a2.25 2.25 0 0 0-1.423 1.423Z" />
            </svg>
            <span class="text-left menu-item-label" :class="collapsed && 'lg:hidden'">What's New</span>
            @if ($unreadCount > 0)
                <span
                    class="absolute right-2 top-1/2 -translate-y-1/2 bg-error text-white text-[10px] rounded-full min-w-4 h-4 px-1 flex items-center justify-center"
                    aria-label="{{ $unreadCount }} unread changelog {{ Str::plural('entry', $unreadCount) }}">
                    {{ $unreadCount > 9 ? '9+' : $unreadCount }}
                </span>
            @endif
        </button>
    @elseif ($trigger === 'account-menu')
        <button wire:click="openWhatsNewModal" type="button"
            class="listbox-option relative w-full text-left">
            <span class="flex items-center gap-2">
                <svg class="size-4 opacity-80" fill="none" stroke="currentColor" viewBox="0 0 24 24"
                    aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                        d="M9.813 15.904 9 18.75l-.813-2.846a4.5 4.5 0 0 0-3.091-3.091L2.25 12l2.846-.813a4.5 4.5 0 0 0 3.091-3.091L9 5.25l.813 2.846a4.5 4.5 0 0 0 3.091 3.091L15.75 12l-2.846.813a4.5 4.5 0 0 0-3.091 3.091ZM18.259 8.715 18 9.75l-.259-1.035a3.375 3.375 0 0 0-2.456-2.456L14.25 6l1.035-.259a3.375 3.375 0 0 0 2.456-2.456L18 2.25l.259 1.035a3.375 3.375 0 0 0 2.456 2.456L21.75 6l-1.035.259a3.375 3.375 0 0 0-2.456 2.456Z" />
                </svg>
                What's New
            </span>
            @if ($unreadCount > 0)
                <span
                    class="ml-auto flex h-4 min-w-4 items-center justify-center rounded-full bg-error px-1 text-[10px] text-white"
                    aria-label="{{ $unreadCount }} unread changelog {{ Str::plural('entry', $unreadCount) }}">
                    {{ $unreadCount > 9 ? '9+' : $unreadCount }}
                </span>
            @endif
        </button>
    @endif

    <!-- What's New Modal -->
    @if ($showWhatsNewModal)
        <x-ui.dialog.panel show="true" close="$wire.closeWhatsNewModal()" id="whats-new-dialog" size="auto" flush
            :autofocus="false" panel-class="w-full! max-w-5xl max-h-[calc(100dvh-3rem)] overflow-hidden"
            body-class="flex min-h-0 flex-1 flex-col">
            <x-slot:media>
                <div class="flex size-8 shrink-0 items-center justify-center rounded-lg bg-neutral-100 text-neutral-500 dark:bg-white/[0.025] dark:text-fg-dim">
                    <svg class="size-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"
                                aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                                    d="M9.813 15.904 9 18.75l-.813-2.846a4.5 4.5 0 0 0-3.091-3.091L2.25 12l2.846-.813a4.5 4.5 0 0 0 3.091-3.091L9 5.25l.813 2.846a4.5 4.5 0 0 0 3.091 3.091L15.75 12l-2.846.813a4.5 4.5 0 0 0-3.091 3.091ZM18.259 8.715 18 9.75l-.259-1.035a3.375 3.375 0 0 0-2.456-2.456L14.25 6l1.035-.259a3.375 3.375 0 0 0 2.456-2.456L18 2.25l.259 1.035a3.375 3.375 0 0 0 2.456 2.456ZM16.894 20.567 16.5 21.75l-.394-1.183a2.25 2.25 0 0 0-1.423-1.423L13.5 18.75l1.183-.394a2.25 2.25 0 0 0 1.423-1.423l.394-1.183.394 1.183a2.25 2.25 0 0 0 1.423 1.423l1.183.394-1.183.394a2.25 2.25 0 0 0-1.423 1.423Z" />
                            </svg>
                </div>
            </x-slot:media>
            <x-slot:header>
                <div class="flex flex-wrap items-center gap-2">
                    <h3 id="whats-new-dialog-title" class="ui-dialog-title">What's new</h3>
                    <x-ui.badge variant="tag">{{ $currentVersion }}</x-ui.badge>
                </div>
                <p class="ui-dialog-description">Product updates, fixes, and improvements.</p>
            </x-slot:header>
            <x-slot:actions>
                @if (isDev())
                    <x-forms.button wire:click="manualFetchChangelog" class="gap-1.5">
                        <svg class="size-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"
                            aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                                d="M20 11a8.1 8.1 0 0 0-15.5-2M4 4v5h5m-5 4a8.1 8.1 0 0 0 15.5 2m.5 5v-5h-5" />
                        </svg>
                        Fetch Latest
                    </x-forms.button>
                @endif
                @if ($unreadCount > 0)
                    <x-forms.button @click="markAllEntriesAsRead">
                        Mark all read
                    </x-forms.button>
                @endif
            </x-slot:actions>

            <div class="flex shrink-0 items-center gap-3 border-b border-neutral-200 p-3 dark:border-white/[0.06]">
                <div class="w-full max-w-sm">
                    <x-ui.input type="search" icon="search" x-model="search" x-on:input="page = 1"
                        placeholder="Search updates" aria-label="Search updates" />
                </div>
                <span class="ml-auto hidden text-xs text-neutral-500 sm:block dark:text-fg-faint"
                    x-text="`${filteredEntries.length} ${filteredEntries.length === 1 ? 'update' : 'updates'}`"></span>
            </div>

            <div class="min-h-0 flex-1 overflow-y-auto p-4 scrollbar sm:p-5">
                <div x-show="filteredEntries.length > 0">
                    <template x-for="entry in paginatedEntries" :key="entry.tag_name">
                        <article>
                            <div class="mb-4 flex items-start gap-4">
                                <div class="min-w-0 flex-1">
                                    <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                                        <a :href="`https://github.com/coollabsio/coolify/releases/tag/${entry.tag_name}`"
                                            target="_blank" rel="noopener noreferrer"
                                            class="inline-flex min-w-0 items-center gap-1.5 text-sm font-semibold text-black hover:text-accent dark:text-fg"
                                            x-show="entry.title">
                                            <span class="truncate" x-text="entry.title"></span>
                                            <x-external-link />
                                        </a>
                                        <x-ui.badge variant="tag" tone="success" x-show="entry.tag_name === '{{ $currentVersion }}'">
                                            Current
                                        </x-ui.badge>
                                        <span class="text-xs text-neutral-500 dark:text-fg-faint"
                                            x-text="new Date(entry.published_at).toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' })">
                                        </span>
                                    </div>
                                </div>
                                <x-ui.button variant="ghost" size="sm" x-show="!entry.is_read"
                                    x-on:click="markEntryAsRead(entry.tag_name)" tooltip="Mark as read">
                                    Mark read
                                </x-ui.button>
                            </div>
                            <div
                                class="max-w-none text-sm leading-6 text-neutral-600 dark:text-fg-dim [&_a]:font-medium [&_a]:text-accent [&_code]:rounded [&_code]:bg-neutral-100 [&_code]:px-1 [&_code]:py-0.5 dark:[&_code]:bg-white/[0.06] [&_h2]:mb-2 [&_h2]:mt-5 [&_h2]:text-base [&_h2]:font-semibold [&_h2]:text-black dark:[&_h2]:text-fg [&_h3]:mb-2 [&_h3]:mt-4 [&_h3]:text-sm [&_h3]:font-semibold [&_h3]:text-black dark:[&_h3]:text-fg [&_li]:my-1 [&_ul]:ml-5 [&_ul]:list-disc"
                                x-html="entry.content_html"></div>
                        </article>
                    </template>
                </div>

                <x-ui.empty x-show="filteredEntries.length === 0" title="No updates found" icon="documentation"
                    size="sm" heading="h3">
                    <span x-show="search.trim() !== ''">No releases match your search.</span>
                    <span x-show="search.trim() === ''">There are no product updates available yet.</span>
                </x-ui.empty>
            </div>
            <div x-cloak x-show="filteredEntries.length > 0"
                class="flex min-h-14 shrink-0 items-center justify-between gap-3 border-t border-neutral-200 px-4 py-3 dark:border-white/[0.08]">
                <p class="text-[13px] text-neutral-500 dark:text-fg-dim">
                    Showing
                    <span class="tabular-nums text-black dark:text-fg"
                        x-text="`${firstVisibleEntry}–${lastVisibleEntry}`"></span>
                    of
                    <span class="tabular-nums text-black dark:text-fg" x-text="filteredEntries.length"></span>
                </p>
                <div class="inline-flex h-(--ui-h-md) overflow-hidden rounded-lg border border-neutral-200 dark:border-white/[0.10]">
                        <x-ui.button variant="ghost" square label="First page" x-on:click="goToPage(1)"
                            x-bind:disabled="page === 1" class="w-10 rounded-none border-r border-neutral-200 dark:border-white/[0.10]">
                            <svg class="size-3.5" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                <path d="M18 6L12 12L18 18M11 6L5 12L11 18" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" />
                            </svg>
                        </x-ui.button>
                        <x-ui.button variant="ghost" square label="Previous page" x-on:click="goToPage(page - 1)"
                            x-bind:disabled="page === 1" class="w-10 rounded-none border-r border-neutral-200 dark:border-white/[0.10]">
                            <svg class="size-3.5" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                <path d="M15 6L9 12L15 18" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" />
                            </svg>
                        </x-ui.button>
                    <span
                        class="flex min-w-12 items-center justify-center border-r border-neutral-200 px-3 text-[13px] tabular-nums text-black dark:border-white/[0.10] dark:text-fg"
                        x-text="page"></span>
                        <x-ui.button variant="ghost" square label="Next page" x-on:click="goToPage(page + 1)"
                            x-bind:disabled="page === lastPage" class="w-10 rounded-none border-r border-neutral-200 dark:border-white/[0.10]">
                            <svg class="size-3.5" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                <path d="M9 6L15 12L9 18" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" />
                            </svg>
                        </x-ui.button>
                        <x-ui.button variant="ghost" square label="Last page" x-on:click="goToPage(lastPage)"
                            x-bind:disabled="page === lastPage" class="w-10 rounded-none">
                            <svg class="size-3.5" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                <path d="M6 6L12 12L6 18M13 6L19 12L13 18" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" />
                            </svg>
                        </x-ui.button>
                </div>
            </div>
        </x-ui.dialog.panel>
    @endif
</div>
