{{--
    A choice between a few types, as Connection type on the server Connection page (resources/css/ui/connection.css):
    the chosen type in a spotlight card (icon tile, name, one line); the others on the switch board at its right
    ("Switch to …", arrows to flip through them). The page shows the settings of the chosen type below it.
    `model`: an Alpine expression that gives the chosen key. `choose`: an Alpine statement that runs on a click on the
    board, with `type` = the key to switch to.
    <x-ui.type-switch :options="['http' => ['label' => 'HTTP-01', 'line' => 'Over port 80', 'icon' => 'globe']]" value="http"
        model="$wire.challenge" choose="$wire.set('challenge', type)" />
--}}
@props([
    'options' => [], // key => ['label' => …, 'line' => …, 'icon' => reicon name]
    'value' => null, // the chosen key, for the first paint
    'model' => 'null',
    'choose' => '',
    // Alpine expression: true = the board does nothing (for example for a member).
    'locked' => 'false',
    'noun' => 'type',
])

@php
    $glyphs = collect($options)->map(fn ($option) => \Illuminate\Support\Facades\Blade::render('<x-reicon name="'.$option['icon'].'" variant="duotone" />'));
@endphp

<div {{ $attributes->class(['cxs']) }} x-data="{
        labels: @js(collect($options)->map(fn ($option) => $option['label'])),
        glyphs: @js($glyphs),
        flapIndex: 0,
        flapAnim: null,
        flipping: false,
        get mode() { return {{ $model }} },
        others() { return Object.keys(this.labels).filter((key) => key !== this.mode) },
        flapType() { return this.others()[this.flapIndex % this.others().length] },
        flip(step) {
            if (this.flipping) return;
            this.flipping = true;
            const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            const count = this.others().length;
            this.flapAnim = step > 0 ? 'out-next' : 'out-prev';
            setTimeout(() => {
                this.flapIndex = (this.flapIndex + step + count) % count;
                this.flapAnim = step > 0 ? 'in-next' : 'in-prev';
                setTimeout(() => { this.flapAnim = null; this.flipping = false; }, reduce ? 0 : 230);
            }, reduce ? 0 : 130);
        },
        pick() {
            if ({{ $locked }}) return;
            const type = this.flapType();
            this.flapIndex = 0;
            {{ $choose }}
        },
    }">
    @foreach ($options as $key => $option)
        <div class="cxs-spot" data-type="{{ $key }}" x-show="mode === @js((string) $key)" @if ((string) $key !== (string) $value) x-cloak @endif>
            <span class="cxm cxs-icon">{!! $glyphs[$key] !!}</span>
            <div class="cxs-text">
                <div class="cxs-name">{{ $option['label'] }}</div>
                <p>{{ $option['line'] }}</p>
            </div>
        </div>
    @endforeach

    <div class="cxf2">
        <button type="button" class="cxf2-arrow" x-on:click="flip(-1)" aria-label="Previous {{ $noun }}"><svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m10 3.5-4.5 4.5 4.5 4.5"/></svg></button>
        <button type="button" class="cxf2-board" x-on:click="pick()" :aria-label="`Switch to ${labels[flapType()]}`" x-bind:disabled="{{ $locked }}">
            <span class="cxf2-slide" :data-anim="flapAnim" :key="flapIndex">
                <span class="cxm cxf2-icon" x-html="glyphs[flapType()]"></span>
                <span class="cxf2-text"><span class="cxf2-small">Switch to</span>
                    <b><span x-text="labels[flapType()]"></span></b></span>
            </span>
            <span class="cxf2-count" x-text="`${flapIndex % others().length + 1}/${others().length}`"></span>
        </button>
        <button type="button" class="cxf2-arrow" x-on:click="flip(1)" aria-label="Next {{ $noun }}"><svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m6 3.5 4.5 4.5L6 12.5"/></svg></button>
    </div>
</div>
