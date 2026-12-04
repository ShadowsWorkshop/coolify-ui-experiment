{{-- Features of the Configuration page, as the Traefik features of the proxy page: a card for each feature that is on, by
     category, with its settings; "Add features" opens every feature. A feature that is off keeps the default. --}}
@php
    $features = $this->features();
    $featureSections = collect(\App\Livewire\Project\Application\General::FEATURE_GROUPS)
        ->map(fn ($group, $key) => ['title' => $group[0], 'items' => collect($features)->filter(fn ($feature) => $feature['on'] && $feature['group'] === $key)->all()])
        ->filter(fn ($section) => $section['items'] !== [])
        ->all();
    $canUpdateFeatures = auth()->user()?->can('update', $application) ?? false;
@endphp
<x-application.settings-section id="features-section" title="Features"
    info="What this application does on top of the basics. A card with Default is what Coolify sets by default; Remove turns a feature off. Add features shows all of them.">
    @if ($canUpdateFeatures)
        <x-slot:actions>
            <x-ui.button size="sm" wire:click="$set('featureCatalog', true)" data-app-add-features><x-reicon name="plus" class="size-3.5" />Add features</x-ui.button>
        </x-slot:actions>
    @endif
    @if ($featureSections === [])
        <x-ui.empty size="sm" minimal title="No features yet." />
    @endif
    <div class="tff transition-opacity" wire:loading.class="opacity-50 pointer-events-none" wire:target="openFeature,removeFeature,saveFeature">
        @foreach ($featureSections as $group => $section)
            <div class="tff-group" wire:key="app-feature-section-{{ $group }}" data-app-feature-section="{{ $group }}">
                <p class="tff-title">{{ $section['title'] }}<x-ui.badge variant="tag">{{ count($section['items']) }}</x-ui.badge></p>
                <div class="tff-grid">
                    @foreach ($section['items'] as $key => $item)
                        <div class="tff-card" wire:key="app-feature-{{ $key }}" data-app-feature="{{ $key }}">
                            <span class="cxm tff-icon" aria-hidden="true">@include('livewire.server.proxy.traefik-feature-icon', ['icon' => $item['icon'], 'logo' => null])</span>
                            <div class="tff-text">
                                <div class="tff-name">{{ $item['name'] }}@if ($item['default'])<x-ui.badge variant="tag" title="Coolify sets this by default.">Default</x-ui.badge>@endif</div>
                                <p title="{{ $item['value'] }}">{{ $item['value'] }}</p>
                            </div>
                            @if ($canUpdateFeatures)
                                <x-ui.button variant="ghost" square size="sm" class="tff-settings" :label="'Settings of '.$item['name']" tooltip="Settings"
                                    :wire:click="$item['owner'] === 'advanced' ? null : 'openFeature(\''.$key.'\')'" :x-on:click="$item['owner'] === 'advanced' ? '$wire.dispatch(\'open-advanced-feature\', { key: \''.$key.'\' })' : null" data-app-feature-settings="{{ $key }}">@include('livewire.server.proxy.traefik.icon-settings')</x-ui.button>
                            @endif
                        </div>
                    @endforeach
                </div>
            </div>
        @endforeach
    </div>
</x-application.settings-section>
