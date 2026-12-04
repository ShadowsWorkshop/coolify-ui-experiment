{{-- Old name of <x-ui.table.sort> (docs/ui/data.md#table). Same props. --}}
@props([
    'label',
    'asc',
    'desc',
    'first' => 'asc',
    'model' => 'sortBy',
    'then' => null,
    'action' => null,
    'current' => null,
])

<x-ui.table.sort :label="$label" :asc="$asc" :desc="$desc" :first="$first" :model="$model" :then="$then"
    :action="$action" :current="$current" {{ $attributes }} />
