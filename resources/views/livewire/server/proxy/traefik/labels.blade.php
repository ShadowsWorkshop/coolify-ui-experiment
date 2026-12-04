{{-- How a resource uses a port or a resolver ($labels: TraefikFeatures rows() 'details'): a title with the switch at
     the right, the text, and the lines as container labels (an application, a database) or as the labels of a service
     in a Docker Compose file. --}}
@php
    $labelLines = array_values(array_filter(explode("\n", $labels['code'])));
    // A map (key: "value"), as Docker Compose takes labels: keys and values get their own colors.
    $composeCode = "services:\n  <service>:\n    labels:\n".collect(['traefik.enable=true', ...$labelLines])
        ->map(fn ($line) => '      '.strstr($line, '=', true).': "'.str_replace('"', '\\"', substr(strstr($line, '='), 1)).'"')->implode("\n");
@endphp
<div class="grid gap-2" x-data="{ labelsAs: 'labels' }" data-traefik-labels>
    <div class="flex items-center justify-between gap-3">
        <p class="text-[13px] font-medium text-neutral-900 dark:text-fg">Use it in a resource</p>
        <x-ui.segmented aria-label="Show as" x-model="labelsAs" size="sm"
            :options="[['value' => 'labels', 'label' => 'Container labels'], ['value' => 'compose', 'label' => 'Docker Compose']]" />
    </div>
    <p class="text-[12.5px] text-neutral-600 dark:text-fg-dim">{{ $labels['text'] }}</p>
    <div x-show="labelsAs === 'labels'">
        <x-ui.code.block language="env" :title="$labels['title']" :code="$labels['code']" wrap />
    </div>
    <div x-show="labelsAs === 'compose'" x-cloak>
        <x-ui.code.block language="yaml" title="docker-compose.yml" :code="$composeCode" wrap />
    </div>
</div>
