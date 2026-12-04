<?php

namespace App\Support;

use App\Models\ProxyConfigVersion;
use App\Models\Server;
use Illuminate\Support\Facades\Cache;

/**
 * The configuration files of a server's proxy: docker-compose.yml and every file in dynamic/ (path relative to the proxy
 * folder → content), read over SSH. acme.json and the backups are not configuration (and hold private keys): left out.
 */
final class ProxyConfigFiles
{
    public const MAX_FILE_BYTES = 256 * 1024;

    /** Dynamic files read at most, and the bytes of all files together (the rest is left out). */
    public const MAX_FILES = 100;

    public const MAX_TOTAL_BYTES = 5 * 1024 * 1024;

    private const MARK = '__COOLIFY_PROXY_CONFIG_FILE__';

    /** Files that Coolify writes itself: a rollback never deletes them. */
    public const MANAGED = ['dynamic/coolify-global.yaml', 'dynamic/coolify-routes.yaml', 'dynamic/coolify.yaml', 'dynamic/default_redirect_503.yaml', 'dynamic/default_redirect_404.yaml', 'dynamic/Caddyfile', 'dynamic/coolify.caddy', 'dynamic/default_redirect_503.caddy', 'dynamic/default_redirect_404.caddy'];

    /** @return ?array<string, string> null: not read */
    public static function read(Server $server): ?array
    {
        $path = escapeshellarg(rtrim($server->proxyPath(), '/'));
        $max = self::MAX_FILE_BYTES;
        $files = self::MAX_FILES + 1;
        $script = "cd {$path} 2>/dev/null || exit 0; n=0; for f in docker-compose.yml dynamic/*; do [ -f \"\$f\" ] || continue; n=\$((n+1)); [ \$n -gt {$files} ] && break; echo \"".self::MARK." \$f\"; head -c {$max} \"\$f\" | base64 | tr -d '\\n'; echo; done";
        try {
            $output = instant_remote_process(['sh -c '.escapeshellarg($script)], $server, false);
        } catch (\Throwable) {
            return null;
        }

        return self::parse((string) $output);
    }

    /**
     * The files now (kept for 30 seconds). A difference to the newest version becomes a version of its own.
     *
     * @return ?array<string, string>
     */
    public static function current(Server $server): ?array
    {
        return Cache::remember(self::cacheKey($server), 30, function () use ($server) {
            $files = self::read($server);
            if ($files !== null && $files !== []) {
                self::record($server, 'Changed on the server, not by Coolify', $files, 'Outside Coolify');
            }

            return $files;
        });
    }

    public static function forget(Server $server): void
    {
        Cache::forget(self::cacheKey($server));
    }

    private static function cacheKey(Server $server): string
    {
        return "server:{$server->id}:proxy-config-files";
    }

    /** @return ?array<string, string> */
    public static function parse(string $output): ?array
    {
        if (! str_contains($output, self::MARK)) {
            return null;
        }
        $files = [];
        $total = 0;
        foreach (explode(self::MARK.' ', $output) as $chunk) {
            [$name, $body] = array_pad(explode("\n", $chunk, 2), 2, '');
            $name = trim($name);
            if ($name === '' || str_contains($name, '..')) {
                continue;
            }
            $content = base64_decode(trim($body), true);
            if ($content !== false && $total + strlen($content) <= self::MAX_TOTAL_BYTES) {
                $files[$name] = $content;
                $total += strlen($content);
            }
        }
        ksort($files);

        return $files;
    }

    /**
     * Saves the files as a new version when they differ from the newest one. Never throws: a version is a record, the
     * change itself is done.
     *
     * @param  ?array<string, string>  $files  null: read them now
     */
    public static function record(Server $server, string $summary, ?array $files = null, ?string $by = null): ?ProxyConfigVersion
    {
        try {
            $files ??= self::read($server);
            if ($files === null || $files === []) {
                return null;
            }
            $latest = ProxyConfigVersion::query()->where('server_id', $server->id)->orderByDesc('number')->first();
            $before = $latest?->files ?? [];
            if ($latest && $before == $files) {
                return null;
            }
            $changed = collect(array_keys($files + $before))->filter(fn ($path) => ($files[$path] ?? null) !== ($before[$path] ?? null))->sort()->values()->all();
            $user = auth()->user();
            $version = ProxyConfigVersion::create([
                'server_id' => $server->id,
                'number' => ($latest?->number ?? 0) + 1,
                'summary' => $latest ? $summary : 'The configuration as Coolify first saw it',
                'files' => $files,
                'changed' => $latest ? $changed : [],
                'user_id' => $by === null ? $user?->id : null,
                // The first version is what Coolify found, not a change from outside.
                'by' => $latest ? ($by ?? $user?->name ?? 'Coolify') : 'Coolify',
            ]);
            ProxyConfigVersion::query()->where('server_id', $server->id)->where('number', '<=', $version->number - ProxyConfigVersion::KEEP)->delete();

            return $version;
        } catch (\Throwable) {
            return null;
        }
    }

    /** A unified patch (for x-ui.diff) of the files that differ between two sets. */
    public static function patch(array $before, array $after): string
    {
        $out = [];
        foreach (collect(array_keys($before + $after))->sort() as $path) {
            $old = $before[$path] ?? null;
            $new = $after[$path] ?? null;
            if ($old === $new) {
                continue;
            }
            $out[] = 'diff --git a/'.$path.' b/'.$path;
            $out[] = $old === null ? '--- /dev/null' : '--- a/'.$path;
            $out[] = $new === null ? '+++ /dev/null' : '+++ b/'.$path;
            foreach (self::hunks(self::lines($old), self::lines($new)) as $line) {
                $out[] = $line;
            }
        }

        return implode("\n", $out);
    }

    private static function lines(?string $text): array
    {
        return $text === null || $text === '' ? [] : preg_split('/\R/', rtrim($text, "\r\n"));
    }

    /** Hunks with 3 lines of context, from a longest-common-subsequence line diff. */
    private static function hunks(array $a, array $b): array
    {
        $n = count($a);
        $m = count($b);
        if ($n * $m > 4_000_000) {
            $ops = array_merge(array_map(fn ($l) => ['-', $l], $a), array_map(fn ($l) => ['+', $l], $b));
        } else {
            $lcs = array_fill(0, $n + 1, array_fill(0, $m + 1, 0));
            for ($i = $n - 1; $i >= 0; $i--) {
                for ($j = $m - 1; $j >= 0; $j--) {
                    $lcs[$i][$j] = $a[$i] === $b[$j] ? $lcs[$i + 1][$j + 1] + 1 : max($lcs[$i + 1][$j], $lcs[$i][$j + 1]);
                }
            }
            $ops = [];
            [$i, $j] = [0, 0];
            while ($i < $n || $j < $m) {
                if ($i < $n && $j < $m && $a[$i] === $b[$j]) {
                    $ops[] = [' ', $a[$i]];
                    $i++;
                    $j++;
                } elseif ($i < $n && ($j >= $m || $lcs[$i + 1][$j] >= $lcs[$i][$j + 1])) {
                    // Removed lines before added ones, as diff -u.
                    $ops[] = ['-', $a[$i++]];
                } else {
                    $ops[] = ['+', $b[$j++]];
                }
            }
        }

        // Group the changes with 3 lines of context into hunks.
        $out = [];
        $count = count($ops);
        $k = 0;
        $oldLine = $newLine = 1;
        while ($k < $count) {
            if ($ops[$k][0] === ' ') {
                $oldLine++;
                $newLine++;
                $k++;

                continue;
            }
            $start = max(0, $k - 3);
            $end = $k;
            $gap = 0;
            while ($end < $count && $gap <= 6) {
                $gap = $ops[$end][0] === ' ' ? $gap + 1 : 0;
                $end++;
            }
            $end = min($count, $end - max(0, $gap - 3));
            $back = $k - $start;
            $hunkOld = $oldLine - $back;
            $hunkNew = $newLine - $back;
            $body = [];
            $oldCount = $newCount = 0;
            for ($x = $start; $x < $end; $x++) {
                [$op, $text] = $ops[$x];
                $body[] = $op.$text;
                $oldCount += $op !== '+' ? 1 : 0;
                $newCount += $op !== '-' ? 1 : 0;
            }
            $out[] = '@@ -'.($oldCount ? $hunkOld : max(0, $hunkOld - 1)).','.$oldCount.' +'.($newCount ? $hunkNew : max(0, $hunkNew - 1)).','.$newCount.' @@';
            array_push($out, ...$body);
            for ($x = $k; $x < $end; $x++) {
                $oldLine += $ops[$x][0] !== '+' ? 1 : 0;
                $newLine += $ops[$x][0] !== '-' ? 1 : 0;
            }
            $k = $end;
        }

        return $out;
    }
}
