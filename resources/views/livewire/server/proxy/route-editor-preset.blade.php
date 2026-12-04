{{-- A number of the route form with common values: a segmented control, and "Custom" for any other number.
     $model (form.max_body_mb), $label, $helper, $presets [value => label], $unit, $min, $max. --}}
@php $values = array_keys($presets); @endphp
<x-ui.field :label="$label" :helper="$helper" group>
    <div class="flex flex-wrap items-center gap-2" data-proxy-route-preset="{{ $model }}"
        x-data="{ presets: @js($values), choice: 'custom',
            init() {
                const now = Number(this.$wire.{{ $model }}) || 0;
                this.choice = this.presets.includes(now) ? now : 'custom';
                this.$watch('choice', (value) => { if (value !== 'custom') this.$wire.{{ $model }} = value });
            } }">
        <x-ui.segmented x-model="choice" :aria-label="$label"
            :options="[...collect($presets)->map(fn ($text, $value) => ['value' => $value, 'label' => $text])->values()->all(), ['value' => 'custom', 'label' => 'Custom']]" />
        <div class="flex items-center gap-2" x-show="choice === 'custom'" x-cloak>
            <div class="w-28"><x-forms.input type="number" :id="$model" :min="$min" :max="$max" :aria-label="$label" /></div>
            <span class="text-[12px] text-neutral-500 dark:text-fg-dim">{{ $unit }}</span>
        </div>
    </div>
</x-ui.field>
