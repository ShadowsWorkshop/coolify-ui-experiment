{{-- The internal hostname of the running container (Access → Other containers). --}}
<div class="relative" wire:init="loadCurrentInternalHostname">
    @if ($currentInternalHostname)
        <x-ui.input readonly copy :value="$currentInternalHostname" class="font-mono text-[12.5px]!"
            aria-label="Internal hostname" title="{{ $currentInternalHostname }}" />
    @else
        <x-ui.input readonly :lock="false" aria-live="polite" aria-label="Internal hostname"
            placeholder="{{ $currentInternalHostnameLoaded ? 'Not deployed yet' : 'Loading…' }}" />
    @endif
</div>
