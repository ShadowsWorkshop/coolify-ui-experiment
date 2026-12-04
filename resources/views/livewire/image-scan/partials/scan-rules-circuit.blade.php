{{--
    The rules of a server as the preset cards of Security › Login Guard (.f2b in resources/css/ui/connection.css): Block
    deploys as four cards (the default of the level above, Never, Exploited, Fixable), then one panel with the other two
    rules as normal fields, with a pointer under the chosen card.
--}}
@php
    // The first card follows the team: "Use team setting", with the card that it means now.
    preg_match('/^(Use .+) \((.+)\)$/', (string) ($inheritLabels['gate_mode'] ?? ''), $m);
    $cardNames = ['Off' => 'Never block', 'On' => 'Block known exploits', 'Strict' => 'Block fixable'];
    $gateCards = [
        '' => [$m[1] ?? 'Use team setting', 'now: ' . ($cardNames[$m[2] ?? 'Off'] ?? 'Never block'), 'layers'],
        'off' => ['Never block', 'Every deploy goes live', 'plane'],
        'on' => ['Block known exploits', 'Known or likely exploit', 'siren'],
        'strict' => ['Block fixable', 'Also critical and high with a fix', 'bandage'],
    ];
    $chosen = array_search((string) $gateMode, array_map('strval', array_keys($gateCards)), true);
    $gateOn = $effectiveRules['gate_mode'] !== 'off';
@endphp
<div class="f2b scan-gate" data-scan-rules style="--f2b-at: {{ $chosen === false ? 0 : $chosen }}">
    <x-ui.field label="Block deploys" group>
        <div class="f2b-presets">
            @foreach ($gateCards as $value => [$name, $line, $icon])
                <button type="button" class="f2b-preset" data-gate="{{ $value === '' ? 'default' : $value }}"
                    aria-pressed="{{ (string) $gateMode === (string) $value ? 'true' : 'false' }}"
                    wire:click="$set('gateMode', '{{ $value }}')" @disabled(! $canEdit)>
                    <span class="cxm f2b-tile" aria-hidden="true"><x-reicon :name="$icon" variant="duotone" /></span>
                    <span class="f2b-text"><b>{{ $name }}</b><span>{{ $line }}</span></span>
                    <span class="f2b-check" aria-hidden="true"><svg viewBox="0 0 12 12" fill="none"><path d="m2.6 6.2 2.2 2.2 4.6-4.8" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"/></svg></span>
                </button>
            @endforeach
        </div>
    </x-ui.field>

    <div class="f2b-values" role="group" aria-label="More rules">
        <div class="min-w-0">
            <x-forms.inherited-listbox id="onScanError" label="If the scan cannot run" :disabled="! $canEdit || ! $gateOn"
                :inheritLabel="$inheritLabels['on_scan_error'] ?? null" :options="$onScanErrorOptions"
                helper="A scan can fail, for example when the registry cannot be reached. Applies when deploys can be blocked." />
            @unless ($gateOn)
                <p class="mt-1.5 text-[12px] text-neutral-500 dark:text-fg-faint">Only when deploys can be blocked.</p>
            @endunless
        </div>
        <x-forms.inherited-listbox id="countMedium" label="Count medium vulnerabilities" :disabled="! $canEdit"
            :inheritLabel="$inheritLabels['count_medium'] ?? null" :options="$countMediumOptions"
            helper="Medium vulnerabilities that an update fixes give a security update and count for Block fixable. Vulnerabilities with a known or likely exploit always count." />
    </div>
    <p class="text-[12px] text-neutral-500 dark:text-fg-faint">Applies to the deploys of apps on this server. An app can set its own rules.</p>
</div>
