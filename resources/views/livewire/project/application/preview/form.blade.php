{{-- The preview URL template, inside Previews › Configuration: saves on change and shows the address of an example
     pull request. --}}
@php
    // In @php: Blade would read {{ }} in a directive as an echo.
    $isDefault = $application->preview_url_template === '{{pr_id}}.{{domain}}';
    $host = $application->fqdn ? (parse_url((string) str($application->fqdn)->before(',')->trim(), PHP_URL_HOST) ?: null) : null;
    $example = $previewUrlTemplate ? str_replace(['{{pr_id}}', '{{random}}', '{{domain}}', ' '], ['42', 'k3x9a2', $host ?? 'your-domain', ''], $previewUrlTemplate) : null;
@endphp
<div class="grid gap-1.5">
    <x-forms.input id="previewUrlTemplate" label="Preview address" wire:change="submit"
        helper="The address of each preview. @@{{ pr_id }}: the pull request number, @@{{ random }}: a random name, @@{{ domain }}: the domain of the application."
        canGate="update" :canResource="$application" />
    <p class="pv-example">
        @if ($example)
            Pull request #42 opens at <b>{{ $example }}</b>
        @endif
        @can('update', $application)
            @if (! $isDefault)
                <button type="button" class="pv-reset" wire:click="resetToDefault">Reset to default</button>
            @endif
        @endcan
    </p>
</div>
