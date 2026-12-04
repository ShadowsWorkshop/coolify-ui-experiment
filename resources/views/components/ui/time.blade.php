{{--
    Relative time ("3 minutes ago") that stays current; the exact date and time as its title.
    Docs: docs/ui/foundations.md#time.
    <x-ui.time :datetime="$deployment->created_at" />  <x-ui.time datetime="2026-11-10T10:00:00Z" format="short" />
--}}
@props([
    'datetime', // Carbon, DateTimeInterface, ISO string or Unix seconds
    'format' => 'long', // long: "3 minutes ago"; short: "3 min. ago"; narrow: "3m ago"
])

@php
    try {
        $date = $datetime instanceof \DateTimeInterface
            ? \Illuminate\Support\Carbon::instance($datetime)
            : (is_numeric($datetime) ? \Illuminate\Support\Carbon::createFromTimestamp($datetime) : \Illuminate\Support\Carbon::parse($datetime));
    } catch (\Throwable) {
        $date = null;
    }
@endphp

@if ($date)
    <time datetime="{{ $date->toIso8601String() }}" title="{{ $date->toDayDateTimeString() }}"
        x-data="uiTime(@js($date->toIso8601String()), @js($format))"
        {{ $attributes->merge(['class' => 'ui-time']) }}>{{ $date->diffForHumans(['short' => $format !== 'long']) }}</time>
@else
    <span {{ $attributes->merge(['class' => 'ui-time']) }}>—</span>
@endif
