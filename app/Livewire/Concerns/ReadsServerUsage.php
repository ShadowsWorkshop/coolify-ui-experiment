<?php

namespace App\Livewire\Concerns;

use App\Enums\ApplicationDeploymentStatus;
use App\Models\ApplicationDeploymentQueue;
use App\Models\Server;
use App\Services\ServerCanvas;
use Livewire\Attributes\Renderless;

/**
 * Latest usage of a server for the rings on server cards, the gauges of the server page and the rows of the
 * server tables. The values come from Sentinel through ServerCanvas::usage(), which caches them for 30 seconds.
 */
trait ReadsServerUsage
{
    /**
     * Renderless: it only returns data, so the page is not rendered again (and form edits stay).
     *
     * @return array{state: 'ok'|'off'|'empty'|'unreachable'|'unusable'|'disabled', cpu: ?float, memory: ?float, disk: ?float, load: ?float, rx: ?float, tx: ?float}
     */
    #[Renderless]
    public function serverUsage(string $uuid): array
    {
        return $this->usageOf($this->usageServer($uuid));
    }

    /**
     * serverUsage(), the network throughput (bytes per second) and the deployments that build on or wait for the
     * server (as Coolify counts them for the Concurrent builds and queue limits), for the Resource usage section.
     *
     * @return array{state: 'ok'|'off'|'empty'|'unreachable'|'unusable'|'disabled', cpu: ?float, memory: ?float, disk: ?float, load: ?float, rx: ?float, tx: ?float, network: ?float, deployments: ?array{building: int, queued: int}}
     */
    #[Renderless]
    public function serverResources(string $uuid): array
    {
        $usage = $this->serverUsage($uuid);

        if ($usage['state'] !== 'ok') {
            return $usage + ['network' => null, 'deployments' => null];
        }

        $server = Server::ownedByCurrentTeam()->where('uuid', $uuid)->firstOrFail();

        return $usage + [
            'network' => app(ServerCanvas::class)->network($server),
            'deployments' => [
                'building' => active_builds_on_server($server->id),
                'queued' => ApplicationDeploymentQueue::where('server_id', $server->id)->where('status', ApplicationDeploymentStatus::QUEUED->value)->count(),
            ],
        ];
    }

    /**
     * serverUsage() and the running / total containers of the last Sentinel push, for a row of the server tables.
     *
     * @return array{state: 'ok'|'off'|'empty'|'unreachable'|'unusable'|'disabled', cpu: ?float, memory: ?float, disk: ?float, load: ?float, rx: ?float, tx: ?float, containers: ?array{running: int, total: int}}
     */
    #[Renderless]
    public function serverStats(string $uuid): array
    {
        $server = $this->usageServer($uuid);

        return $this->usageOf($server) + ['containers' => ServerCanvas::containerCounts($server)];
    }

    /**
     * Facts of a server table row that do not change while the page is open: the operating system and the
     * architecture (server details), and the saved patch check (only for users who may see the security pages).
     *
     * @return array{description: ?string, badge: array{state: string, label: string, tone: string, note: ?string}, iconUrl: ?string, os: ?string, arch: ?string, patchStatus: ?array{failed: bool, updates: int, security: int, rebootRequired: bool}, patchesHref: string, patchCheckedAt: ?string}
     */
    public function serverTableFacts(Server $server): array
    {
        $meta = $server->server_metadata ?? [];
        $patch = auth()->user()?->can('viewSecurity', $server) ? $server->settings->patchStatus() : null;
        $ok = $patch !== null && $patch['error'] === null;

        return [
            'description' => $server->description,
            // Status badge after the name and its note, a visible line with the cause or the reason (server cards, components/server-table/cells).
            'badge' => self::serverBadge($server),
            'iconUrl' => $server->icon_path ? server_icon_url($server) : null,
            'os' => $meta['os'] ?? null,
            'arch' => $meta['arch'] ?? null,
            'patchStatus' => $patch === null ? null : [
                'failed' => ! $ok,
                'updates' => $ok ? $patch['updates'] : 0,
                'security' => $ok ? $patch['security'] : 0,
                'rebootRequired' => $ok && $patch['reboot_required'],
            ],
            'patchesHref' => route('server.security.patches', ['server_uuid' => $server->uuid]),
            'patchCheckedAt' => $patch === null ? null : 'Patches checked '.$patch['checked_at']->diffForHumans(),
        ];
    }

    /**
     * The one status of a server in the server cards, tables and summaries: the badge label and tone, and
     * the note, a short line with the cause or the reason (null for Online, Unreachable and Unknown). An
     * online server whose proxy or Sentinel needs work is "Issue" (amber; a short word, so the name keeps
     * its room) with the reason, not "Online".
     *
     * @return array{state: 'online'|'attention'|'unreachable'|'unknown'|'disabled'|'transferred', label: string, tone: 'success'|'warning'|'error'|'neutral', note: ?string}
     */
    public static function serverBadge(Server $server): array
    {
        $settings = $server->settings;
        if ($server->isTransferredAway()) {
            return ['state' => 'transferred', 'label' => 'Transferred', 'tone' => 'neutral', 'note' => 'Coolify does not connect: '.$server->disabledCause()];
        }
        if ($settings->force_disabled) {
            return ['state' => 'disabled', 'label' => 'Disabled', 'tone' => 'error', 'note' => 'Coolify does not connect: '.$server->disabledCause()];
        }
        if (! $settings->is_reachable) {
            return ['state' => 'unreachable', 'label' => 'Unreachable', 'tone' => 'error', 'note' => null];
        }
        if (! $settings->is_usable) {
            return ['state' => 'unknown', 'label' => 'Unknown', 'tone' => 'neutral', 'note' => null];
        }

        $proxySet = $server->proxySet();
        $reasons = array_filter([
            $proxySet && $server->proxy->status !== 'running' ? 'Proxy not running' : null,
            $proxySet && $server->hasCurrentTraefikOutdatedInfo() ? 'Proxy update available' : null,
            $server->isSentinelEnabled() && $server->sentinelStatus() === 'out_of_sync' ? 'Sentinel out of sync' : null,
        ]);

        return $reasons === []
            ? ['state' => 'online', 'label' => 'Online', 'tone' => 'success', 'note' => null]
            : ['state' => 'attention', 'label' => 'Issue', 'tone' => 'warning', 'note' => implode(' · ', $reasons)];
    }

    /**
     * "2 unreachable, 1 disabled, 5 with issues" for the servers that are not Online, so that each number
     * matches the badges on the page; '' when all are Online. The same text as serverStatusSummary() in
     * resources/js/server-usage.js (the /servers list counts in the browser, after the search).
     *
     * @param  iterable<array{state: string}>  $badges  serverBadge() results
     */
    public static function serverStatusSummary(iterable $badges): string
    {
        $counts = collect($badges)->countBy('state');
        $parts = [];
        foreach (['unreachable' => 'unreachable', 'disabled' => 'disabled', 'attention' => 'with issues', 'unknown' => 'unknown', 'transferred' => 'transferred'] as $state => $words) {
            $count = $counts[$state] ?? 0;
            if ($count > 0) {
                $parts[] = $count.' '.($state === 'attention' && $count === 1 ? 'with an issue' : $words);
            }
        }

        return implode(', ', $parts);
    }

    private function usageServer(string $uuid): Server
    {
        $server = Server::ownedByCurrentTeam()->where('uuid', $uuid)->with('settings')->firstOrFail();
        $this->authorize('view', $server);

        return $server;
    }

    /**
     * @return array{state: 'ok'|'off'|'empty'|'unreachable'|'unusable'|'disabled', cpu: ?float, memory: ?float, disk: ?float, load: ?float, rx: ?float, tx: ?float}
     */
    private function usageOf(Server $server): array
    {
        $empty = ['cpu' => null, 'memory' => null, 'disk' => null, 'load' => null, 'rx' => null, 'tx' => null];

        // No value can come: say why (the cards and rows show one reason instead of a "—" per value).
        if ($server->settings->force_disabled || $server->isTransferredAway()) {
            return ['state' => 'disabled'] + $empty;
        }

        if (! $server->isFunctional()) {
            return ['state' => $server->settings->is_reachable ? 'unusable' : 'unreachable'] + $empty;
        }

        if (! $server->isMetricsEnabled()) {
            return ['state' => 'off'] + $empty;
        }

        $usage = app(ServerCanvas::class)->usage($server) + $empty;

        return ['state' => collect($usage)->filter(fn ($value) => $value !== null)->isEmpty() ? 'empty' : 'ok'] + $usage;
    }
}
