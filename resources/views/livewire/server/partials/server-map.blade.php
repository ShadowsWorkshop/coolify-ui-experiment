{{--
    Map view of /servers (experiment): the servers with a location (server_metadata.location: lat, lng,
    label) as pins on a world map; arcs from the Coolify host to the others; the countries with a server
    are tinted in their servers' status color (worst wins); each arc has its server's status color. Hover,
    focus or click a pin for its card. Map: livewire/server/partials/world-paths.
--}}
@php
    $project = fn (float $lat, float $lng): array => [round(($lng + 180) / 360 * 1000, 1), round((84 - $lat) / 142 * 500, 1)];
    $pins = collect($serverRows)->filter(fn ($row) => is_array($row['location'] ?? null)
        && is_numeric($row['location']['lat'] ?? null) && is_numeric($row['location']['lng'] ?? null))
        ->map(function ($row) use ($project) {
            [$x, $y] = $project((float) $row['location']['lat'], (float) $row['location']['lng']);

            return $row + ['x' => $x, 'y' => $y];
        })->values();
    $host = $pins->firstWhere('isCoolifyHost', true);
    $unlocated = collect($serverRows)->reject(fn ($row) => $pins->contains('uuid', $row['uuid']))->pluck('name');
@endphp
<section class="section-island" x-cloak x-show="viewMode === 'map'" aria-label="Server map"
    x-data="{
        active: null,
        pins: @js($pins),
        below: false,
        show(uuid) {
            this.active = this.pins.find(pin => pin.uuid === uuid) ?? null;
            this.$nextTick(() => this.place());
        },
        // Below the pin when the card fits under it inside the map, else above.
        place() {
            if (!this.active) return;
            const map = this.$refs.map.getBoundingClientRect();
            const card = this.$refs.card.offsetHeight + 24;
            const pinY = this.active.y / 500 * map.height;
            this.below = map.height - pinY >= card || pinY < card;
        },
        tintCountries(tries = 20) {
            const svg = this.$refs.map;
            // isPointInFill needs a rendered map: wait until the Map view shows.
            if (!svg.getBoundingClientRect().width) {
                if (tries) requestAnimationFrame(() => this.tintCountries(tries - 1));
                return;
            }
            for (const pin of this.pins) {
                const point = svg.createSVGPoint();
                point.x = pin.x; point.y = pin.y;
                const country = [...svg.querySelectorAll('.server-map-land path')].find(path => path.isPointInFill(point));
                if (!country) continue;
                // The country takes its servers' worst status: error, then warning, then success.
                const rank = { error: 3, warning: 2, success: 1, neutral: 0 };
                const tone = pin.badge?.tone ?? 'neutral';
                if ((rank[tone] ?? 0) >= (rank[country.dataset.tone] ?? -1)) country.dataset.tone = tone;
                country.classList.add('has-server');
            }
        },
    }" x-effect="viewMode === 'map' && $nextTick(() => tintCountries())">
    <x-ui.section.heading title="Map"
        subtitle="Where your servers run (experiment). A server shows here when it has a location." />
    <div class="server-map" x-on:mouseleave="active = null">
        <svg x-ref="map" viewBox="0 0 1000 500" class="server-map-svg" role="img" aria-label="World map of your servers">
            <g class="server-map-land">@include('livewire.server.partials.world-paths')</g>
            @if ($host)
                @foreach ($pins as $pin)
                    @continue($pin['uuid'] === $host['uuid'])
                    @php
                        $distance = hypot($pin['x'] - $host['x'], $pin['y'] - $host['y']);
                        $cx = ($pin['x'] + $host['x']) / 2;
                        $cy = min($pin['y'], $host['y']) - $distance * 0.3;
                    @endphp
                    <path class="server-map-arc" data-tone="{{ $pin['badge']['tone'] ?? 'neutral' }}" d="M{{ $host['x'] }},{{ $host['y'] }} Q{{ round($cx, 1) }},{{ round($cy, 1) }} {{ $pin['x'] }},{{ $pin['y'] }}" />
                @endforeach
            @endif
            @foreach ($pins as $pin)
                <g class="server-map-pin" data-tone="{{ $pin['badge']['tone'] ?? 'neutral' }}" tabindex="0"
                    transform="translate({{ $pin['x'] }} {{ $pin['y'] }})" role="button"
                    aria-label="{{ $pin['name'] }}, {{ $pin['location']['label'] ?? '' }}"
                    x-on:mouseenter="show(@js($pin['uuid']))" x-on:focus="show(@js($pin['uuid']))"
                    x-on:click="show(@js($pin['uuid']))">
                    <circle class="server-map-halo" r="15" />
                    <circle class="server-map-dot" r="4.5" />
                </g>
            @endforeach
        </svg>

        {{-- The hovered pin's card: the grid view's server card (components/server-card). --}}
        <div class="server-map-card" x-ref="card" x-show="active" x-cloak x-transition.opacity.duration.150ms
            x-bind:style="active && `left: ${active.x / 10}%; top: ${active.y / 5}%`"
            x-bind:class="below ? 'is-below' : ''">
            <template x-for="server in (active ? [active] : [])" :key="server.uuid">
                <x-server-card />
            </template>
        </div>
    </div>
    @if ($unlocated->isNotEmpty())
        <p class="mt-3 text-[12px] text-neutral-500 dark:text-fg-faint">No location yet: {{ $unlocated->join(', ') }}.</p>
    @endif
</section>
