<?php

namespace App\Actions\Proxy;

use App\Models\Server;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Asks each address from inside the proxy container (so the name of a container works too) and returns the ones that
 * do not answer. A URL gets an HTTP request; host:port (a TCP route) a connection. An HTTP error such as 401 or 404 is an answer. Returns nothing when the check itself cannot run (no
 * proxy container, no connection).
 */
class CheckTraefikTargets
{
    use AsAction;

    /**
     * @param  list<string>  $targets  URLs, or host:port
     * @return list<string>
     */
    public function handle(Server $server, array $targets): array
    {
        $down = [];
        foreach ($targets as $target) {
            // host:port (a TCP route): a connection is enough. A URL: an HTTP request.
            $stream = preg_match('/^([A-Za-z0-9._-]+):(\d{1,5})$/', $target, $parts) === 1;
            $command = $stream
                ? 'docker exec coolify-proxy nc -z -w 4 '.escapeshellarg($parts[1]).' '.escapeshellarg($parts[2])
                : 'docker exec coolify-proxy wget -q -T 4 --no-check-certificate -O /dev/null '.escapeshellarg($target);
            try {
                $output = (string) instant_remote_process([$command.' 2>&1; echo "exit:$?"'], $server, false);
            } catch (\Throwable) {
                return [];
            }
            if (! preg_match('/exit:(\d+)/', $output, $match) || str_contains($output, 'No such container') || str_contains($output, 'is not running')) {
                return [];
            }
            if ($match[1] !== '0' && ! str_contains($output, 'server returned error')) {
                $down[] = $target;
            }
        }

        return $down;
    }
}
