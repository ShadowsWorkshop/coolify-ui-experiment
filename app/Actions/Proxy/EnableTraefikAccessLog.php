<?php

namespace App\Actions\Proxy;

use App\Models\Server;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Turns on Traefik's access log in JSON (`--accesslog=true`, `--accesslog.format=json`, to the container output) in the
 * saved proxy configuration. JSON has the host that each request asked for (RequestHost), the app's own time and the
 * sizes; the Common Log Format has none of these. The proxy needs a restart to use it. Returns false when the
 * configuration has it already or has no Traefik command list.
 */
class EnableTraefikAccessLog
{
    use AsAction;

    public function handle(Server $server): bool
    {
        $configuration = (string) GetProxyConfiguration::run($server);
        if (self::isJson($configuration)) {
            return false;
        }
        // An explicit Common Log Format becomes JSON in place.
        $changed = preg_replace('/--accesslog\.format=common/i', '--accesslog.format=json', $configuration, -1, $replaced);
        if ($replaced === 0) {
            // Add the flags as siblings of the first command flag, with its indent and quotes, so the file keeps its form.
            if (! preg_match('/^(\s*-\s*)([\'"]?)--(?:entrypoints|providers|api|ping)[.=][^\n]*$/mi', $configuration, $match, PREG_OFFSET_CAPTURE)) {
                return false;
            }
            $flags = self::isOn($configuration) ? ['--accesslog.format=json'] : ['--accesslog=true', '--accesslog.format=json'];
            $lines = implode('', array_map(fn ($flag) => $match[1][0].$match[2][0].$flag.$match[2][0]."\n", $flags));
            $changed = substr_replace($configuration, $lines, $match[0][1], 0);
        }
        SaveProxyConfiguration::run($server, $changed, 'Access log in JSON');

        return true;
    }

    public static function isOn(?string $configuration): bool
    {
        return (bool) preg_match('/--accesslog(?:=true)?[\'"]?\s*$|--accesslog\.(?!.*=false)/mi', (string) $configuration);
    }

    public static function isJson(?string $configuration): bool
    {
        return self::isOn($configuration) && (bool) preg_match('/--accesslog\.format=json/i', (string) $configuration);
    }
}
