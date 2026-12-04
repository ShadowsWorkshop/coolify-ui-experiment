{{-- Rows of environment variables in the form of a Traefik feature ($form['rows']), with their saved values. The
     variables of a DNS provider (lego's list) have their name as the label, two in a row, the required ones first and
     marked; other rows have a name field and a value field. --}}
@php $knownRows = collect($form['rows'] ?? [])->filter(fn ($row) => $row['label'] ?? null); @endphp
@if ($knownRows->isNotEmpty())
    <div class="grid gap-x-4 gap-y-3 sm:grid-cols-2">
        @foreach ($knownRows as $rowIndex => $envRow)
            <div wire:key="traefik-env-known-{{ $envRow['key'] }}" class="min-w-0">
                <x-forms.input type="password" id="form.rows.{{ $rowIndex }}.value" :label="$envRow['label']" :helper="$envRow['help'] ?? null"
                    :required="(bool) ($envRow['required'] ?? false)" autocomplete="off" />
            </div>
        @endforeach
    </div>
@else
    @foreach ($form['rows'] ?? [] as $rowIndex => $envRow)
        <div class="grid grid-cols-[minmax(0,1fr)_minmax(0,1.4fr)_auto] items-start gap-2" wire:key="traefik-env-row-{{ $rowIndex }}">
            <x-forms.input id="form.rows.{{ $rowIndex }}.key" placeholder="VARIABLE_NAME" aria-label="Variable name" autocomplete="off" />
            <x-forms.input type="password" id="form.rows.{{ $rowIndex }}.value" placeholder="Value" aria-label="Value" autocomplete="off" />
            <x-ui.button variant="ghost" square danger label="Remove this variable" tooltip="Remove" wire:click="removeRow({{ $rowIndex }})"><x-reicon name="trash" class="size-3.5" /></x-ui.button>
        </div>
    @endforeach
    <div><x-ui.button size="sm" wire:click="addRow"><x-reicon name="plus" class="size-3.5" /> Add variable</x-ui.button></div>
@endif
