<div>
@if (! $canReadLogs)
    <x-callout type="info" title="Hidden (only admins can view)">
        Container logs can contain secrets.
    </x-callout>
@else
<div @class(['w-full min-w-0', 'runtime-log-shell' => $collapsible])>
    <x-ui.logs live wrap :viewer-id="'logs-'.$this->getId()" :ranges="\App\Livewire\Project\Shared\GetLogs::LOG_RANGES" :actions-target="$actionsTarget" :label="($displayName ?? $container ?? 'Container').' logs'" :collapsible="$collapsible"
        :expanded="$expandByDefault || ! $collapsible"  :timezone="getServerTimezone($server)"
        :file-name="$container ?? 'logs'" empty-text="No logs in this time range"
        empty-hint="Choose a longer time range, or wait for new output.">
        @if ($collapsible)
            <x-slot:header>
                <div class="runtime-log-trigger" x-on:click="toggleExpanded()">
                    <svg class="w-4 h-4 transition-transform" :class="expanded ? 'rotate-90' : ''" viewBox="0 0 24 24"
                        xmlns="http://www.w3.org/2000/svg">
                        <path fill="currentColor" d="M8.59 16.59L13.17 12 8.59 7.41 10 6l6 6-6 6-1.41-1.41z" />
                    </svg>
                    @if ($displayName)
                        <h4>{{ $displayName }}</h4>
                    @elseif ($resource?->type() === 'application' || str($resource?->type())->startsWith('standalone'))
                        <h4>{{ $container }}</h4>
                    @else
                        <h4>{{ str($container)->beforeLast('-')->headline() }}</h4>
                    @endif
                    @if ($pull_request)
                        <div>({{ $pull_request }})</div>
                    @endif
                    <span x-cloak x-show="expanded && streaming"><x-loading /></span>
                </div>
            </x-slot:header>
        @endif
    </x-ui.logs>
</div>
@endif
</div>
