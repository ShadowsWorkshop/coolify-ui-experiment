{{--
    Activity calendar (docs/ui/data.md#heatmap): one cell per day, 7 rows (Sun–Sat) by `weeks`
    columns, ending at `end`. Five levels of the accent; level 0 is a faint well. Month names on
    top, Mon / Wed / Fri on the side, a summary and a Less → More legend below.
    Keyboard: the grid is one tab stop; arrows, Home and End move the active day.
    <x-ui.heatmap :data="['2026-10-06' => 3]" unit="deployments" label="Deployments" />
--}}
@props([
    // Counts per day: ['2026-10-06' => 3] or [['date' => '2026-10-06', 'count' => 3]].
    'data' => [],
    'weeks' => 53,
    // Last day shown. Default: the latest date in `data`, else today.
    'end' => null,
    // Noun in each cell's label: "3 deployments on …".
    'unit' => 'contributions',
    'label' => 'Activity',
    'months' => true,
    'weekdays' => true,
    'legend' => true,
    'summary' => true,
    // Smaller cells, e.g. one heatmap per table row.
    'compact' => false,
])

@php
    $counts = collect($data)->mapWithKeys(fn ($v, $k) => is_array($v) ? [$v['date'] => (int) $v['count']] : [$k => (int) $v]);
    $last = \Illuminate\Support\Carbon::parse($end ?? ($counts->keys()->max() ?? 'today'))->startOfDay();
    $first = $last->copy()->subDays($last->dayOfWeek)->subWeeks($weeks - 1);
    $singular = \Illuminate\Support\Str::singular($unit);
    $grid = [];
    $max = 0;
    $total = 0;
    for ($w = 0, $day = $first->copy(); $w < $weeks; $w++) {
        for ($r = 0; $r < 7; $r++, $day->addDay()) {
            $count = $day->gt($last) ? 0 : ($counts[$day->toDateString()] ?? 0);
            $max = max($max, $count);
            $total += $count;
            $grid[$w][$r] = ['day' => $day->copy(), 'count' => $count, 'pad' => $day->gt($last)];
        }
    }
    // One label per month, at the column where it begins; dropped when too close to the next.
    $monthLabels = [];
    foreach ($grid as $w => $col) {
        $starts = collect($col)->first(fn ($c) => $c['day']->day === 1)['day'] ?? ($w === 0 ? $col[0]['day'] : null);
        if ($starts) {
            $monthLabels[$w] = $starts->format('M');
        }
    }
    $keys = array_keys($monthLabels);
    foreach ($keys as $i => $w) {
        if (isset($keys[$i + 1]) && $keys[$i + 1] - $w < 3) {
            unset($monthLabels[$w]);
        }
    }
    $summaryLine = number_format($total).' '.($total === 1 ? $singular : $unit).' in the last '.$weeks.' weeks';
    $id = 'ui-heatmap-'.\Illuminate\Support\Str::lower(\Illuminate\Support\Str::random(6));
@endphp

<figure aria-label="{{ $label }}: {{ $summaryLine }}" @if ($compact) data-compact @endif
    x-data="uiHeatmap(@js($id), {{ $weeks }}, {{ $weeks - 1 }}, {{ $last->dayOfWeek }})"
    x-init="$refs.scroll.scrollLeft = $refs.scroll.scrollWidth" {{ $attributes->class(['ui-heatmap']) }}>
    <div class="ui-heatmap-scroll" x-ref="scroll">
        @if ($weekdays)
            <div class="ui-heatmap-days" @if ($months) data-months @endif aria-hidden="true">
                @foreach ([1 => 'Mon', 3 => 'Wed', 5 => 'Fri'] as $row => $name)
                    <span style="--row: {{ $row }}">{{ $name }}</span>
                @endforeach
            </div>
        @endif
        <div class="ui-heatmap-main">
            @if ($months)
                <div class="ui-heatmap-months" aria-hidden="true">
                    @foreach ($monthLabels as $w => $name)
                        <span style="--col: {{ $w }}">{{ $name }}</span>
                    @endforeach
                </div>
            @endif
            <div class="ui-heatmap-cells" role="grid" aria-label="{{ $label }}" aria-readonly="true" tabindex="0"
                :aria-activedescendant="activeId" x-on:keydown="key" x-on:focus="mark(w, r)"
                x-on:pointerover="hover" x-on:pointerleave="tip = ''">
                @for ($r = 0; $r < 7; $r++)
                    <div class="ui-heatmap-row" role="row">
                        @for ($w = 0; $w < $weeks; $w++)
                            @php
                                $c = $grid[$w][$r];
                                $level = $c['count'] <= 0 || $max === 0 ? 0 : min(4, (int) ceil($c['count'] / $max * 4));
                                $date = $c['day']->format('M j, Y');
                                $text = $c['count'] === 0 ? "No {$unit} on {$date}" : number_format($c['count']).' '.($c['count'] === 1 ? $singular : $unit)." on {$date}";
                            @endphp
                            @if ($c['pad'])
                                <span class="ui-heatmap-cell" role="gridcell" id="{{ $id }}-{{ $w }}-{{ $r }}" data-w="{{ $w }}" data-pad aria-hidden="true"></span>
                            @else
                                <span class="ui-heatmap-cell" role="gridcell" id="{{ $id }}-{{ $w }}-{{ $r }}" data-w="{{ $w }}"
                                    data-level="{{ $level }}" aria-label="{{ $text }}"></span>
                            @endif
                        @endfor
                    </div>
                @endfor
            </div>
        </div>
    </div>
    @if ($summary || $legend)
        <figcaption class="ui-heatmap-foot">
            @if ($summary)
                <span class="ui-heatmap-summary" x-text="tip || @js($summaryLine)">{{ $summaryLine }}</span>
            @endif
            @if ($legend)
                <span class="ui-heatmap-legend" aria-hidden="true">
                    Less
                    @for ($i = 0; $i < 5; $i++)
                        <span class="ui-heatmap-cell" data-level="{{ $i }}"></span>
                    @endfor
                    More
                </span>
            @endif
        </figcaption>
    @endif
</figure>
