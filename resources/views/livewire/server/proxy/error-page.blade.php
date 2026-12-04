{{-- "Error page" of Proxy › Config Files, for Caddy (Livewire\Server\Proxy\ErrorPage): its pages in the file browser, each
     one editable; the floating bar saves them. The section is the root, so the divider between sections finds it. --}}
<x-ui.section id="server-proxy-error-page-section" title="Error page" data-proxy-error-page
    info="The pages that visitors get. 503.html: no route, or the resource is stopped, deploying or unhealthy. maintenance.html: a resource in maintenance mode that has no page of its own. Each is one self-contained HTML file (at most {{ \App\Models\Server::PROXY_ERROR_PAGE_MAX_BYTES / 1024 }} KB) with inline CSS and images.">
    @if ($swarm)
        <x-ui.empty size="sm" icon="alert-circle" title="Swarm servers do not use these pages" description="Coolify does not run the error pages on a Swarm server." data-proxy-error-page-unused />
    @elseif (! $canUpdate)
        <x-ui.empty size="sm" icon="file" title="Only people who can change this server see these pages" description="The pages can hold private content." />
    @else
        @php
            $fileActions = collect($custom)->mapWithKeys(fn ($file) => [$file => [['key' => 'use-coolify', 'label' => 'Use the page of Coolify', 'icon' => 'refresh']]])->all();
        @endphp
        <div class="grid min-w-0 gap-4">
            @unless ($errorPageUsed)
                <x-ui.notice variant="row" tone="warning" icon="alert-circle" title="Visitors do not get the error page now"
                    detail="Proxy › Routing sends requests without a route somewhere else." data-proxy-error-page-unused>
                    <x-slot:action>
                        <x-ui.button size="sm" :href="route('server.proxy.routing', ['server_uuid' => $server->uuid])" navigate>Open Routing <x-reicon name="arrow-right" variant="duotone" class="size-3.5" /></x-ui.button>
                    </x-slot:action>
                </x-ui.notice>
            @endunless
            <form wire:submit="save" data-proxy-error-page-editor wire:key="proxy-error-page-editor"
                x-on:ui-files-action.window="if ($event.detail.action === 'use-coolify') { $wire.resetFile = $event.detail.path; $dispatch('open-dialog', { id: 'proxy-error-page-reset' }) }">
                <x-unsaved-bar action="save" :targets="implode(',', $models)" />
                <x-ui.files :files="$files" :root="$root" open="503.html" :file-actions="$fileActions" editable :models="$models" />
            </form>
            <x-ui.confirm id="proxy-error-page-reset" title="Use the page of Coolify?" confirm-label="Use the page of Coolify" action="useCoolifyPage"
                description="Your page is deleted, and visitors get the page of Coolify." />
        </div>
    @endif
</x-ui.section>
