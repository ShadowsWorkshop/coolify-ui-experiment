<?php

namespace App\Support;

use App\Models\DockerCleanupExecution;
use App\Models\Server;
use App\Models\ServerHostScan;
use App\Services\ImageScan\VulnerabilityMarkers;
use Illuminate\Support\Facades\Cache;

/**
 * What needs attention on one server, and its overall state. The status badge in the header of the server pages and
 * the "Needs attention" block of the server Overview use this one list, so their numbers agree. It reads only stored
 * state and caches: no command runs on the server.
 *
 * The server cards and tables (ReadsServerUsage::serverBadge()) use a short subset of it (proxy and Sentinel), as they
 * show many servers at once.
 */
final class ServerHealth
{
    /**
     * @param  list<array{key: string, tone: 'error'|'warning'|'info', icon: string, title: string, reason: string, href: ?string, link: ?string}>  $items
     * @param  array{total: int, running: int, unhealthy: int, starting: int, stopped: int, update_now: int}  $resources
     * @param  list<array{key: string, tone: 'error'|'warning'|'info', icon: string, title: string, reason: string, href: ?string, link: ?string, ignored: array{at: ?string, by: ?string}}>  $ignored  items a user ignored (server setting ignored_attention); they do not count
     */
    private function __construct(
        public readonly Server $server,
        public readonly array $items,
        public readonly array $resources,
        public readonly bool $needsSetup,
        public readonly ?DockerCleanupExecution $latestCleanup,
        public readonly array $ignored = [],
    ) {}

    /**
     * @param  ?string  $proxyStatus  the proxy status the page shows (the server navbar keeps a live copy); default: the stored one
     */
    public static function for(Server $server, ?string $proxyStatus = null): self
    {
        $settings = $server->settings;
        $route = ['server_uuid' => $server->uuid];
        $functional = (bool) $server->isFunctional();
        $canSeeSecurity = (bool) auth()->user()?->can('viewSecurity', $server);
        $resources = self::resourceSummary($server);
        $items = [];
        $add = function (string $key, string $tone, string $icon, string $title, string $reason, ?string $href, ?string $link) use (&$items): void {
            $items[] = compact('key', 'tone', 'icon', 'title', 'reason', 'href', 'link');
        };

        $general = route('server.general', $route);
        $needsSetup = self::neverValidated($server);

        // The connection. A server that Coolify cannot reach makes the other checks meaningless.
        if ($server->isTransferredAway()) {
            $add('transferred', 'error', 'alert-circle', 'Server moved to another instance', 'Coolify does not connect: '.$server->disabledCause().'. The other instance manages it now.', $general, 'Open General');
        } elseif ($settings->force_disabled) {
            $add('disabled', 'error', 'alert-circle', 'Server disabled', 'Coolify does not connect: '.$server->disabledCause().'.', $general, 'Open General');
        } elseif (! $functional && ! $needsSetup) {
            $reason = ! $settings->is_reachable
                ? 'Coolify cannot connect over SSH. Check the address, the SSH key and the firewall, then validate the connection.'
                : 'Coolify connects, but the server is not ready for Docker. Validate the connection again.';
            $add('unreachable', 'error', 'alert-circle', $settings->is_reachable ? 'Server not ready' : 'Server unreachable', $reason, route('server.connection', $route), 'Open Connection');
        }

        if (filled($settings->ssh_host_key_pending)) {
            $add('host-key', 'error', 'keys', 'SSH host key changed', 'The server sent a host key that Coolify does not trust. Coolify does not connect until you check it.',
                $canSeeSecurity ? route('server.connection', $route).'#server-host-key-section' : null, 'Check host key');
        }

        if ($functional) {
            if ($server->proxySet()) {
                $proxyStatus ??= $server->proxy->status ?? 'unknown';
                $proxyHref = route('server.proxy', $route);
                if ($proxyStatus !== 'running') {
                    $add('proxy-down', 'error', 'network', 'Proxy is not running', 'Status: '.str($proxyStatus ?: 'unknown')->headline().'. The domains of the resources on this server do not answer.', $proxyHref, 'Open Proxy');
                } elseif ($server->hasPendingProxyConfiguration()) {
                    $add('proxy-restart', 'warning', 'network', 'Proxy needs a restart', 'Saved proxy changes apply only after a restart.', $proxyHref, 'Open Proxy');
                }
                if ($server->hasCurrentTraefikOutdatedInfo()) {
                    $latest = data_get($server->traefik_outdated_info, 'upgrade_target') ?? data_get($server->traefik_outdated_info, 'latest');
                    $add('proxy-update', 'info', 'server-update', 'Proxy update available', 'Traefik '.ltrim((string) $server->detected_traefik_version, 'v').($latest ? ' can update to '.ltrim((string) $latest, 'v') : ' has a newer version').'.', $proxyHref, 'Open Proxy');
                }
            }

            // As the Sentinel row of the status menu: only for users who may open the Sentinel page.
            if ($server->isSentinelEnabled() && $server->sentinelStatus() === 'out_of_sync' && auth()->user()?->can('viewSentinel', $server)) {
                $add('sentinel', 'warning', 'shield-star', 'Sentinel out of sync', $server->sentinelPushProblem() ?: 'No report from Sentinel recently, so metrics and container states can be old.',
                    route('server.sentinel', $route), 'Open Sentinel');
            }

            $resourcesHref = route('server.resources', $route);
            if ($resources['stopped'] > 0) {
                $add('resources-stopped', 'info', 'projects', $resources['stopped'].' of '.$resources['total'].' resources are not running', 'Stopped on purpose? Then nothing to do. Else start or redeploy them.', $resourcesHref, 'Open Resources');
            }
            if ($resources['unhealthy'] > 0) {
                $add('resources-unhealthy', 'warning', 'projects', $resources['unhealthy'].' '.str('resource')->plural($resources['unhealthy']).' '.($resources['unhealthy'] === 1 ? 'is' : 'are').' unhealthy', 'Running, but a health check fails or some containers are down.', $resourcesHref, 'Open Resources');
            }

            $disk = self::diskUsage($server);
            $threshold = (int) ($settings->server_disk_usage_notification_threshold ?? 80);
            if ($disk !== null && $disk >= $threshold) {
                $add('disk', 'warning', 'storages', 'Disk is '.round($disk).'% full', 'Above the alert threshold of '.$threshold.'%. A Docker cleanup can free space.', route('server.docker-cleanup', $route), 'Open Docker Cleanup');
            }
        }

        $cleanup = self::latestCleanup($server);
        if ($cleanup?->status === 'failed') {
            $add('cleanup', 'warning', 'broom', 'Last Docker cleanup failed', str((string) $cleanup->message)->limit(160)->value() ?: 'See the cleanup log.', route('server.docker-cleanup', $route), 'Open Docker Cleanup');
        }

        if ($canSeeSecurity) {
            $patch = $settings->patchStatus();
            if ($patch !== null && $patch['error'] !== null) {
                $add('patch-check', 'warning', 'refresh', 'Patch check failed', str($patch['error'])->limit(160)->value(), route('server.security.patches', $route), 'Open Updates');
            } elseif ($patch !== null && $patch['security'] > 0) {
                $add('patches', 'info', 'refresh', $patch['security'].' security '.str('update')->plural($patch['security']).' waiting', 'Found '.$patch['checked_at']->diffForHumans().'.'.($patch['reboot_required'] ? ' A reboot is also required.' : ''), route('server.security.patches', $route), 'Open Updates');
            } elseif ($patch !== null && $patch['reboot_required']) {
                $add('reboot', 'warning', 'refresh', 'Reboot required', 'Installed updates apply after a reboot.', route('server.security.patches', $route), 'Open Updates');
            }

            $vulnerabilitiesHref = route('server.security.vulnerabilities', $route);
            $hostScan = ServerHostScan::query()->where('server_id', $server->id)->first(['id', 'server_id', 'error_code', 'error_context', 'summary', 'scanned_at']);
            if ($hostScan?->error_code !== null) {
                $add('host-scan', 'warning', 'shield-alert', 'Host scan failed', $hostScan->error_code->message($hostScan->error_context ?? []), $vulnerabilitiesHref, 'Open Vulnerabilities');
            } elseif (($critical = (int) data_get($hostScan?->summary, 'critical', 0)) > 0) {
                $add('host-critical', 'error', 'shield-alert', $critical.' critical '.str('vulnerability')->plural($critical).' in host packages', 'From the last host scan.', $vulnerabilitiesHref, 'Open Vulnerabilities');
            }

            if ($resources['update_now'] > 0) {
                $add('images', 'info', 'shield-alert', $resources['update_now'].' '.str('resource')->plural($resources['update_now']).' should update '.($resources['update_now'] === 1 ? 'its image' : 'their images'), 'The image scan found vulnerabilities with a fix.', $vulnerabilitiesHref, 'Open Vulnerabilities');
            }
        }

        // Most urgent first: error (blocking), warning (needs work), info (optional or maybe on purpose).
        $rank = ['error' => 0, 'warning' => 1, 'info' => 2];
        usort($items, fn (array $a, array $b): int => $rank[$a['tone']] <=> $rank[$b['tone']]);

        // Items a user ignored move to their own list and do not count in the badge.
        $ignoredKeys = (array) ($settings->ignored_attention ?? []);
        $ignored = [];
        foreach ($items as $index => $item) {
            if (isset($ignoredKeys[$item['key']])) {
                $ignored[] = [...$item, 'ignored' => (array) $ignoredKeys[$item['key']]];
                unset($items[$index]);
            }
        }

        return new self($server, array_values($items), $resources, $needsSetup, $cleanup, $ignored);
    }

    /**
     * transferred, disabled, setup (never validated), unreachable, attention or healthy.
     */
    public function state(): string
    {
        $settings = $this->server->settings;

        return match (true) {
            $this->server->isTransferredAway() => 'transferred',
            (bool) $settings->force_disabled => 'disabled',
            $this->needsSetup => 'setup',
            ! $this->server->isFunctional() => 'unreachable',
            $this->items !== [] => 'attention',
            default => 'healthy',
        };
    }

    public function label(): string
    {
        return match ($this->state()) {
            'transferred' => 'Transferred',
            'disabled' => 'Disabled',
            'setup' => 'Not validated',
            'unreachable' => 'Unreachable',
            'attention' => 'Needs attention · '.count($this->items),
            default => 'Healthy',
        };
    }

    /**
     * @return 'success'|'warning'|'error'|'neutral'
     */
    public function tone(): string
    {
        return match ($this->state()) {
            'transferred' => 'neutral',
            'disabled', 'unreachable' => 'error',
            'setup', 'attention' => 'warning',
            default => 'success',
        };
    }

    /**
     * A server that was never validated: it is not functional and Coolify never read its Docker version.
     */
    public static function neverValidated(Server $server): bool
    {
        $settings = $server->settings;

        return ! $server->isTransferredAway()
            && ! $settings->force_disabled
            && ! $settings->is_usable
            && blank($settings->docker_version)
            && blank($server->server_metadata);
    }

    /**
     * Counts of the resources on this server by state, from their stored status (as the Resources page lists them),
     * and how many have an "Update now" image scan marker. Cached for 15 seconds: the header badge polls.
     *
     * @return array{total: int, running: int, unhealthy: int, starting: int, stopped: int, update_now: int}
     */
    public static function resourceSummary(Server $server): array
    {
        return Cache::remember("server-health-resources:{$server->id}", 15, function () use ($server): array {
            $resources = $server->definedResources();
            $states = $resources->map(fn ($resource): string => self::resourceState((string) data_get($resource, 'status')))->countBy();
            try {
                $updateNow = collect(VulnerabilityMarkers::for($resources))->where('status', 'update_now')->count();
            } catch (\Throwable) {
                $updateNow = 0;
            }

            return [
                'total' => $resources->count(),
                'running' => $states['running'] ?? 0,
                'unhealthy' => $states['unhealthy'] ?? 0,
                'starting' => $states['starting'] ?? 0,
                'stopped' => $states['stopped'] ?? 0,
                'update_now' => $updateNow,
            ];
        });
    }

    /**
     * running, unhealthy (a failing health check or a degraded service), starting or stopped (exited and every other
     * state) for a stored resource status such as "running:healthy" or "exited:unhealthy".
     */
    public static function resourceState(string $status): string
    {
        [$state, $health] = array_pad(explode(':', strtolower(trim($status))), 2, null);

        return match (true) {
            str_starts_with($state, 'running') => $health === 'unhealthy' ? 'unhealthy' : 'running',
            str_starts_with($state, 'degraded') => 'unhealthy',
            str_starts_with($state, 'starting'), str_starts_with($state, 'restarting') => 'starting',
            default => 'stopped',
        };
    }

    /**
     * The latest root disk usage in percent that Coolify already has: the last high value of a Sentinel push (kept
     * while it is above the threshold), else the cached usage of the gauges. Null when neither is there.
     */
    public static function diskUsage(Server $server): ?float
    {
        $high = Cache::get('storage-check:'.$server->id);
        if (is_numeric($high)) {
            return (float) $high;
        }
        $disk = data_get(Cache::get("server-canvas-usage:{$server->id}"), 'disk');

        return is_numeric($disk) ? (float) $disk : null;
    }

    public static function latestCleanup(Server $server): ?DockerCleanupExecution
    {
        return DockerCleanupExecution::query()
            ->where('server_id', $server->id)
            ->latest('id')
            ->first(['id', 'server_id', 'status', 'message', 'created_at', 'finished_at']);
    }
}
