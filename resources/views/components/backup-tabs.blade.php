{{-- Backup section tabs: links, or in-page tabs on `activeSection` for a service schedule. Renders <x-ui.tabs> (docs/ui/overlays.md). --}}
@props([
    'context',
    'parameters',
    'section',
])

@php
    $routes = match ($context) {
        'service-schedule' => [
            'general' => true,
            'danger' => true,
        ],
        'service' => [
            'general' => 'project.service.database.backup.show',
            'executions' => 'project.service.database.backup.executions',
            'danger' => 'project.service.database.backup.danger',
        ],
        'service-volume' => [
            'general' => 'project.service.volume-backups.show',
            'executions' => 'project.service.volume-backups.executions',
            'danger' => 'project.service.volume-backups.danger',
        ],
    };

    $inPage = $context === 'service-schedule';
    $items = collect([
        ['value' => 'general', 'label' => 'General'],
        ['value' => 'executions', 'label' => 'Executions'],
        ['value' => 'danger', 'label' => 'Danger Zone'],
    ])->filter(fn (array $item): bool => isset($routes[$item['value']]))
        ->map(fn (array $item): array => $inPage ? $item : $item + ['href' => route($routes[$item['value']], $parameters)])
        ->values()
        ->all();
@endphp

<x-ui.tabs label="Backup sections" bordered :items="$items" :value="$section" :model="$inPage ? 'activeSection' : null" />
