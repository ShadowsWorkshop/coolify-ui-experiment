<?php

namespace App\Livewire\Server;

use App\Livewire\Concerns\ReadsServerUsage;
use App\Models\ApplicationDeploymentQueue;
use App\Models\AuditEvent;
use App\Models\DockerCleanupExecution;
use App\Models\Server;
use App\Models\User;
use App\Support\ServerHealth;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Livewire\Attributes\Renderless;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * The first page of a server (/server/{uuid}): what needs attention (active and ignored), the state of the server,
 * Docker, proxy and Sentinel, the usage gauges and the recent activity. Read-only, except "ignore" of an attention
 * item and the GPU reading (one command, only for a server with a GPU). The settings forms are on the General page.
 */
class Overview extends Component
{
    use AuthorizesRequests;
    use ReadsServerUsage;
    use WithPagination;

    public Server $server;

    /** Rows per page of the Recent activity table (the shared page size menu). */
    public int $perPage = 10;

    public function updatedPerPage(): void
    {
        $this->perPage = max(1, min(100, $this->perPage));
        $this->resetPage();
    }

    public function getListeners(): array
    {
        $teamId = $this->server->team_id ?? auth()->user()->currentTeam()->id;

        return [
            'refreshServerShow' => '$refresh',
            "echo-private:team.{$teamId},ServerValidated" => '$refresh',
        ];
    }

    public function mount(string $server_uuid): void
    {
        $this->server = Server::ownedByCurrentTeam()->whereUuid($server_uuid)->with('settings')->firstOrFail();
        $this->authorize('view', $this->server);
    }

    /**
     * Reads the system facts (OS, kernel, CPU, memory, GPUs) from the server again: one command, only on click.
     */
    public function refreshServerMetadata(): void
    {
        try {
            $this->authorize('update', $this->server);
            if (! $this->server->isFunctional()) {
                $this->dispatch('error', 'Validate the server connection before fetching details.');

                return;
            }

            if ($this->server->gatherServerMetadata()) {
                $this->server->refresh()->load('settings');
                $this->dispatch('success', 'Server details refreshed.');
            } else {
                $this->dispatch('error', 'Could not collect server details. Check the application logs for the remote command output.');
            }
        } catch (\Throwable $e) {
            handleError($e, $this);
        }
    }

    /**
     * Moves an attention item to "Ignored": it no longer counts in the header badge until someone restores it.
     */
    public function ignoreAttention(string $key): void
    {
        $this->authorize('update', $this->server);
        if (! collect(ServerHealth::for($this->server)->items)->contains('key', $key)) {
            return;
        }

        $ignored = (array) ($this->server->settings->ignored_attention ?? []);
        $ignored[$key] = ['at' => now()->toIso8601String(), 'by' => auth()->user()?->name];
        $this->server->settings->update(['ignored_attention' => $ignored]);
        $this->dispatch('refreshServerShow');
    }

    public function restoreAttention(string $key): void
    {
        $this->authorize('update', $this->server);
        $ignored = (array) ($this->server->settings->ignored_attention ?? []);
        unset($ignored[$key]);
        $this->server->settings->update(['ignored_attention' => $ignored ?: null]);
        $this->dispatch('refreshServerShow');
    }

    /**
     * Used and total inodes (files and folders) of the root filesystem, from `df -i /`. Cached for 5 minutes; null
     * when the server is not usable, the command fails or the filesystem has no fixed inode count (btrfs, zfs).
     *
     * @return array{used: int, total: int}|null
     */
    #[Renderless]
    public function inodeUsage(): ?array
    {
        $this->authorize('view', $this->server);
        if (! $this->server->isFunctional()) {
            return null;
        }

        return Cache::remember("server-inodes:{$this->server->id}", 300, function (): ?array {
            try {
                $output = instant_remote_process(["df -iP / | awk 'NR==2{print \$3\" \"\$2}'"], $this->server, false);
            } catch (\Throwable) {
                return null;
            }

            return self::parseUsedTotal((string) $output);
        });
    }

    /**
     * Connection tracking of the kernel (netfilter, used by Docker NAT and the firewall): the tracked connections
     * against the most the table holds (nf_conntrack_max), cached 1 minute. When the table is full, the kernel drops
     * new connections. Null when the server cannot be read or has no conntrack module loaded.
     *
     * @return array{used: int, total: int}|null
     */
    #[Renderless]
    public function conntrackUsage(): ?array
    {
        $this->authorize('view', $this->server);
        if (! $this->server->isFunctional()) {
            return null;
        }

        return Cache::remember("server-conntrack:{$this->server->id}", 60, function (): ?array {
            try {
                $output = instant_remote_process(['cat /proc/sys/net/netfilter/nf_conntrack_count /proc/sys/net/netfilter/nf_conntrack_max 2>/dev/null | tr "\n" " "'], $this->server, false);
            } catch (\Throwable) {
                return null;
            }

            return self::parseUsedTotal((string) $output);
        });
    }

    /**
     * "<used> <total>" (inodes from `df -iP`, the conntrack count and max) as used and total; null for other output or
     * a total of 0 (no fixed inode count).
     *
     * @return array{used: int, total: int}|null
     */
    public static function parseUsedTotal(string $output): ?array
    {
        if (! preg_match('/^(\d+)\s+(\d+)$/', trim($output), $match) || (int) $match[2] === 0) {
            return null;
        }

        return ['used' => (int) $match[1], 'total' => (int) $match[2]];
    }

    /**
     * Live GPU use for the GPU line of the Resource usage chart: one nvidia-smi command, cached 30 s. Null when the
     * server has no GPU or the command fails. Sentinel has no GPU history, so each new reading is also kept for one
     * hour (usageHistory() draws them).
     *
     * @return array{util: float, used_mb: float, total_mb: float, count: int}|null
     */
    #[Renderless]
    public function gpuUsage(): ?array
    {
        $this->authorize('view', $this->server);
        if (empty($this->server->detectedGpus()) || ! $this->server->isFunctional()) {
            return null;
        }

        return Cache::remember("server-gpu-usage:{$this->server->id}", 30, function (): ?array {
            try {
                $output = instant_remote_process(['nvidia-smi --query-gpu=utilization.gpu,memory.used,memory.total --format=csv,noheader,nounits'], $this->server, false);
            } catch (\Throwable) {
                return null;
            }
            $rows = collect(preg_split('/\R/', trim((string) $output)))
                ->filter(fn (string $line): bool => substr_count($line, ',') === 2)
                ->map(fn (string $line): array => array_map(fn (string $value): float => (float) trim($value), explode(',', $line)));

            if ($rows->isEmpty()) {
                return null;
            }
            $usage = [
                'util' => round($rows->avg(0), 1),
                'used_mb' => $rows->sum(1),
                'total_mb' => $rows->sum(2),
                'count' => $rows->count(),
            ];
            $this->keepGpuSample($usage['util']);

            return $usage;
        });
    }

    /**
     * Adds a GPU reading to the GPU history of the server (the last hour, [timestampMs, percent] pairs).
     */
    private function keepGpuSample(float $util): void
    {
        $key = "server-gpu-history:{$this->server->id}";
        $since = now()->subHour()->getTimestampMs();
        $samples = array_values(array_filter((array) Cache::get($key, []), fn ($sample): bool => is_array($sample) && $sample[0] >= $since));
        $samples[] = [now()->getTimestampMs(), $util];
        Cache::put($key, $samples, now()->addHour());
    }

    /**
     * The last events of this server, newest first: deployments, Docker cleanups and server audit events. Each row
     * has When, Who, What, Trigger (Automated / Manual), From (Dashboard, API, MCP, Webhook, Schedule, System) and
     * the details shown when the row opens.
     *
     * @return Collection<int, array{key: string, at: ?Carbon, who: string, what: string, summary: string, failed: bool, trigger: string, from: string, changes: list<array{field: string, old: string, new: string, diff: ?list<array{0: string, 1: string}>}>, snippet: ?list<array{0: string, 1: string}>, disk: ?array{before: int, after: int}, facts: list<array{0: string, 1: string}>, href: ?string, link: ?string}>
     */
    private function activity(int $page): Collection
    {
        $route = ['server_uuid' => $this->server->uuid];
        // The newest rows of each source up to the end of this page; merged, sorted, then cut to the page.
        $limit = $page * $this->perPage;
        $sources = ['ui' => 'Dashboard', 'api' => 'API', 'mcp' => 'MCP', 'webhook' => 'Webhook', 'scheduler' => 'Schedule', 'system' => 'System'];

        $deployments = ApplicationDeploymentQueue::query()
            ->where('server_id', $this->server->id)
            ->latest('id')
            ->limit($limit)
            ->get(['id', 'application_name', 'status', 'deployment_url', 'pull_request_id', 'commit', 'commit_message', 'is_webhook', 'is_api', 'is_mcp', 'rollback', 'force_rebuild', 'created_at', 'finished_at']);

        $deploymentRows = $deployments->map(function (ApplicationDeploymentQueue $deployment): array {
            $from = match (true) {
                (bool) $deployment->is_webhook => 'Webhook',
                (bool) $deployment->is_mcp => 'MCP',
                (bool) $deployment->is_api => 'API',
                default => 'Dashboard',
            };
            $commit = filled($deployment->commit) && $deployment->commit !== 'HEAD' ? substr((string) $deployment->commit, 0, 7) : null;

            return [
                'key' => 'deployment-'.$deployment->id,
                'at' => $deployment->created_at,
                // The deployment queue does not store the user who started it.
                'who' => $deployment->is_webhook ? 'Git push' : '—',
                'what' => ($deployment->rollback ? 'Rolled back ' : 'Deployed ').($deployment->application_name ?: 'a resource'),
                'summary' => collect([
                    str($deployment->status)->headline()->toString(),
                    $deployment->pull_request_id ? 'PR #'.$deployment->pull_request_id : null,
                    $commit,
                ])->filter()->join(' · '),
                'failed' => in_array($deployment->status, ['failed', 'cancelled-by-user'], true),
                'trigger' => $deployment->is_webhook ? 'Automated' : 'Manual',
                'from' => $from,
                'changes' => [],
                'disk' => null,
                'facts' => array_values(array_filter([
                    $commit ? ['Commit', $commit] : null,
                    filled($deployment->commit_message) ? ['Commit message', Str::limit((string) $deployment->commit_message, 200)] : null,
                    $deployment->pull_request_id ? ['Pull request', '#'.$deployment->pull_request_id] : null,
                    $deployment->force_rebuild ? ['Build', 'Forced rebuild, no cache'] : null,
                    $deployment->finished_at ? ['Duration', $deployment->created_at->diffForHumans($deployment->finished_at, ['syntax' => CarbonInterface::DIFF_ABSOLUTE, 'parts' => 2])] : null,
                ])),
                'href' => $deployment->deployment_url,
                'link' => 'Open deployment',
            ];
        });

        // A manual cleanup leaves a "cleanup started" audit event with the user and its source; a scheduled one does not.
        $manualCleanups = AuditEvent::query()
            ->where('team_id', $this->server->team_id)
            ->where('resource_type', 'server')
            ->where('resource_uuid', $this->server->uuid)
            ->where('action', 'docker_cleanup_started')
            ->latest('id')
            ->limit(20)
            ->get(['actor_id', 'actor_name', 'source', 'created_at']);

        $cleanupRows = DockerCleanupExecution::query()
            ->where('server_id', $this->server->id)
            ->latest('id')
            ->limit($limit)
            ->get(['id', 'status', 'message', 'created_at', 'finished_at'])
            ->map(function (DockerCleanupExecution $cleanup) use ($manualCleanups, $route, $sources): array {
                preg_match('/before:\s*(\d+)%.*after:\s*(\d+)%/i', (string) $cleanup->message, $disk);
                $start = $manualCleanups->first(fn (AuditEvent $event): bool => abs($event->created_at->diffInSeconds($cleanup->created_at)) < 120);

                return [
                    'key' => 'cleanup-'.$cleanup->id,
                    'at' => $cleanup->created_at,
                    'who' => $start?->actor_name ?? 'Coolify',
                    'who_id' => $start?->actor_id,
                    'what' => $cleanup->status === 'failed' ? 'Docker cleanup failed' : 'Docker cleanup',
                    'summary' => $disk ? 'Disk '.$disk[1].'% → '.$disk[2].'%, freed '.max(0, $disk[1] - $disk[2]).'%' : str($cleanup->status)->headline()->toString(),
                    'failed' => $cleanup->status === 'failed',
                    'trigger' => $start ? 'Manual' : 'Automated',
                    'from' => $start ? ($sources[$start->source] ?? Str::headline($start->source)) : 'Schedule',
                    'changes' => [],
                    'disk' => $disk ? ['before' => (int) $disk[1], 'after' => (int) $disk[2]] : null,
                    // The disk bar shows a successful cleanup; the message only adds something when it failed or
                    // has no disk numbers.
                    'facts' => $cleanup->status === 'failed' || (! $disk && filled($cleanup->message))
                        ? [[$cleanup->status === 'failed' ? 'Error' : 'Message', (string) $cleanup->message]]
                        : [],
                    'href' => route('server.docker-cleanup', $route),
                    'link' => 'Open Docker Cleanup',
                ];
            });

        $eventRows = AuditEvent::query()
            ->where('team_id', $this->server->team_id)
            ->where('resource_type', 'server')
            ->where('resource_uuid', $this->server->uuid)
            ->where('action', '!=', 'docker_cleanup_started')
            ->latest('id')
            ->limit($limit)
            ->get(['id', 'event', 'action', 'source', 'actor_id', 'actor_name', 'actor_type', 'metadata', 'changes', 'description', 'created_at'])
            ->map(function (AuditEvent $event) use ($sources): array {
                $changes = collect((array) ($event->changes ?? []))
                    ->map(function ($change, string $field): array {
                        $old = data_get($change, 'old');
                        $new = data_get($change, 'new');
                        // Text with words gets a word diff; short values (numbers, on / off, ids) show old -> new.
                        $isText = (is_string($old) || $old === null) && (is_string($new) || $new === null)
                            && (str_contains((string) $old, ' ') || str_contains((string) $new, ' '));

                        return [
                            'field' => self::fieldLabel($field),
                            'old' => self::valueText($old),
                            'new' => self::valueText($new),
                            'diff' => $isText ? self::wordDiff(Str::limit((string) $old, 2000, ''), Str::limit((string) $new, 2000, '')) : null,
                        ];
                    })
                    ->values()
                    ->all();
                // Some updates store only the names of the changed fields (no old and new values).
                $fields = collect($changes)->pluck('field')
                    ->whenEmpty(fn () => collect((array) data_get($event->metadata, 'changed_fields', []))->map(fn ($field): string => self::fieldLabel((string) $field)))
                    ->unique()->values();
                // The part of the server the event is about, from the event name: ui.server.sentinel.restarted -> Sentinel.
                $parts = explode('.', (string) $event->event);
                $subject = count($parts) > 3 ? Str::headline(implode(' ', array_slice($parts, 2, -1))) : null;
                // "Refresh details" on the Overview saves only the system facts: it is a refresh, not a settings change.
                $refresh = $event->action === 'updated' && $subject === null && $fields->all() === ['system details'];
                $serverName = (string) (data_get($event->metadata, 'server_name') ?? $this->server->name);
                // The default description ("Legacy02 Restarted") repeats the server and the action: no context.
                $genericDescription = trim((string) $event->description) === trim($serverName.' '.Str::headline($event->action));
                // Terminal sessions (events terminal.session.started / ended) are opened from the dashboard terminal.
                $terminal = $event->source === 'terminal' && in_array($event->action, ['started', 'ended'], true);
                $automated = in_array($event->actor_type, ['system', 'scheduler', 'webhook'], true);

                return [
                    'key' => 'event-'.$event->id,
                    'at' => $event->created_at,
                    'who' => $event->actor_name ?: 'Coolify',
                    'who_id' => $event->actor_id,
                    'what' => match (true) {
                        $terminal => 'Terminal session '.$event->action,
                        default => match ($event->action) {
                            'unreachable' => 'Server became unreachable',
                            'reachable' => 'Server reachable again',
                            'updated' => match (true) {
                                $refresh => 'Refreshed system details',
                                $subject !== null => 'Changed '.$subject.($fields->isEmpty() ? ' settings' : ': '.$fields->join(', ')),
                                default => 'Changed '.($fields->isEmpty() ? 'settings' : $fields->join(', ')),
                            },
                            'created' => 'Server added',
                            default => $subject !== null
                                ? $subject.' '.Str::lower(Str::headline($event->action))
                                : Str::headline($event->action),
                        },
                    },
                    'snippet' => count($changes) === 1 && $changes[0]['diff'] ? self::diffSnippet($changes[0]['diff']) : null,
                    'summary' => match (true) {
                        $event->action === 'updated' && count($changes) === 1 => $changes[0]['old'].' → '.$changes[0]['new'],
                        $event->action === 'updated' && count($changes) > 1 => count($changes).' fields',
                        $refresh => 'OS, kernel, CPU, memory and GPUs read again',
                        $event->action === 'updated' => '',
                        // Where the session ran, and why it ended.
                        $terminal => collect([
                            data_get($event->metadata, 'container') ? 'In container '.data_get($event->metadata, 'container') : 'On the host',
                            filled(data_get($event->metadata, 'reason')) ? str(data_get($event->metadata, 'reason'))->ucfirst()->toString() : null,
                        ])->filter()->join(' · '),
                        $genericDescription => '',
                        default => (string) $event->description,
                    },
                    'failed' => $event->action === 'unreachable',
                    'trigger' => $automated ? 'Automated' : 'Manual',
                    'from' => $terminal ? 'Dashboard' : ($sources[$event->source] ?? Str::headline((string) $event->source)),
                    'changes' => $changes,
                    'disk' => null,
                    'facts' => match (true) {
                        $terminal || $changes !== [] => [],
                        $refresh => [['Changed', 'System details: OS, kernel, CPU, memory and GPUs'], ['Server', $serverName]],
                        $event->action === 'updated' => array_values(array_filter([
                            $subject !== null ? ['Part', $subject] : null,
                            $fields->isNotEmpty() ? ['Changed', Str::ucfirst($fields->join(', '))] : null,
                            ['Server', $serverName],
                        ])),
                        default => array_values(array_filter([
                            $subject !== null ? ['Part', $subject] : null,
                            ['Action', Str::headline($event->action)],
                            ['Server', $serverName],
                            $genericDescription ? null : ['Details', (string) $event->description],
                        ])),
                    },
                    'href' => null,
                    'link' => null,
                ];
            });

        $rows = $deploymentRows->concat($cleanupRows)->concat($eventRows)
            ->map(fn (array $row): array => ['snippet' => null, 'disk' => null, 'who_id' => null, ...$row])
            ->sortByDesc(fn (array $row): int => $row['at']?->getTimestamp() ?? 0)
            ->slice(($page - 1) * $this->perPage, $this->perPage)
            ->values();

        // Who: the user's picture (as on the team members page), else the Coolify logo for automated rows.
        // filter() would drop id 0 (the root user): keep every id that is set.
        $users = User::query()->whereIn('id', $rows->pluck('who_id')->reject(fn ($id): bool => $id === null)->unique())->get()->keyBy('id');

        return $rows->map(function (array $row) use ($users): array {
            $user = $users[$row['who_id']] ?? null;

            return [...$row, 'avatar' => match (true) {
                $user !== null => ['src' => $user->avatar_path ? profile_avatar_url($user) : null, 'icon' => null, 'shape' => 'round'],
                $row['who'] === 'Coolify' => ['src' => '/coolify-logo.svg', 'icon' => null, 'shape' => 'square'],
                $row['who'] === 'Git push' => ['src' => null, 'icon' => 'sources', 'shape' => 'square'],
                $row['who'] === '—' => null,
                default => ['src' => null, 'icon' => null, 'shape' => 'round'],
            }];
        });
    }

    /**
     * All rows of the Recent activity table, for the pager.
     */
    private function activityTotal(): int
    {
        return ApplicationDeploymentQueue::query()->where('server_id', $this->server->id)->count()
            + DockerCleanupExecution::query()->where('server_id', $this->server->id)->count()
            + AuditEvent::query()
                ->where('team_id', $this->server->team_id)
                ->where('resource_type', 'server')
                ->where('resource_uuid', $this->server->uuid)
                ->where('action', '!=', 'docker_cleanup_started')
                ->count();
    }

    /**
     * A word diff of two texts: segments of equal, removed and added words (spaces kept), for the activity rows.
     *
     * @return list<array{0: 'eq'|'del'|'ins', 1: string}>
     */
    private static function wordDiff(string $old, string $new): array
    {
        $a = preg_split('/(\s+)/u', $old, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [];
        $b = preg_split('/(\s+)/u', $new, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [];
        $n = count($a);
        $m = count($b);
        if ($n * $m > 250000) {
            return array_values(array_filter([[$old === '' ? 'eq' : 'del', $old], [$new === '' ? 'eq' : 'ins', $new]], fn (array $segment): bool => $segment[1] !== ''));
        }

        // Longest common subsequence of the words, then walk it.
        $lcs = array_fill(0, $n + 1, array_fill(0, $m + 1, 0));
        for ($i = $n - 1; $i >= 0; $i--) {
            for ($j = $m - 1; $j >= 0; $j--) {
                $lcs[$i][$j] = $a[$i] === $b[$j] ? $lcs[$i + 1][$j + 1] + 1 : max($lcs[$i + 1][$j], $lcs[$i][$j + 1]);
            }
        }
        $out = [];
        $push = function (string $type, string $text) use (&$out): void {
            $last = array_key_last($out);
            if ($last !== null && $out[$last][0] === $type) {
                $out[$last][1] .= $text;
            } else {
                $out[] = [$type, $text];
            }
        };
        $i = $j = 0;
        while ($i < $n && $j < $m) {
            if ($a[$i] === $b[$j]) {
                $push('eq', $a[$i++]);
                $j++;
            } elseif ($lcs[$i + 1][$j] >= $lcs[$i][$j + 1]) {
                $push('del', $a[$i++]);
            } else {
                $push('ins', $b[$j++]);
            }
        }
        while ($i < $n) {
            $push('del', $a[$i++]);
        }
        while ($j < $m) {
            $push('ins', $b[$j++]);
        }

        return $out;
    }

    /**
     * The part of a word diff around the first change, for the closed row: a few words before it, then the changes.
     *
     * @param  list<array{0: string, 1: string}>  $diff
     * @return list<array{0: string, 1: string}>
     */
    private static function diffSnippet(array $diff): array
    {
        $first = null;
        foreach ($diff as $index => $segment) {
            if ($segment[0] !== 'eq') {
                $first = $index;
                break;
            }
        }
        if ($first === null) {
            return [];
        }

        $out = [];
        if ($first > 0) {
            $words = preg_split('/(\s+)/u', $diff[$first - 1][1], -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [];
            $out[] = ['eq', (count($words) > 6 ? '…' : '').implode('', array_slice($words, -6))];
        }
        $length = 0;
        foreach (array_slice($diff, $first) as $segment) {
            if ($length > 80) {
                $out[] = ['eq', '…'];
                break;
            }
            $text = $segment[0] === 'eq' && mb_strlen($segment[1]) > 30 ? mb_substr($segment[1], 0, 30).'…' : $segment[1];
            $out[] = [$segment[0], $text];
            $length += mb_strlen($text);
        }

        return $out;
    }

    private static function fieldLabel(string $field): string
    {
        return match ($field) {
            'icon_path' => 'icon',
            'icon_storage_type' => 'icon storage',
            'server_metadata' => 'system details',
            'private_key_id' => 'SSH key',
            'ip' => 'IP address',
            default => str($field)->replace('_', ' ')->toString(),
        };
    }

    private static function valueText(mixed $value): string
    {
        return match (true) {
            $value === null || $value === '' => '(empty)',
            is_bool($value) => $value ? 'on' : 'off',
            is_array($value) => Str::limit((string) json_encode($value, JSON_UNESCAPED_SLASHES), 120),
            default => Str::limit((string) $value, 120),
        };
    }

    /**
     * The lines of the Resource usage chart for the last 5, 10, 30 or 60 minutes (the time range of Display options;
     * another value counts as 60): CPU, memory and disk from Sentinel, and the GPU readings that Coolify kept
     * (gpuUsage()), as [timestampMs, percent] pairs. Empty lists when metrics are off or the server cannot be read;
     * a metric that an older Sentinel does not have (disk) is an empty list too.
     *
     * @return array{cpu: list<array{0: int, 1: float}>, memory: list<array{0: int, 1: float}>, disk: list<array{0: int, 1: float}>, gpu: list<array{0: int, 1: float}>}
     */
    #[Renderless]
    public function usageHistory(int $minutes = 60): array
    {
        $this->authorize('view', $this->server);
        $minutes = in_array($minutes, [5, 10, 30, 60], true) ? $minutes : 60;
        $since = now()->subMinutes($minutes)->getTimestampMs();
        $gpu = array_values(array_filter((array) Cache::get("server-gpu-history:{$this->server->id}", []), fn ($sample): bool => is_array($sample) && $sample[0] >= $since));
        $empty = ['cpu' => [], 'memory' => [], 'disk' => [], 'gpu' => $gpu];
        if (! $this->server->isFunctional() || ! $this->server->isMetricsEnabled()) {
            return $empty;
        }

        // One minute more than the range, so the lines start at the left edge (the chart cuts them there), but never
        // more than 60: over an hour Sentinel averages the samples into whole minutes, and the newest point would be
        // up to a minute old. Sentinel keeps the disk every few minutes: read it over at least 15 minutes, so a short
        // range still has a line.
        $readMinutes = min($minutes + 1, 60);
        $diskMinutes = max($readMinutes, 15);
        $this->server->prefetchMetrics(['cpu', 'memory', 'disk'], $readMinutes, ['disk' => $diskMinutes]);
        $read = function (callable $fetch): array {
            try {
                return array_values($fetch() ?? []);
            } catch (\Throwable) {
                return [];
            }
        };

        return [
            'cpu' => $read(fn () => $this->server->getCpuMetrics($readMinutes)),
            'memory' => $read(fn () => $this->server->getMemoryMetrics($readMinutes)),
            'disk' => $read(fn () => $this->server->getDiskMetrics($diskMinutes)),
            'gpu' => $gpu,
        ];
    }

    public function render()
    {
        $health = ServerHealth::for($this->server);

        // Recent activity, paged as the Resources page: the shared page size and pager.
        $this->perPage = max(1, min(100, $this->perPage));
        $activityTotal = $this->activityTotal();
        $lastPage = max(1, (int) ceil($activityTotal / $this->perPage));
        $page = max(1, min((int) $this->getPage(), $lastPage));
        if ($page !== $this->getPage()) {
            $this->setPage($page);
        }

        return view('livewire.server.overview', [
            'health' => $health,
            'activity' => new LengthAwarePaginator($this->activity($page), $activityTotal, $this->perPage, $page),
        ]);
    }
}
