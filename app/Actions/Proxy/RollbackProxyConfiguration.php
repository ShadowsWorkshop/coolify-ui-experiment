<?php

namespace App\Actions\Proxy;

use App\Enums\ProxyTypes;
use App\Models\ProxyConfigVersion;
use App\Models\Server;
use App\Support\ProxyConfigFiles;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Writes the files of a config version back: docker-compose.yml through SaveProxyConfiguration (the proxy needs a
 * restart), and the dynamic files (Traefik reloads them by itself; Caddy is reloaded). Dynamic files that the version
 * does not have are deleted, except the ones Coolify writes itself. Then a new version records the rollback, and the
 * versions between turn `rolled_back`.
 */
class RollbackProxyConfiguration
{
    use AsAction;

    public function handle(Server $server, ProxyConfigVersion $version): ?ProxyConfigVersion
    {
        abort_unless($version->server_id === $server->id, 404);
        $target = $version->files;
        $current = ProxyConfigFiles::read($server) ?? [];
        $dynamic = rtrim($server->proxyPath(), '/').'/dynamic';
        $commands = ['mkdir -p '.escapeshellarg($dynamic)];

        foreach ($target as $path => $content) {
            if (! str_starts_with($path, 'dynamic/') || ($current[$path] ?? null) === $content) {
                continue;
            }
            $name = basename($path);
            validateFilenameSafe($name, 'proxy configuration filename');
            $commands[] = 'echo '.escapeshellarg(base64_encode($content)).' | base64 -d > '.escapeshellarg($dynamic.'/'.$name);
        }
        foreach (array_keys($current) as $path) {
            if (str_starts_with($path, 'dynamic/') && ! array_key_exists($path, $target) && ! in_array($path, ProxyConfigFiles::MANAGED, true)) {
                $name = basename($path);
                validateFilenameSafe($name, 'proxy configuration filename');
                $commands[] = 'rm -f '.escapeshellarg($dynamic.'/'.$name);
            }
        }
        if (count($commands) > 1) {
            instant_remote_process($commands, $server);
            if ($server->proxyType() === ProxyTypes::CADDY->value) {
                $server->reloadCaddy();
            }
        }
        if (isset($target['docker-compose.yml']) && ($current['docker-compose.yml'] ?? null) !== $target['docker-compose.yml']) {
            SaveProxyConfiguration::run($server, $target['docker-compose.yml'], 'Rolled back to v'.$version->number);
        }

        $new = ProxyConfigFiles::record($server, 'Rolled back to v'.$version->number);
        // As n4-supervisor: the applied versions after the target are undone now (no new version: nothing changed).
        if ($new) {
            ProxyConfigVersion::query()->where('server_id', $server->id)->whereBetween('number', [$version->number + 1, $new->number - 1])
                ->where('result', 'applied')->update(['result' => 'rolled_back']);
        }

        return $new;
    }
}
