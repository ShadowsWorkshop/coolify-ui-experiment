{{-- Foundations: shared --ui-* tokens, button, icon, badge, avatar, kbd, tooltip, skeleton, progress, empty, notice, toast, clipboard, time. Owned by the foundations group. Docs: docs/ui/foundations.md --}}
<section id="ui-foundations" class="flex flex-col gap-2">
    <x-ui.section title="Foundations" description="Tokens, button, icon, badge, avatar, kbd, tooltip, skeleton, progress, empty, notice, toast, clipboard, time." />

    {{-- Tokens --}}
    <x-ui.section id="ui-tokens" title="Tokens">
        <div class="flex flex-col gap-3">
        <div class="flex flex-wrap items-end gap-3 text-xs">
            @foreach (['xs', 'item', 'control', 'card', 'island'] as $radius)
                <div class="flex flex-col items-center gap-1">
                    <div class="size-12 border border-(--ui-line-strong) bg-(--ui-fill)" style="border-radius: var(--ui-radius-{{ $radius }})"></div>
                    <span class="text-(--ui-fg-3)">radius-{{ $radius }}</span>
                </div>
            @endforeach
            @foreach (['sm', 'md', 'lg'] as $h)
                <div class="flex flex-col items-center gap-1">
                    <div class="w-12 rounded-(--ui-radius-control) bg-(--ui-fill)" style="height: var(--ui-h-{{ $h }})"></div>
                    <span class="text-(--ui-fg-3)">h-{{ $h }}</span>
                </div>
            @endforeach
            <div class="flex flex-col items-center gap-1">
                <div class="size-12 rounded-(--ui-radius-control) bg-(--ui-fill)" style="box-shadow: var(--ui-focus-ring)"></div>
                <span class="text-(--ui-fg-3)">focus-ring</span>
            </div>
        </div>
        <div class="flex flex-wrap gap-2">
            @foreach (['neutral', 'accent', 'success', 'warning', 'error', 'info'] as $tone)
                <span data-tone="{{ $tone }}" class="inline-flex items-center gap-2 rounded-md border border-(--ui-line) px-2 py-1 text-xs text-(--ui-tone-text)">
                    <span class="size-3 rounded-full bg-(--ui-tone)"></span>{{ $tone }}
                </span>
            @endforeach
        </div>
        </div>
    </x-ui.section>

    {{-- Button --}}
    <x-ui.section id="ui-button" title="Button">
        <div class="flex flex-col gap-3">
        <div class="flex flex-wrap items-center gap-2">
            <x-ui.button>Default</x-ui.button>
            <x-ui.button variant="secondary">Secondary</x-ui.button>
            <x-ui.button variant="primary">Primary</x-ui.button>
            <x-ui.button variant="danger">Delete</x-ui.button>
            <x-ui.button variant="ghost">Ghost</x-ui.button>
            <x-ui.button><x-ui.icon name="plus" :size="14" />With icon</x-ui.button>
            <x-ui.button variant="primary"><x-ui.icon name="deploy-canvas" :size="14" />Deploy</x-ui.button>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <x-ui.button size="sm">Small</x-ui.button>
            <x-ui.button>Medium</x-ui.button>
            <x-ui.button size="lg">Large</x-ui.button>
            <x-ui.button size="sm" variant="primary">Small primary</x-ui.button>
            <x-ui.button size="lg" variant="primary">Large primary</x-ui.button>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <x-ui.button square label="Restart"><x-ui.icon name="restart" :size="14" /></x-ui.button>
            <x-ui.button square variant="primary" label="Add"><x-ui.icon name="plus" :size="14" /></x-ui.button>
            <x-ui.button square variant="danger" label="Delete"><x-ui.icon name="trash" :size="14" /></x-ui.button>
            <x-ui.button square variant="ghost" size="sm" label="Settings"><x-ui.icon name="settings" :size="15" /></x-ui.button>
            <x-ui.button square variant="ghost" size="sm" danger label="Remove"><x-ui.icon name="trash" :size="15" /></x-ui.button>
            <span x-data="{ on: false }">
                <x-ui.button square variant="ghost" size="sm" label="Favorite" x-on:click="on = !on"
                    x-bind:aria-pressed="on ? 'true' : 'false'" x-bind:data-pressed="on ? 'true' : 'false'" :pressed="false">
                    <x-ui.icon name="star" :size="15" x-show="!on" />
                    <x-ui.icon name="star-filled" :size="15" x-show="on" x-cloak />
                </x-ui.button>
            </span>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <x-ui.button loading>Saving</x-ui.button>
            <x-ui.button variant="primary" loading>Saving</x-ui.button>
            <x-ui.button variant="danger" loading>Deleting</x-ui.button>
            <x-ui.button disabled>Disabled</x-ui.button>
            <x-ui.button variant="primary" disabled>Disabled</x-ui.button>
            <x-ui.button disabled tooltip="You do not have permission to perform this action.">Disabled with tooltip</x-ui.button>
            <x-ui.button tooltip="Runs the health check now">With tooltip</x-ui.button>
            <span x-data="{ busy: false }">
                <x-ui.button variant="primary" x-on:click="busy = true; setTimeout(() => busy = false, 1500)"
                    x-bind:class="busy && 'is-loading'" x-bind:disabled="busy">Click: busy 1.5s</x-ui.button>
            </span>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <x-ui.button href="#ui-button">Link</x-ui.button>
            <x-ui.button href="#ui-button" variant="primary">Primary link</x-ui.button>
            <x-ui.button href="https://coolify.io/docs" target="_blank">External link<x-ui.icon name="external-link" :size="14" /></x-ui.button>
            <x-ui.button href="#ui-button" disabled>Disabled link</x-ui.button>
            <x-ui.button href="#ui-button" loading>Loading link</x-ui.button>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <span class="text-xs text-(--ui-fg-3)">Old x-forms.button:</span>
            <x-forms.button>Default</x-forms.button>
            <x-forms.button isHighlighted>Highlighted</x-forms.button>
            <x-forms.button isError>Error</x-forms.button>
            <x-forms.button disabled authDisabled>Auth disabled</x-forms.button>
        </div>
        </div>
    </x-ui.section>

    {{-- Icon --}}
    <x-ui.section id="ui-icon" title="Icon">
        <div class="flex flex-col gap-3">
        <div class="flex flex-wrap items-center gap-3 text-(--ui-fg-3)">
            @foreach ([12, 14, 16, 18, 20, 24] as $size)
                <x-ui.icon name="servers" :size="$size" />
            @endforeach
            <x-ui.icon name="alert-triangle" class="text-warning" label="Warning" />
            <x-ui.icon name="check-circle" class="text-success" label="Healthy" />
            <x-ui.icon name="alert-circle" class="text-error" label="Failed" />
        </div>
        {{-- Icon style: every x-reicon name, outline | duotone (Appearance > Icons). No duotone glyph: outline twice. --}}
        @php
            preg_match_all("/^\s*'([a-z0-9-]+)' =>/m", file_get_contents(resource_path('views/components/reicon.blade.php')), $reiconNames);
            $duotoneNames = array_keys(require resource_path('icons/duotone.php'));
        @endphp
        <div class="grid grid-cols-[repeat(auto-fill,minmax(9.5rem,1fr))] gap-x-4 gap-y-2 text-(--ui-fg-3)">
            @foreach ($reiconNames[1] as $iconName)
                <div class="flex items-center gap-2" title="{{ in_array($iconName, $duotoneNames) ? $iconName : $iconName.' (outline only)' }}">
                    <x-reicon :name="$iconName" variant="outline" class="size-5" />
                    <x-reicon :name="$iconName" variant="duotone" class="size-5" />
                    <span @class(['truncate font-mono text-xs', 'opacity-50' => ! in_array($iconName, $duotoneNames)])>{{ $iconName }}</span>
                </div>
            @endforeach
        </div>
        </div>
    </x-ui.section>

    {{-- Badge --}}
    <x-ui.section id="ui-badge" title="Badge">
        <div class="flex flex-col gap-3">
        @foreach (['status', 'tag', 'outline'] as $variant)
            <div class="flex flex-wrap items-center gap-2">
                @foreach (['neutral', 'accent', 'success', 'warning', 'error', 'info'] as $tone)
                    <x-ui.badge :variant="$variant" :tone="$tone">{{ ucfirst($tone) }}</x-ui.badge>
                @endforeach
            </div>
        @endforeach
        <div class="flex flex-wrap items-center gap-4">
            <x-ui.badge variant="text" tone="success" live>Running</x-ui.badge>
            <x-ui.badge variant="text" tone="warning" spinning>Deploying</x-ui.badge>
            <x-ui.badge variant="text" tone="neutral" hollow>Not checked</x-ui.badge>
            <x-ui.badge variant="text" tone="error">Exited</x-ui.badge>
            <x-ui.badge variant="code">--privileged</x-ui.badge>
            <x-ui.badge variant="code" tone="warning">--cap-add=ALL</x-ui.badge>
            <x-ui.badge variant="tag" tone="success" dot>With dot</x-ui.badge>
            <x-ui.badge tone="info" icon="globe">With icon</x-ui.badge>
        </div>
        <div class="flex flex-wrap items-center gap-4">
            <x-ui.badge.dot tone="success" label="Online" />
            <x-ui.badge.dot tone="warning" halo />
            <x-ui.badge.dot tone="error" live />
            <x-ui.badge.dot tone="accent" spinning />
            <x-ui.badge.dot tone="neutral" hollow />
            <span class="text-xs text-(--ui-fg-3)">Old:</span>
            <span class="inline-flex items-center">Feature<x-beta-badge /></span>
            <span class="inline-flex items-center">Option<x-deprecated-badge /></span>
        </div>
        </div>
    </x-ui.section>

    {{-- Avatar --}}
    <x-ui.section id="ui-avatar" title="Avatar">
        <div class="flex flex-col gap-3">
        <div class="flex flex-wrap items-center gap-3">
            @foreach ([16, 20, 24, 28, 32, 36, 40, 48, 64] as $size)
                <x-ui.avatar name="Ada Lovelace" :size="$size" />
            @endforeach
        </div>
        <div class="flex flex-wrap items-center gap-3">
            <x-ui.avatar name="Coolify" src="{{ asset('coolify-logo.svg') }}" :size="40" />
            <x-ui.avatar name="Broken Picture" src="/does-not-exist.png" :size="40" />
            <x-ui.avatar name="My Project" shape="square" :size="40" />
            <x-ui.avatar name="Production Server" shape="square" :size="32" status="success" />
            <x-ui.avatar name="Grace Hopper" status="warning" />
            <x-ui.avatar name="System" icon="settings" :size="32" />
            <x-ui.avatar name="Deploy Bot" icon="deploy-canvas" shape="square" :size="32" />
        </div>
        </div>
    </x-ui.section>

    {{-- Kbd --}}
    <x-ui.section id="ui-kbd" title="Kbd">
        <div class="flex flex-col gap-3">
        <div class="flex flex-wrap items-center gap-3 text-sm text-(--ui-fg-2)">
            <span>Search <x-ui.kbd :keys="['⌘', 'K']" /></span>
            <span>Close <x-ui.kbd>Esc</x-ui.kbd></span>
            <span>Move <x-ui.kbd>↑</x-ui.kbd> <x-ui.kbd>↓</x-ui.kbd></span>
            <span>Open <x-ui.kbd>Enter</x-ui.kbd></span>
        </div>
        </div>
    </x-ui.section>

    {{-- Tooltip --}}
    <x-ui.section id="ui-tooltip" title="Tooltip">
        <div class="flex flex-col gap-3">
        <div class="flex flex-wrap items-center gap-3 text-sm">
            <x-ui.tooltip text="Shows after 500ms on hover, at once on keyboard focus">
                <x-ui.button>Hover or focus me</x-ui.button>
            </x-ui.tooltip>
            <x-ui.button square variant="ghost" label="Icon buttons show their label"><x-ui.icon name="sliders" :size="15" /></x-ui.button>
            <x-ui.button square variant="ghost" label="Moving along a row shows at once"><x-ui.icon name="filter" :size="15" /></x-ui.button>
            <x-ui.tooltip text="A long sentence can wrap over more lines when it opts in with the wrap prop." wrap>
                <span class="underline decoration-dotted">Wrapping tooltip</span>
            </x-ui.tooltip>
            <span class="inline-flex items-center gap-1">Rich tooltip
                <x-ui.tooltip>
                    <x-slot:content>Content with a <a class="underline" href="https://coolify.io/docs" target="_blank">link</a>. Move the pointer into it; Esc closes it.</x-slot:content>
                </x-ui.tooltip>
            </span>
            <span class="inline-flex items-center gap-1">Old x-helper
                <x-helper helper="Helper text with <span class='text-helper'>markup</span>." />
            </span>
        </div>
        </div>
    </x-ui.section>

    {{-- Skeleton --}}
    <x-ui.section id="ui-skeleton" title="Skeleton">
        <div class="flex flex-col gap-3">
        <div class="flex items-center gap-3">
            <x-ui.skeleton circle class="size-8" />
            <div class="flex flex-1 flex-col gap-2">
                <x-ui.skeleton class="h-4 w-40" />
                <x-ui.skeleton class="h-3 w-64" />
            </div>
            <x-skeleton class="h-6 w-24 rounded-full" />
        </div>
        <x-ui.skeleton :lines="3" class="max-w-md" />
        </div>
    </x-ui.section>

    {{-- Progress --}}
    <x-ui.section id="ui-progress" title="Progress">
        <div class="flex flex-col gap-3">
        <div class="grid max-w-md gap-4">
            <x-ui.progress :value="42" label="Disk" value-text="4.2 GB of 10 GB" />
            <x-ui.progress :value="80" tone="warning" label="Memory" :value-text="true" size="lg" />
            <x-ui.progress :value="96" tone="error" size="sm" aria-label="CPU" />
            <x-ui.progress :value="100" tone="success" label="Backup" value-text="Done" />
            <x-ui.progress indeterminate label="Pulling image" />
        </div>
        <div class="flex flex-wrap items-center gap-4">
            <x-ui.progress variant="ring" :value="25" label="Backup progress" />
            <x-ui.progress variant="ring" :value="65" tone="success" label="Build" />
            <x-ui.progress variant="ring" :value="90" tone="error" :ring="56" label="Disk" />
        </div>
        <div class="flex flex-wrap items-center gap-4">
            <x-ui.progress variant="spinner" size="xs" />
            <x-ui.progress variant="spinner" size="sm" />
            <x-ui.progress variant="spinner" />
            <x-ui.progress variant="spinner" size="lg" />
            <x-ui.progress variant="spinner" text="Loading logs..." />
            <x-loading text="Old x-loading" />
            <x-loading compact text="compact" />
        </div>
        </div>
    </x-ui.section>

    {{-- Empty: standalone it is an island; in a section, one faint frame --}}
    <x-ui.empty id="ui-empty" title="No servers" description="Standalone: the empty state is the island." icon="servers">
        <x-slot:actions>
            <x-ui.button variant="primary"><x-ui.icon name="plus" :size="14" />Add server</x-ui.button>
        </x-slot:actions>
    </x-ui.empty>
    <x-ui.section title="Empty" description="x-ui.empty in a section: one faint frame, dashed for a drop target, or a minimal line.">
        <div class="flex flex-col gap-3">
            <div class="grid gap-3 md:grid-cols-2">
                <x-ui.empty size="sm" title="No backups" description="Small, with a dashed frame." icon="database" dashed />
                <x-empty title="Old x-empty" description="Renders x-ui.empty." icon-name="keys">
                    <x-slot:actions><x-ui.button>Action</x-ui.button></x-slot:actions>
                </x-empty>
            </div>
            <x-ui.empty minimal title="No data for this range." dashed />
        </div>
    </x-ui.section>

    {{-- Notice --}}
    <x-ui.section id="ui-notice" title="Notice">
        <div class="flex flex-col gap-3">
        <div class="grid gap-2 md:grid-cols-2">
            <x-ui.notice tone="info" title="Info">The proxy restarts after you save.</x-ui.notice>
            <x-ui.notice tone="success" title="Success">All checks passed.</x-ui.notice>
            <x-ui.notice tone="warning" title="Warning">This change needs a redeploy.</x-ui.notice>
            <x-ui.notice tone="error" title="Error" dismissible on-dismiss="$el.closest('.ui-notice').remove()">The server is not reachable. Dismiss me.</x-ui.notice>
            <x-callout type="danger" title="Old x-callout (danger)">Renders x-ui.notice.</x-callout>
            <x-callout type="info" title="Old x-callout (info)">Renders x-ui.notice.</x-callout>
        </div>
        <div class="grid gap-2">
            <x-ui.notice variant="row" tone="accent" title="Coolify v4.1 is available" detail="Read the release notes before you upgrade.">
                <x-slot:action><x-ui.button variant="primary" size="sm">Upgrade</x-ui.button></x-slot:action>
            </x-ui.notice>
            <x-ui.notice variant="row" tone="warning" title="Disk is 85% full" detail="Clean up old images on server-01." />
            <x-ui.notice variant="verdict" tone="success" title="Valid" detail="Expires in 62 days">
                <x-ui.badge variant="tag">TLS 1.3</x-ui.badge>
            </x-ui.notice>
            <x-ui.notice variant="verdict" tone="error" title="Expired" detail="Since 3 days" />
        </div>
        <x-ui.notice variant="bar" class="rounded-lg border">A strip at the top of the page (x-banner). <a class="underline" href="#ui-notice">Link</a></x-ui.notice>
        </div>
    </x-ui.section>

    {{-- Toast --}}
    <x-ui.section id="ui-toast" title="Toast">
        <div class="flex flex-col gap-3">
        <div class="flex flex-wrap items-center gap-2">
            <x-ui.button x-on:click="window.toast('Saved')">Default</x-ui.button>
            <x-ui.button x-on:click="window.toast('Deployment queued', { type: 'success', description: 'It starts in a moment.' })">Success</x-ui.button>
            <x-ui.button x-on:click="window.toast('New version', { type: 'info', description: 'v4.1 is available.' })">Info</x-ui.button>
            <x-ui.button x-on:click="window.toast('Disk almost full', { type: 'warning', description: 'server-01 is at 85%.' })">Warning</x-ui.button>
            <x-ui.button x-on:click="window.toast('Deployment failed', { type: 'danger', description: 'Error: exit code 1\nSee the logs.' })">Error</x-ui.button>
            <x-ui.button x-on:click="window.toast('Stays', { type: 'info', persistent: true })">Persistent</x-ui.button>
        </div>
        </div>
    </x-ui.section>

    {{-- Clipboard --}}
    <x-ui.section id="ui-clipboard" title="Clipboard">
        <div class="flex flex-col gap-3">
        <div class="flex flex-wrap items-center gap-3 text-sm">
            <span class="inline-flex items-center gap-1 font-mono">coolify <x-ui.clipboard value="coolify" /></span>
            <x-ui.clipboard value="10.0.0.4" pill label="Copy IP address" />
            <x-ui.clipboard value="ghcr.io/coollabsio/coolify:latest" pill label="Copy image" />
            <x-ui.clipboard resolve="Promise.resolve('resolved later')" label="Copy a value that loads" />
            <x-ui.clipboard label="Nothing to copy" />
            <span class="inline-flex items-center gap-1 text-xs text-(--ui-fg-3)">Old x-copy-button <x-copy-button value="old" /></span>
        </div>
        </div>
    </x-ui.section>

    {{-- Time --}}
    <x-ui.section id="ui-time" title="Time">
        <div class="flex flex-col gap-3">
        <div class="flex flex-wrap items-center gap-4 text-sm">
            <x-ui.time :datetime="now()->subSeconds(10)" />
            <x-ui.time :datetime="now()->subMinutes(3)" />
            <x-ui.time :datetime="now()->subHours(5)" format="short" />
            <x-ui.time :datetime="now()->subDays(1)" />
            <x-ui.time :datetime="now()->addHours(2)" format="narrow" />
            <x-ui.time :datetime="now()->subMonths(4)->toIso8601String()" />
            <x-ui.time datetime="not a date" />
        </div>
        </div>
    </x-ui.section>
</section>
