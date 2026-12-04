<?php

namespace App\Actions\Proxy;

use App\Models\Server;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Turns on Traefik's Prometheus metrics for Proxy › Metrics (goroutines, threads, heap, garbage collections, open
 * connections). They go to their own entry point on 127.0.0.1:8082 inside the proxy container: not published, so only
 * `docker exec` reads them (the `traefik` entry point on :8080 is published on many servers). The proxy needs a
 * restart to use them. Returns false when the configuration has them already or has no Traefik command list.
 */
class EnableTraefikMetrics
{
    use AsAction;

    public const ADDRESS = '127.0.0.1:8082';

    public const FLAGS = ['--entrypoints.metrics.address='.self::ADDRESS, '--metrics.prometheus=true', '--metrics.prometheus.entrypoint=metrics'];

    public function handle(Server $server): bool
    {
        $configuration = (string) GetProxyConfiguration::run($server);
        if (self::isOn($configuration)) {
            return false;
        }
        // The flags go next to the first command flag, with its indent and quotes, so the file keeps its form.
        if (! preg_match('/^(\s*-\s*)([\'"]?)--(?:entrypoints|providers|api|ping)[.=][^\n]*$/mi', $configuration, $match, PREG_OFFSET_CAPTURE)) {
            return false;
        }
        $lines = implode('', array_map(fn ($flag) => $match[1][0].$match[2][0].$flag.$match[2][0]."\n", self::FLAGS));
        SaveProxyConfiguration::run($server, substr_replace($configuration, $lines, $match[0][1], 0), 'Runtime metrics on');

        return true;
    }

    /** Prometheus metrics on (Coolify's flags, or the user's own on another entry point). */
    public static function isOn(?string $configuration): bool
    {
        return (bool) preg_match('/--metrics\.prometheus(?:=true)?[\'"]?\s*$|--metrics\.prometheus\.(?!.*=false)/mi', (string) $configuration);
    }
}
