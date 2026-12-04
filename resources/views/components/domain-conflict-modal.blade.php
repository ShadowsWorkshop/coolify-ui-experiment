{{-- Warns that a domain is already in use. Renders <x-ui.dialog.panel> (docs/ui/overlays.md). --}}
@props([
    'conflicts' => [],
    'showModal' => false,
    'confirmAction' => 'confirmDomainUsage',
])

@if ($showModal && count($conflicts) > 0)
    <div x-data="{ modalOpen: true }" x-init="$nextTick(() => { modalOpen = true })"
        :class="{ 'z-40': modalOpen }" class="relative w-auto h-auto">
        <x-ui.dialog.panel show="modalOpen" close="modalOpen = false; $wire.set('showDomainConflictModal', false)"
            title="Domain already in use" size="auto" panel-class="lg:min-w-[36rem] lg:max-w-2xl">
            <x-slot:media>
                <span class="ui-dialog-media" data-tone="danger"><x-reicon name="alert-triangle" class="size-4" /></span>
            </x-slot:media>
            <x-ui.notice tone="error" title="Domain conflict detected" class="mb-4">
                The following domain(s) are already in use by other resources. Using the same domain for
                multiple resources can cause routing conflicts and unpredictable behavior.
            </x-ui.notice>

            <ul class="ui-confirm-list">
                @foreach ($conflicts as $conflict)
                    <li>
                        <div>
                            <strong>{{ $conflict['domain'] }}</strong> is used by
                            @if ($conflict['resource_type'] === 'instance' || blank($conflict['resource_link'] ?? null))
                                <strong>{{ $conflict['resource_name'] }}</strong>
                            @else
                                <a href="{{ $conflict['resource_link'] }}" target="_blank"
                                    class="underline hover:text-red-400">
                                    {{ $conflict['resource_name'] }}
                                </a>
                            @endif
                            ({{ $conflict['resource_type'] }}@if (filled($conflict['service_name'] ?? null)): {{ $conflict['service_name'] }}@endif)
                        </div>
                    </li>
                @endforeach
            </ul>

            <x-ui.notice tone="warning" title="What will happen if you continue?" class="mb-4">
                @if (isset($consequences))
                    {{ $consequences }}
                @else
                    <ul class="mt-2 ml-4 list-disc">
                        <li>Only one resource will be accessible at this domain</li>
                        <li>The routing behavior will be unpredictable</li>
                        <li>You may experience service disruptions</li>
                        <li>SSL certificates might not work correctly</li>
                    </ul>
                @endif
            </x-ui.notice>

            <div class="ui-dialog-actions">
                <x-forms.button @click="modalOpen = false; $wire.set('showDomainConflictModal', false)">
                    Cancel
                </x-forms.button>
                <x-forms.button wire:click="{{ $confirmAction }}" @click="modalOpen = false" isError>
                    Proceed anyway
                </x-forms.button>
            </div>
        </x-ui.dialog.panel>
    </div>
@endif
