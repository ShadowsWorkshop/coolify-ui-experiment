{{-- One setting as a field of the draft, saved with the floating bar. $name: a key of TraefikFeatures::fields(). --}}
@use('App\Support\TraefikFeatures')
@php
    $f = $fields[$name];
    $id = 'settings.'.$name;
    $hidden = $f['when'] && ($settings[$f['when'][0]] ?? null) !== $f['when'][1];
@endphp
<div data-traefik-field="{{ $name }}" @if ($f['when']) x-show="$wire.settings.{{ $f['when'][0] }} === @js($f['when'][1])" @if ($hidden) x-cloak @endif @endif>
    @switch($f['kind'])
        @case('version')
            <x-ui.select :id="$id" :label="$f['label']" :helper="$f['help']" searchable allow-custom search-placeholder="Search, or type a version…" :options="$versions" :disabled="$locked" />
            @break

        @case('select')
            <x-forms.listbox :id="$id" :label="$f['label']" :helper="$f['help']" :options="$f['options']" :disabled="$locked" />
            @break

        @case('number')
            <x-forms.input type="number" :id="$id" :label="$f['label']" :helper="$f['help']" :placeholder="$f['placeholder']" min="1" :disabled="$locked" />
            @break

        @case('text')
            <x-forms.input :id="$id" :label="$f['label']" :helper="$f['help']" :placeholder="$f['placeholder']" :disabled="$locked" />
            @break

        @case('tags')
            <x-ui.field :label="$f['label']" :helper="$f['help']" x-on:keydown.enter.stop>
                <x-ui.tag-input id="traefik-{{ $name }}" wire:model="settings.{{ $name }}" :value="$settings[$name] ?? []" :aria-label="$f['label']" :placeholder="$f['placeholder']" :disabled="$locked" />
            </x-ui.field>
            @break
    @endswitch
</div>
