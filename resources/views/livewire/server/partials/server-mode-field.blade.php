{{--
    Server mode (Active / Maintenance / Inactive). UI only for now: the value is not saved and changes nothing.
    A normal field select, like Server timezone.
--}}
@php
    $serverModes = [
        ['value' => 'active', 'label' => 'Active', 'tone' => 'success', 'description' => 'Coolify checks and manages this server.'],
        ['value' => 'maintenance', 'label' => 'Maintenance', 'tone' => 'blue', 'description' => 'Coolify still manages it; apps on this server show a maintenance page.'],
        ['value' => 'inactive', 'label' => 'Inactive', 'tone' => 'neutral', 'description' => 'Coolify stops managing it; everything on the server keeps running.'],
    ];
@endphp
<x-ui.field label="Server mode">
    <x-slot:labelSuffix><x-ui.tooltip label="About Server mode" align="start"><x-slot:content>How Coolify treats this server. Active: Coolify checks and manages it. Maintenance: Coolify still manages it, and apps on it show a maintenance page. Inactive: Coolify stops managing it; everything on it keeps running.</x-slot:content></x-ui.tooltip></x-slot:labelSuffix>
    <x-ui.select id="serverMode" :wire="false" value="active" :options="$serverModes" />
</x-ui.field>
