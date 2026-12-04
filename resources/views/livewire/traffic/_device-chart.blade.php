{{-- Requests by device type (Desktop, Mobile, Tablet, Bot…), as the share bar of the status codes. It updates with the
     Livewire render. @param array $labels, $series: the device names and their request counts. --}}
@php
    $deviceColors = ['#3b82f6', '#06b6d4', '#65a30d', '#eab308', '#ec4899', '#a855f7'];
    $codes = collect(array_values($labels ?? []))->map(fn ($label, $index) => [
        'label' => $label, 'count' => (int) (($series ?? [])[$index] ?? 0), 'color' => $deviceColors[$index % count($deviceColors)],
    ])->all();
@endphp
@include('livewire.traffic._status-codes', ['codes' => $codes])
