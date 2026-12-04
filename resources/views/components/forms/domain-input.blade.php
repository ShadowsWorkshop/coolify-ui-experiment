@props([
    'id',
    'errorId' => null,
    'hostLabel' => 'Domain',
    'hostPlaceholder' => 'app.example.com',
    'inheritedPortExpression' => null,
    'portPlaceholder' => '3000',
    'pathPlaceholder' => '/api/v3',
    'pathHelper' => 'Optional path, query, or fragment appended after the domain and port.',
])

{{-- Protocol, host, port and path of one domain, on <x-ui.field> + <x-ui.input>. docs/ui/forms.md#adopted-components --}}
<div class="grid gap-4 sm:grid-cols-[8rem_minmax(0,1fr)_8rem]">
    <div class="min-w-0">
        <x-forms.listbox id="{{ $id }}.scheme" htmlId="{{ $id }}-protocol" label="Protocol" portal :options="[
            ['value' => 'https', 'label' => 'https'],
            ['value' => 'http', 'label' => 'http'],
        ]" />
    </div>

    <x-ui.field class="min-w-0" :label="$hostLabel" for="{{ $id }}-host" required :error-key="$errorId ?? $id.'.host'">
        <x-ui.input id="{{ $id }}-host" wire:model="{{ $id }}.host" placeholder="{{ $hostPlaceholder }}"
            autocomplete="off" required />
    </x-ui.field>

    <x-ui.field class="min-w-0" label="Port" for="{{ $id }}-port">
        @if ($inheritedPortExpression)
            <x-ui.input id="{{ $id }}-port" type="number" :stepper="false" wire:model="{{ $id }}.port"
                placeholder="{{ $portPlaceholder }}" min="1" max="65535" inputmode="numeric"
                x-bind:placeholder="({{ $inheritedPortExpression }}) ?? ''" />
        @else
            <x-ui.input id="{{ $id }}-port" type="number" :stepper="false" wire:model="{{ $id }}.port"
                placeholder="{{ $portPlaceholder }}" min="1" max="65535" inputmode="numeric" />
        @endif
    </x-ui.field>

    @if ($inheritedPortExpression)
        <div class="min-w-0 sm:col-span-3"
            x-show="!({{ $inheritedPortExpression }}) && !$wire.{{ $id }}?.port" x-cloak>
            <x-ui.notice tone="error" title="Port is required">
                The proxy cannot route this domain. Enter the port your container listens on in the Port field.
            </x-ui.notice>
        </div>
    @endif

    <x-ui.field class="min-w-0 sm:col-span-3" label="Path" for="{{ $id }}-path" :description="$pathHelper">
        <x-ui.input id="{{ $id }}-path" wire:model="{{ $id }}.path" placeholder="{{ $pathPlaceholder }}"
            autocomplete="off" />
    </x-ui.field>
</div>
