{{-- The "View all" link of x-section-heading (uses its $href, $actionLabel, and $icon). Renders <x-ui.section.link>. --}}
<x-ui.section.link :href="$href" :label="$actionLabel ?? 'View all'" :icon="$icon ?? null" />
