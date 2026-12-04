{{-- b. What is on or added, one block for each kind. "Add features" opens the dialog with every feature. --}}
<x-ui.section id="server-proxy-traefik-features-section" title="Traefik features"
    info="What Traefik does on this server on top of the configuration, by category: certificates, what stands in front, ports, security, performance, monitoring, plugins and advanced options. Add features opens everything that Traefik can do. A change saves at once; the proxy uses it after a restart.">
    @unless ($locked)
        <x-slot:actions>
            <x-ui.button size="sm" wire:click="$set('catalog', true)" data-traefik-add-features><x-reicon name="plus" class="size-3.5" />Add features</x-ui.button>
        </x-slot:actions>
    @endunless
    @if ($sections === [])
        <x-ui.empty size="sm" minimal title="No custom pages yet." />
    @endif
    <div class="tff transition-opacity" wire:loading.class="opacity-50 pointer-events-none" wire:target="add,remove,saveForm">
        @foreach ($sections as $group => $section)
            <div class="tff-group" wire:key="traefik-section-{{ $group }}" data-traefik-section="{{ $group }}">
                <p class="tff-title">{{ $section['title'] }}<x-ui.badge variant="tag">{{ count($section['items']) }}</x-ui.badge></p>
                <div class="tff-grid">
                    @foreach ($section['items'] as $item)
                        @php
                            $itemIndex = Js::from($item['index']);
                            $settingsCall = $item['edit'] ? "open('".$item['feature']."', ".$itemIndex.')' : "show('".$item['id']."')";
                        @endphp
                        <div class="tff-card" wire:key="traefik-feature-{{ $item['id'] }}" data-traefik-box="{{ $item['id'] }}">
                            <span class="cxm tff-icon" aria-hidden="true">@include('livewire.server.proxy.traefik-feature-icon', ['icon' => $item['icon'], 'logo' => $item['logo']])</span>
                            <div class="tff-text">
                                <div class="tff-name">{{ $item['name'] }}@if ($item['warn'])<x-ui.badge variant="tag" dot tone="warning">{{ $item['warn'] }}</x-ui.badge>@endif</div>
                                <p title="{{ $item['value'] }}">{{ $item['value'] }}</p>
                            </div>
                            @unless ($locked)
                                {{-- One settings button: the form of the feature; for a feature without a form, a dialog with what it
                                     does (an added port: its container labels). Turn off or Remove are in that dialog. --}}
                                <x-ui.button variant="ghost" square size="sm" class="tff-settings" :label="'Settings of '.$item['name']" tooltip="Settings"
                                    :wire:click="$settingsCall" data-traefik-settings="{{ $item['id'] }}">@include('livewire.server.proxy.traefik.icon-settings')</x-ui.button>
                            @endunless
                        </div>
                    @endforeach
                </div>
            </div>
        @endforeach
    </div>
</x-ui.section>
