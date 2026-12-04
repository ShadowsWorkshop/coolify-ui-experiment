{{-- The flow of a request, drawn as the Route check of a server (.rc in connection.css): rows from the top, then a fork
     into branches with an elbow off the main wire. It reads plan() of the Alpine form around it: { rows, branches },
     a row is { kind: 'end' | 'gate', icon, title, value }. Used by the forms of a route and of Traefik. --}}
@php
    $flowIcons = collect(['globe', 'link', 'arrow-right', 'lock', 'layers', 'shield-alert', 'shield-star', 'bolt', 'keys', 'profile', 'sliders', 'code', 'upload', 'refresh',
        'check-circle', 'servers', 'network', 'filter', 'cloud', 'box2', 'file-content', 'eye', 'time-back'])
        ->mapWithKeys(fn (string $icon) => [$icon => \Illuminate\Support\Facades\Blade::render('<x-reicon name="'.$icon.'" variant="duotone" />')]);
@endphp
<div x-data="{ icons: @js($flowIcons) }">
    <div class="rc tfr-flow">
        <div class="rc-circuit">
            <template x-for="(row, index) in plan().rows" :key="'row' + index + row.title">
                <div class="rc-row" :data-kind="row.kind">
                    <span class="rc-rail">
                        <span class="rc-wire is-in" :class="index === 0 ? 'is-none' : ''"></span>
                        <template x-if="row.kind === 'end'"><span class="cxm rc-tile" x-html="icons[row.icon]"></span></template>
                        <template x-if="row.kind !== 'end'"><span class="rc-gate" data-state="skip" x-html="icons[row.icon]"></span></template>
                        <span class="rc-wire" :class="index === plan().rows.length - 1 && ! plan().branches.length ? 'is-none' : ''"></span>
                    </span>
                    <div class="rc-main">
                        <div class="rc-line">
                            <span class="usage-row-label"><span x-text="row.title"></span></span>
                            <span class="usage-row-value"><span class="usage-row-limit" x-text="row.value"></span></span>
                        </div>
                    </div>
                </div>
            </template>
            {{-- One branch for each path rule, and one for every other path: an elbow off the main wire. --}}
            <div class="tfr-fork" x-show="plan().branches.length">
                <template x-for="(branch, number) in plan().branches" :key="'branch' + number + branch[0].title">
                    <div class="tfr-branch" :data-last="number === plan().branches.length - 1 ? '' : null" data-proxy-route-branch>
                        <template x-for="(row, index) in branch" :key="'branch' + number + '-' + index + row.title">
                            <div class="rc-row" :data-kind="row.kind">
                                <span class="rc-rail">
                                    <span class="rc-wire is-in" :class="index === 0 ? 'is-none' : ''"></span>
                                    <template x-if="row.kind === 'end'"><span class="cxm rc-tile" x-html="icons[row.icon]"></span></template>
                                    <template x-if="row.kind !== 'end'"><span class="rc-gate" data-state="skip" x-html="icons[row.icon]"></span></template>
                                    <span class="rc-wire" :class="index === branch.length - 1 ? 'is-none' : ''"></span>
                                </span>
                                <div class="rc-main">
                                    <div class="rc-line">
                                        <span class="usage-row-label"><span x-text="row.title"></span></span>
                                        <span class="usage-row-value"><span class="usage-row-limit" x-text="row.value"></span></span>
                                    </div>
                                </div>
                            </div>
                        </template>
                    </div>
                </template>
            </div>
        </div>
    </div>
</div>
