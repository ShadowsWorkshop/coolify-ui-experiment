{{-- The rows of form.rows: name, value, remove, and Add header. Security headers and the page dialog use them. --}}
@foreach ($form['rows'] ?? [] as $headerIndex => $header)
    <div class="grid grid-cols-[minmax(0,1fr)_minmax(0,1.4fr)_auto] items-start gap-2" wire:key="traefik-header-{{ $headerIndex }}">
        <x-forms.input id="form.rows.{{ $headerIndex }}.name" placeholder="X-Frame-Options" aria-label="Header" autocomplete="off" />
        <x-forms.input id="form.rows.{{ $headerIndex }}.value" placeholder="Empty: remove it" aria-label="Value" autocomplete="off" />
        <x-ui.button variant="ghost" square danger label="Remove this header" tooltip="Remove" wire:click="removeHeader({{ $headerIndex }})"><x-reicon name="trash" class="size-3.5" /></x-ui.button>
    </div>
@endforeach
<div><x-ui.button size="sm" wire:click="addHeader"><x-reicon name="plus" class="size-3.5" /> Add header</x-ui.button></div>
