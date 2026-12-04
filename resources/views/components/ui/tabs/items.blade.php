{{-- The `items` of <x-ui.tabs> (an include, not a component: it uses the parent's variables). --}}
@foreach ($items as $item)
    <x-ui.tabs.tab :value="$item['value'] ?? null" :href="$item['href'] ?? null" :model="$model"
        :active="isset($item['active']) ? (bool) $item['active'] : (($item['value'] ?? null) === $value)"
        :count="$item['count'] ?? null" :dot="$item['dot'] ?? false" :dot-label="$item['dotLabel'] ?? null"
        :disabled="$item['disabled'] ?? false" :navigate="$item['navigate'] ?? true">{{ $item['label'] }}</x-ui.tabs.tab>
@endforeach
