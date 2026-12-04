<?php

namespace App\Actions\Proxy;

use App\Enums\ProxyTypes;
use App\Models\Server;
use App\Support\TraefikSettings;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Saves pages of the proxy (Server::PROXY_ERROR_PAGES) and writes them to the server. A custom 502 or 504 page of a
 * Traefik that Coolify manages also changes its entry points. Returns true when the proxy needs a restart for that.
 *
 * @param  array<string, ?string>  $changes  file => the new page (null: the page of Coolify)
 * @param  array<string, ?array<string, string>>  $headers  file => its response headers (null: the first headers)
 */
class SaveProxyErrorPages
{
    use AsAction;

    public function handle(Server $server, array $changes, array $headers = []): bool
    {
        $changes = array_filter($changes, fn (?string $page, string $file) => $page !== $server->proxyErrorPageSaved($file), ARRAY_FILTER_USE_BOTH);
        $headers = array_filter($headers, fn (?array $list, string $file) => ($list ?? Server::PROXY_PAGE_DEFAULT_HEADERS[$file]) !== $server->proxyPageHeaders($file), ARRAY_FILTER_USE_BOTH);
        if ($changes === [] && $headers === []) {
            return false;
        }
        // Before the change: without saved settings, the mode compares the file with what the pages would build.
        $managedTraefik = $server->proxyType() === ProxyTypes::TRAEFIK->value && TraefikSettings::mode($server) === 'managed';
        $gatewayBefore = $server->proxyCustomGatewayPages();
        foreach ($changes as $file => $page) {
            $server->setProxyErrorPage($file, $page);
        }
        foreach ($headers as $file => $list) {
            $server->setProxyPageHeaders($file, $list);
        }
        $gateway = $server->proxyCustomGatewayPages();
        if ($gateway !== []) {
            // Stays set: a running proxy keeps its entry point flag until a restart, so the middleware must stay defined.
            $server->proxy->gateway_errors_defined = true;
        }
        $server->save();
        auditLog('ui.server.proxy.configuration_saved', ['team_id' => $server->team_id, 'server_uuid' => $server->uuid, 'server_name' => $server->name, 'changed_fields' => array_keys([...$changes, ...$headers])]);

        // The pages first: the middleware below points at them.
        $server->setupDefaultRedirect();
        if ((array_key_exists('maintenance.html', $changes) || array_key_exists('maintenance.html', $headers)) && $server->maintenanceResources()->isNotEmpty()) {
            $server->setupMaintenancePages();
        }
        if (! $managedTraefik || $gateway === $gatewayBefore) {
            return false;
        }
        ApplyTraefikSettings::run($server, TraefikSettings::for($server), null, 'Error pages');

        return true;
    }
}
