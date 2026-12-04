{{-- Deploy webhook: the URL to POST to, with an API token. $resource, $deploywebhook. resources/css/ui/webhooks.css --}}
@php $deployUrl = str($deploywebhook ?? '')->replace('&force=false', '')->value(); @endphp
<x-ui.section id="deploy-webhook-section" title="Deploy webhook"
    info="Send a POST request to this URL to deploy, with an API token that has the deploy permission in the header: Authorization: Bearer &lt;token&gt;. Add &amp;force=true to build without cache.">
    <x-slot:actions>
        <x-ui.button size="sm" :href="route('security.api-tokens')" navigate>API tokens</x-ui.button>
        <x-ui.button size="sm" href="https://coolify.io/docs/api-reference/authorization" target="_blank">
            Documentation
            <x-external-link />
        </x-ui.button>
    </x-slot:actions>
    <x-api-disabled-callout class="mb-4" message="Enable API access before external services can call the deploy webhook." />
    <div class="wh-url" data-deploy-webhook>
        <span class="wh-method" title="A GET request gets 405.">POST</span>
        <div class="min-w-0 flex-1">
            <x-ui.input :value="$deployUrl" readonly :lock="false" :copy="\Illuminate\Support\Js::from($deployUrl)->toHtml()"
                aria-label="Deploy webhook URL" x-on:keydown.prevent="" x-on:focus="$event.target.select()" />
        </div>
    </div>
</x-ui.section>
