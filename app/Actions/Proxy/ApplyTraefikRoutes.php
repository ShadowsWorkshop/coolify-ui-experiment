<?php

namespace App\Actions\Proxy;

use App\Models\Server;
use App\Support\ProxyOverview;
use App\Support\TraefikRoutes;
use App\Support\TraefikSettings;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Saves the custom routes of a server (Proxy › Routing) and writes the dynamic file that Coolify builds from them
 * (dynamic/coolify-routes.yaml; removed when there is no route). Traefik reads the file at once.
 */
class ApplyTraefikRoutes
{
    use AsAction;

    /** @param  list<array<string, mixed>>  $routes  checked routes (App\Support\TraefikRoutes::validate) */
    public function handle(Server $server, array $routes): void
    {
        $directory = rtrim($server->proxyPath(), '/').'/dynamic';
        $file = escapeshellarg($directory.'/'.TraefikRoutes::FILE);
        // Behind Cloudflare or a load balancer, the allowed addresses and the rate limit read the visitor from X-Forwarded-For.
        $trusted = TraefikSettings::for($server)['trusted_ips'];
        $yaml = TraefikRoutes::build($routes, $server->traefikCertificateResolver(), $trusted);
        instant_remote_process($yaml === null ? ['rm -f '.$file] : [
            'mkdir -p '.escapeshellarg($directory),
            'echo '.escapeshellarg(base64_encode($yaml)).' | base64 -d > '.$file,
        ], $server);
        TraefikRoutes::save($server, $routes);
        ProxyOverview::forget($server);
    }
}
