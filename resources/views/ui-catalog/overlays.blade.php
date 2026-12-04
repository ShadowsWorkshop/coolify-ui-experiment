{{-- Overlays and navigation: dialog, confirm, popover, menu, command, tabs, disclosure, pager, section, card, rows. Owned by the overlays group. --}}
<section id="ui-overlays" class="flex flex-col gap-2">
    <x-ui.section title="Overlays" description="Dialog, drawer, confirm, popover, menu, command, tabs, disclosure, pager, section, card, rows." />

    {{-- Dialog: sizes, footer, header actions, side sheets, non-dismissable --}}
    <x-ui.section title="Dialog" description="x-ui.dialog: title, description, body, footer; sizes sm, md, lg, xl, full; Esc, scrim and × close it; focus stays inside.">
        <div class="flex flex-wrap gap-2">
            @foreach (['sm', 'md', 'lg', 'xl', 'full'] as $size)
                <x-ui.dialog :title="'Dialog '.$size" description="A short line under the title." :size="$size">
                    <x-slot:trigger><x-ui.button>Size {{ $size }}</x-ui.button></x-slot:trigger>
                    <div class="flex flex-col gap-3">
                        <label class="ui-confirm-label" for="catalog-dialog-{{ $size }}">Name</label>
                        <input id="catalog-dialog-{{ $size }}" class="input" type="text" value="production">
                        <p class="text-[12px] text-neutral-500 dark:text-fg-dim">The first field gets the focus on open.</p>
                    </div>
                    <x-slot:footer>
                        <x-ui.button x-on:click="open = false">Cancel</x-ui.button>
                        <x-ui.button variant="primary" x-on:click="open = false">Save</x-ui.button>
                    </x-slot:footer>
                </x-ui.dialog>
            @endforeach
            <x-ui.dialog title="With header actions" description="Buttons left of ×.">
                <x-slot:trigger><x-ui.button>Header actions</x-ui.button></x-slot:trigger>
                <x-slot:actions><x-ui.button>Refresh</x-ui.button></x-slot:actions>
                <p class="text-[13px]">A long body scrolls inside the dialog; the header and footer stay.</p>
                @for ($i = 1; $i <= 30; $i++)
                    <p class="py-1 text-[12px] text-neutral-500 dark:text-fg-dim">Line {{ $i }}</p>
                @endfor
            </x-ui.dialog>
            <x-ui.dialog title="Saving" description="Only the footer buttons close it." :dismissable="false">
                <x-slot:trigger><x-ui.button>Not dismissable</x-ui.button></x-slot:trigger>
                <p class="text-[13px]">Esc and the scrim do nothing here.</p>
                <x-slot:footer><x-ui.button x-on:click="open = false">Done</x-ui.button></x-slot:footer>
            </x-ui.dialog>
            <x-ui.dialog title="Outer dialog">
                <x-slot:trigger><x-ui.button>Nested</x-ui.button></x-slot:trigger>
                <p class="mb-3 text-[13px]">Esc closes only the top dialog.</p>
                <x-ui.dialog title="Inner dialog" size="sm">
                    <x-slot:trigger><x-ui.button>Open inner</x-ui.button></x-slot:trigger>
                    <p class="text-[13px]">Inner body.</p>
                </x-ui.dialog>
            </x-ui.dialog>
        </div>
    </x-ui.section>

    <x-ui.section title="Drawer" description="x-ui.dialog placement left or right: a side sheet with the same header, body and footer; sizes sm, md, lg.">
        <div class="flex flex-wrap gap-2">
            @foreach (['right' => 'md', 'left' => 'sm'] as $placement => $size)
                <x-ui.dialog :title="'Sheet from the '.$placement" description="Server details" :placement="$placement" :size="$size">
                    <x-slot:trigger><x-ui.button>{{ ucfirst($placement) }} sheet</x-ui.button></x-slot:trigger>
                    <x-ui.rows>
                        <x-ui.rows.row label="Name">localhost</x-ui.rows.row>
                        <x-ui.rows.row label="IP" mono>10.0.0.2</x-ui.rows.row>
                    </x-ui.rows>
                    <x-slot:footer><x-ui.button x-on:click="open = false">Close</x-ui.button></x-slot:footer>
                </x-ui.dialog>
            @endforeach
        </div>
    </x-ui.section>

    {{-- Confirm --}}
    <x-ui.section title="Confirm dialog" description="x-ui.confirm: primary and danger tone, typed confirmation, checkboxes. x-modal-confirmation (delete flow with password step) uses the same panel.">
        <div class="flex flex-wrap gap-2">
            <x-ui.confirm title="Restart the proxy?" description="Running deployments may fail for a short time." confirm-label="Restart">
                <x-slot:trigger><x-ui.button>Primary</x-ui.button></x-slot:trigger>
            </x-ui.confirm>
            <x-ui.confirm tone="danger" title="Delete api?" description="The application and its deployments are removed." confirm-text="api" confirm-label="Delete">
                <x-slot:trigger><x-ui.button variant="danger">Danger, typed</x-ui.button></x-slot:trigger>
            </x-ui.confirm>
            <x-ui.confirm tone="danger" title="Delete database?" description="Choose what else to remove." confirm-label="Delete"
                :checkboxes="[['id' => 'volumes', 'label' => 'Delete volumes', 'checked' => true], ['id' => 'backups', 'label' => 'Delete backups']]">
                <x-slot:trigger><x-ui.button variant="danger">Danger, checkboxes</x-ui.button></x-slot:trigger>
            </x-ui.confirm>
        </div>
    </x-ui.section>

    {{-- Popover and menu --}}
    <x-ui.section title="Popover and menu" description="x-ui.popover: any content at a trigger. x-ui.menu: items, headings, separators, checkable and danger items; arrow keys, Home, End, letters, Esc.">
        <div class="flex flex-wrap items-center gap-2">
            <x-ui.popover label="Clone URLs" width="20rem">
                <x-slot:trigger><x-ui.button>Popover</x-ui.button></x-slot:trigger>
                <div class="flex flex-col gap-2 p-2">
                    <label class="ui-confirm-label" for="catalog-popover-url">HTTPS</label>
                    <input id="catalog-popover-url" class="input" readonly value="https://example.com/repo.git">
                </div>
            </x-ui.popover>
            <x-ui.popover align="end">
                <x-slot:trigger><x-ui.button>Popover, end</x-ui.button></x-slot:trigger>
                <p class="p-2 text-[12px] text-neutral-600 dark:text-fg-dim">Aligned with the trigger's right edge.</p>
            </x-ui.popover>

            <x-ui.menu label="Actions" align="start">
                <x-slot:trigger><x-ui.button>Menu <x-reicon name="chevron-down" class="size-3.5" /></x-ui.button></x-slot:trigger>
                <x-ui.menu.heading>Resource</x-ui.menu.heading>
                <x-ui.menu.item icon="link" shortcut="O">Open</x-ui.menu.item>
                <x-ui.menu.item icon="code" href="#ui-overlays">Link item</x-ui.menu.item>
                <x-ui.menu.item disabled>Disabled item</x-ui.menu.item>
                <x-ui.menu.separator />
                <x-ui.menu.heading>View</x-ui.menu.heading>
                <x-ui.menu.item :checked="true" keep-open>Show stopped</x-ui.menu.item>
                <x-ui.menu.item :checked="false" keep-open>Show previews</x-ui.menu.item>
                <x-slot:danger>
                    <x-ui.menu.item icon="fire">Delete</x-ui.menu.item>
                </x-slot:danger>
            </x-ui.menu>

            <x-ui.menu label="Row actions">
                <x-slot:trigger>
                    <button type="button" class="icon-button" aria-label="Row actions"><x-reicon name="dots-horizontal" class="size-4" /></button>
                </x-slot:trigger>
                <x-ui.menu.item>Edit</x-ui.menu.item>
                <x-ui.menu.item>Duplicate</x-ui.menu.item>
                <x-ui.menu.item danger>Remove</x-ui.menu.item>
            </x-ui.menu>
        </div>
    </x-ui.section>

    {{-- Dropdown button --}}
    <x-ui.section title="Dropdown button" description="x-ui.menu hover: a button with a caret that opens its menu on hover (120ms; it closes 250ms after the pointer leaves the button and the menu), on click and with Enter, Space or ↓. Touch uses click. x-split-action: the main action and a hover caret.">
        <div class="flex flex-wrap items-center gap-2">
            <x-ui.menu hover label="New resource" align="start">
                <x-slot:trigger>
                    <x-ui.button variant="primary">
                        <x-reicon name="plus" class="size-3.5" />
                        New
                        <x-reicon name="chevron-down" class="size-3 opacity-55" />
                    </x-ui.button>
                </x-slot:trigger>
                <x-ui.menu.item icon="keys">Private key</x-ui.menu.item>
                <x-ui.menu.item icon="servers">Server</x-ui.menu.item>
                <x-ui.menu.item icon="sources">Source</x-ui.menu.item>
            </x-ui.menu>

            <x-ui.menu hover label="Export" align="start">
                <x-slot:trigger>
                    <x-ui.button>
                        <x-reicon name="download" class="size-3.5" />
                        Export
                        <x-reicon name="chevron-down" class="size-3 opacity-55" />
                    </x-ui.button>
                </x-slot:trigger>
                <x-ui.menu.item>CSV</x-ui.menu.item>
                <x-ui.menu.item>JSON</x-ui.menu.item>
            </x-ui.menu>

            <x-split-action id="catalog-split-action">
                <x-slot:main>
                    <x-reicon name="refresh" class="size-3.5" />
                    Redeploy
                </x-slot:main>
                <x-ui.menu.item icon="refresh" @click="open = false">Redeploy (without cache)</x-ui.menu.item>
                <x-ui.menu.item icon="restart" @click="open = false">Restart</x-ui.menu.item>
                <x-ui.menu.item icon="stop-circle" danger @click="open = false">Stop</x-ui.menu.item>
            </x-split-action>
        </div>
    </x-ui.section>

    {{-- Command --}}
    <x-ui.section title="Command palette" description="x-ui.command: the look of the global search (style only).">
        <x-ui.command placeholder="Search resources, paths, everything…">
            <x-slot:scope>
                <button type="button" class="command-palette-scope-option" aria-pressed="true">Global</button>
                <button type="button" class="command-palette-scope-option" aria-pressed="false">This page</button>
            </x-slot:scope>
            <x-ui.command.group label="Existing resources">
                <x-ui.command.item icon="cloud" badge="Application" meta="production / main">api</x-ui.command.item>
                <x-ui.command.item icon="code" badge="Database" meta="production / main">postgres</x-ui.command.item>
            </x-ui.command.group>
            <x-ui.command.group label="Create">
                <x-ui.command.item create hint="new app" meta="Deploy any public Git repository">Public repository</x-ui.command.item>
            </x-ui.command.group>
        </x-ui.command>
    </x-ui.section>

    {{-- Tabs --}}
    <x-ui.section title="Tabs" description="x-ui.tabs: link tabs (nav, aria-current) and in-page tabs (tablist, ← → Home End); fill and underline; counts, dots, disabled; a scrolling strip.">
        <div class="flex flex-col gap-5">
            <x-ui.tabs label="Link tabs" value="general" bordered :items="[
                ['value' => 'general', 'label' => 'General', 'href' => '#ui-overlays'],
                ['value' => 'executions', 'label' => 'Executions', 'href' => '#ui-overlays', 'count' => 12],
                ['value' => 'danger', 'label' => 'Danger Zone', 'href' => '#ui-overlays'],
                ['value' => 'soon', 'label' => 'Disabled', 'href' => '#ui-overlays', 'disabled' => true],
            ]" />
            <x-ui.tabs label="Underline tabs" variant="underline" value="logs" :items="[
                ['value' => 'overview', 'label' => 'Overview', 'href' => '#ui-overlays'],
                ['value' => 'logs', 'label' => 'Logs', 'href' => '#ui-overlays', 'dot' => true, 'dotLabel' => 'Errors'],
                ['value' => 'metrics', 'label' => 'Metrics', 'href' => '#ui-overlays'],
            ]" />
            <div x-data="{ tab: 'one' }" class="flex flex-col gap-3">
                <x-ui.tabs label="In-page tabs" model="tab" :items="[
                    ['value' => 'one', 'label' => 'First'],
                    ['value' => 'two', 'label' => 'Second', 'count' => 3],
                    ['value' => 'three', 'label' => 'Third'],
                ]" />
                <x-ui.tabs.panel model="tab" value="one" class="text-[13px]">First panel.</x-ui.tabs.panel>
                <x-ui.tabs.panel model="tab" value="two" class="text-[13px]">Second panel.</x-ui.tabs.panel>
                <x-ui.tabs.panel model="tab" value="three" class="text-[13px]">Third panel.</x-ui.tabs.panel>
            </div>
            <div class="max-w-sm">
                <x-ui.tabs label="Scrolling tabs" scroll value="t6" :items="collect(range(1, 12))->map(fn ($i) => ['value' => 't'.$i, 'label' => 'Section '.$i, 'href' => '#ui-overlays'])->all()" />
            </div>
        </div>
    </x-ui.section>

    {{-- Disclosure --}}
    <x-ui.section title="Disclosure" description="x-ui.disclosure: inline toggle and card look; aria-expanded, folds open.">
        <div class="flex flex-col gap-4">
            <x-ui.disclosure title="Advanced settings" :count="3">
                <p class="text-[13px]">Hidden until opened.</p>
            </x-ui.disclosure>
            <x-ui.disclosure title="Open at start" open>
                <p class="text-[13px]">Open on load.</p>
            </x-ui.disclosure>
            <x-ui.disclosure look="card" title="API" description="Health checks of the API service" :count="2">
                <x-slot:actions><x-ui.button>Run</x-ui.button></x-slot:actions>
                <p class="text-[13px]">Card body.</p>
            </x-ui.disclosure>
        </div>
    </x-ui.section>

    {{-- Pager --}}
    <x-ui.section title="Pager" description="x-ui.pager with x-ui.pager.size: summary, page size menu (and custom), previous and next." flush>
        <div x-data="{ page: 1, perPage: 10, total: 42, get totalPages() { return Math.max(1, Math.ceil(this.total / this.perPage)) } }">
            <div class="px-4 py-3 text-[13px]" x-text="`Rows ${(page - 1) * perPage + 1}–${Math.min(page * perPage, total)}`"></div>
            <x-ui.pager summary="`${(page - 1) * perPage + 1}–${Math.min(page * perPage, total)} of ${total}`" total="total" page-size-model="perPage" />
        </div>
    </x-ui.section>

    {{-- Section: top-level islands; a section in a section is flat --}}
    <x-ui.section title="Section" description="x-ui.section: title, description, badges, actions; a plain body, no inner box.">
        <x-slot:badges><span class="text-[11px] text-success">Running</span></x-slot:badges>
        <x-slot:actions><x-ui.button>Save</x-ui.button></x-slot:actions>
        <div class="flex flex-col gap-3">
            <p class="text-[13px]">Body content sits on the island.</p>
            <x-ui.section title="Nested section" description="In a section or a dialog a section is flat: a small title row, no second box.">
                <p class="text-[13px]">Nested body.</p>
            </x-ui.section>
            <x-ui.empty size="sm" title="No items" description="An empty state in a section: one faint frame." />
        </div>
    </x-ui.section>
    <x-ui.section title="Flush body" description="flush: a table or list runs to the island's sides and bottom." flush>
        <x-ui.rows variant="list" padded>
            <x-ui.rows.row title="api" description="Running" />
            <x-ui.rows.row title="worker" description="Exited" />
        </x-ui.rows>
    </x-ui.section>
    <x-ui.section title="Collapsible" description="Closed at start." collapsible id="catalog-collapsible-section">
        <p class="text-[13px]">Folded body.</p>
    </x-ui.section>
    <x-ui.section title="Header only" description="A section without a body." />
    <section class="section-island">
        <x-ui.section.heading title="Section heading" subtitle="x-ui.section.heading in a .section-island." href="#ui-overlays" icon="arrow-right">
            <x-slot:actions><x-ui.button>Add</x-ui.button></x-slot:actions>
        </x-ui.section.heading>
        <p class="text-[13px]">Island content.</p>
    </section>

    {{-- Card --}}
    <x-ui.section title="Card" description="x-ui.card: the collection tile; link, description, meta, actions on hover, pinned, value, compact, dim.">
        <div class="grid grid-cols-[repeat(auto-fill,minmax(15.5rem,1fr))] gap-2">
            <x-ui.card name="Production" href="#ui-overlays" description="Main stack with the API, the worker and the database." meta="3 resources" icon="cloud">
                <x-slot:actions><button type="button" class="icon-button" aria-label="Settings"><x-reicon name="code" class="size-4" /></button></x-slot:actions>
                <x-slot:pinned><x-reicon name="fire" class="size-4 text-warning" /></x-slot:pinned>
            </x-ui.card>
            <x-ui.card name="Shared variables" href="#ui-overlays" description="Variables on 4 owners." icon="link" value="12" />
            <x-ui.card name="Staging server" description="Offline since yesterday." meta="10.0.0.3" dim />
            <x-ui.card name="Compact card" href="#ui-overlays" description="The description is the tooltip." meta="2 envs" compact />
        </div>
    </x-ui.section>

    {{-- Rows --}}
    <x-ui.section title="Rows" description="x-ui.rows: key/value rows and list rows (link rows, actions).">
        <div class="grid gap-6 lg:grid-cols-2">
            <x-ui.rows>
                <x-ui.rows.row label="Name">localhost</x-ui.rows.row>
                <x-ui.rows.row label="IP address" mono>10.0.0.2</x-ui.rows.row>
                <x-ui.rows.row label="Docker">27.3.1
                    <x-slot:actions><button type="button" class="icon-button" aria-label="Copy"><x-reicon name="link" class="size-4" /></button></x-slot:actions>
                </x-ui.rows.row>
            </x-ui.rows>
            <x-ui.rows variant="list">
                <x-ui.rows.row title="api" description="Running for 3 days" href="#ui-overlays" />
                <x-ui.rows.row title="worker" description="Exited (1)">
                    <x-slot:actions><x-ui.button>Restart</x-ui.button></x-slot:actions>
                </x-ui.rows.row>
            </x-ui.rows>
        </div>
    </x-ui.section>
</section>
