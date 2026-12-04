<?php

namespace App\Actions\Proxy;

use App\Models\Server;
use App\Support\TraefikCompose;
use App\Support\TraefikRoutes;
use App\Support\TraefikSettings;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Saves the Traefik settings of a server (and its secrets, when given) and writes the static configuration that
 * Coolify builds from them: traefik.env (the secrets, mode 600, next to docker-compose.yml) and docker-compose.yml
 * (through generateDefaultProxyConfiguration → SaveProxyConfiguration, which records a Config version). The proxy
 * needs a restart to use it. Returns the new docker-compose.yml.
 *
 * @param  ?array<string, string>  $env  null: keep the stored secrets
 */
class ApplyTraefikSettings
{
    use AsAction;

    public function handle(Server $server, array $settings, ?array $env = null, string $summary = 'Traefik settings'): string
    {
        // The proxy runs with the settings that are saved now: keep them as the running ones (Request flow) before
        // the new ones replace them.
        if ($server->proxy->get('status') === 'running' && ! $server->hasPendingProxyConfiguration() && TraefikSettings::stored($server)) {
            $server->proxy->traefik_applied = TraefikSettings::for($server);
        }
        TraefikSettings::save($server, [...$settings, 'mode' => 'managed']);
        if ($env !== null) {
            TraefikSettings::setEnv($server, $env);
        }
        $env = TraefikSettings::env($server);
        $file = escapeshellarg(rtrim($server->proxyPath(), '/').'/traefik.env');
        if ($env === []) {
            instant_remote_process(['rm -f '.$file], $server);
        } else {
            $content = collect($env)->map(fn ($value, $key) => $key.'='.str_replace(["\r", "\n"], '', (string) $value))->implode("\n")."\n";
            instant_remote_process([
                'mkdir -p '.escapeshellarg(rtrim($server->proxyPath(), '/')),
                '(umask 077 && echo '.escapeshellarg(base64_encode($content)).' | base64 -d > '.$file.')',
                'chmod 600 '.$file,
            ], $server);
        }

        // The middlewares for every request and the oldest TLS version: a dynamic file that Coolify owns.
        $global = escapeshellarg(rtrim($server->proxyPath(), '/').'/dynamic/'.TraefikCompose::GLOBAL_FILE);
        $dynamic = TraefikCompose::dynamic(TraefikSettings::for($server));
        instant_remote_process($dynamic === null ? ['rm -f '.$global] : [
            'mkdir -p '.escapeshellarg(rtrim($server->proxyPath(), '/').'/dynamic'),
            'echo '.escapeshellarg(base64_encode($dynamic)).' | base64 -d > '.$global,
        ], $server);

        // The custom routes read the visitor address through the addresses in front: their file follows.
        if (TraefikRoutes::for($server) !== []) {
            ApplyTraefikRoutes::run($server, TraefikRoutes::for($server));
        }

        return (string) generateDefaultProxyConfiguration($server, [], $summary);
    }
}
