<?php

namespace App\Livewire\Project\Application;

use App\Enums\SecurityStatusType;
use App\Models\Application;
use App\Models\ApplicationDeploymentQueue;
use App\Models\Server;
use App\Services\ImageScan\SecurityStatus;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Livewire\Component;

/**
 * Overview of an application (its first page, like the server Overview): Action required, what runs (image or
 * source → container → domains → server) and the recent deployments.
 */
class Overview extends Component
{
    use AuthorizesRequests;

    public Application $application;

    /** @var list<array<string, mixed>> Every container (replica) of the application on every server, see loadContainers(). */
    public array $containers = [];

    /** @var list<string> The servers whose containers could not be read. */
    public array $unreadable = [];

    public bool $containersLoaded = false;

    public function mount(Application $application): void
    {
        $this->authorize('view', $application);
        $this->application = $application;
    }

    /**
     * Reads the containers of the application on every server it runs on (one `docker ps` per server), after the page
     * shows. Each container is one replica: Scaling adds servers, replicas add containers on one server.
     */
    public function loadContainers(): void
    {
        $this->containers = [];
        $this->unreadable = [];
        $servers = collect([$this->application->destination->server])->concat($this->application->additional_servers);
        foreach ($servers as $index => $server) {
            if ($server->isSwarm()) {
                continue;
            }
            try {
                if (! $server->isFunctional()) {
                    throw new \RuntimeException('not reachable');
                }
                $rows = getCurrentApplicationContainerStatus($server, $this->application, 0)
                    ->map(function ($container) use ($server, $index) {
                        $state = strtolower((string) data_get($container, 'State'));
                        $status = (string) data_get($container, 'Status');
                        [$label, $tone] = match (true) {
                            $state === 'running' && str_contains($status, '(unhealthy)') => ['Unhealthy', 'warning'],
                            $state === 'running' && str_contains($status, '(health: starting)') => ['Starting', 'warning'],
                            $state === 'running' && str_contains($status, '(healthy)') => ['Healthy', 'success'],
                            $state === 'running' => ['Running', 'success'],
                            $state === 'restarting' => ['Restarting', 'error'],
                            in_array($state, ['exited', 'dead'], true) => ['Stopped', 'error'],
                            default => [str($state ?: 'unknown')->headline()->toString(), 'neutral'],
                        };

                        return [
                            'key' => $server->id.'-'.data_get($container, 'ID'),
                            'serverId' => $server->id,
                            // Unix times: started (running) or created, and stopped (Docker only says "… ago").
                            'startedAt' => $state === 'running'
                                ? $this->agoToTime(preg_replace('/\s*\(.*\)$/', '', str($status)->after('Up ')->toString()))
                                : (strtotime(str((string) data_get($container, 'CreatedAt'))->before(' UTC')->toString()) ?: null),
                            'stoppedAt' => $state === 'running' ? null : $this->agoToTime(preg_replace(['/^\w+ \(\d+\)\s*/', '/\s*ago$/'], '', $status)),
                            'name' => (string) data_get($container, 'Names'),
                            'id' => (string) data_get($container, 'ID'),
                            'server' => $server->name,
                            'serverHref' => route('server.show', ['server_uuid' => $server->uuid]),
                            'main' => $index === 0,
                            'label' => $label,
                            'tone' => $tone,
                            // Since its last start or stop: "Up 2 hours (healthy)" and "Exited (0) 2 hours ago" → "2 hours ago".
                            'since' => $state === 'running'
                                ? trim(preg_replace('/\s*\(.*\)$/', '', str($status)->after('Up ')->toString())).' ago'
                                : trim(preg_replace('/^\w+ \(\d+\)\s*/', '', $status)),
                            'image' => (string) data_get($container, 'Image'),
                            'created' => (string) data_get($container, 'CreatedAt'),
                            'networks' => str((string) data_get($container, 'Networks'))->explode(',')->map(fn ($n) => trim($n))->filter()->values()->all(),
                            'ports' => str((string) data_get($container, 'Ports'))->explode(',')->map(fn ($p) => trim($p))->filter()->values()->all(),
                        ];
                    })
                    ->sortBy('name', SORT_NATURAL)->values()->all();
                $ips = $this->containerIps($server, $index === 0 ? (string) $this->application->destination->network : $this->networkOn($server), array_column($rows, 'id'));
                $rows = array_map(fn (array $row) => [...$row, 'ips' => $ips[substr($row['id'], 0, 12)] ?? []], $rows);
                array_push($this->containers, ...$rows);
            } catch (\Throwable) {
                $this->unreadable[] = $server->name;
            }
        }
        $this->containersLoaded = true;
    }

    /**
     * The IPs of the containers, by short container ID: the one on the destination network first, then the others
     * (`docker inspect`, one call per server). A stopped container has none.
     *
     * @param  list<string>  $ids
     * @return array<string, list<string>>
     */
    private function containerIps(Server $server, string $network, array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $format = '{{.Id}} {{with index .NetworkSettings.Networks "'.str_replace('"', '', $network).'"}}{{.IPAddress}}{{end}} {{range .NetworkSettings.Networks}}{{.IPAddress}},{{end}}';
        $output = (string) instant_remote_process(['docker inspect --format '.escapeshellarg($format).' '.implode(' ', array_map('escapeshellarg', $ids))], $server, false);
        $ips = [];
        foreach (preg_split('/\R/', trim($output)) as $line) {
            $parts = preg_split('/\s+/', trim($line));
            if (count($parts) < 1 || strlen($parts[0]) < 12) {
                continue;
            }
            $main = count($parts) === 3 ? $parts[1] : '';
            $all = array_filter(explode(',', (string) end($parts)), fn ($ip) => filter_var($ip, FILTER_VALIDATE_IP));
            $ips[substr($parts[0], 0, 12)] = array_values(array_unique(array_filter([$main, ...$all], fn ($ip) => filter_var($ip, FILTER_VALIDATE_IP))));
        }

        return $ips;
    }

    /** The destination network of the application on a scaling server. */
    private function networkOn(Server $server): string
    {
        $destinationId = $this->application->additional_servers->firstWhere('id', $server->id)?->pivot->standalone_docker_id;

        return (string) (\App\Models\StandaloneDocker::find($destinationId)?->network ?? $this->application->destination->network);
    }

    /** "2 hours", "About an hour", "Less than a second" → the Unix time that long ago. */
    private function agoToTime(string $duration): ?int
    {
        $duration = preg_replace(['/^About an? /i', '/^Less than a second$/i'], ['1 ', '1 second'], trim($duration));

        return strtotime($duration.' ago') ?: null;
    }

    public function ignoreAttention(string $key): void
    {
        $this->authorize('update', $this->application);
        if (! collect($this->attention()[0])->contains('key', $key)) {
            return;
        }
        $ignored = (array) ($this->application->settings->ignored_attention ?? []);
        $ignored[$key] = ['at' => now()->toIso8601String(), 'by' => auth()->user()?->name];
        $this->application->settings->update(['ignored_attention' => $ignored]);
    }

    public function restoreAttention(string $key): void
    {
        $this->authorize('update', $this->application);
        $ignored = (array) ($this->application->settings->ignored_attention ?? []);
        unset($ignored[$key]);
        $this->application->settings->update(['ignored_attention' => $ignored ?: null]);
    }

    /**
     * What to fix, most urgent first, split into the active and the ignored items (x-server.attention).
     *
     * @return array{0: list<array<string, mixed>>, 1: list<array<string, mixed>>}
     */
    private function attention(): array
    {
        $application = $this->application;
        $link = fn (string $route, string $hash = ''): string => route($route, $this->routeParameters()).$hash;
        [$state, $health] = array_pad(explode(':', (string) $application->status, 2), 2, '');
        $lastDeployment = $this->lastDeployment();
        $items = [];

        if (! $lastDeployment && ! $application->isRunning()) {
            $items[] = ['key' => 'not-deployed', 'tone' => 'info', 'icon' => 'deploy-canvas', 'title' => 'Not deployed yet',
                'reason' => 'Check the settings, then use Deploy at the top right.', 'href' => $link('project.application.configuration'), 'link' => 'Open Configuration'];
        } elseif ($lastDeployment && $lastDeployment->status === 'failed') {
            $items[] = ['key' => 'deployment-failed', 'tone' => 'error', 'icon' => 'deploy-canvas', 'title' => 'The last deployment failed',
                'reason' => 'It failed '.$lastDeployment->created_at?->diffForHumans().'. The previous version keeps running if there was one.',
                'href' => route('project.application.deployment.show', [...$this->routeParameters(), 'deployment_uuid' => $lastDeployment->deployment_uuid]), 'link' => 'View deployment'];
        }

        if ($lastDeployment && in_array($state, ['exited', 'restarting'], true)) {
            $items[] = ['key' => 'container-down', 'tone' => 'error', 'icon' => 'box2',
                'title' => $state === 'restarting' ? 'The container keeps restarting' : 'The application is stopped',
                'reason' => $state === 'restarting' ? 'It stops right after it starts. The logs show why.' : 'Its container does not run. Start it or deploy again.',
                'href' => $link('project.application.logs'), 'link' => 'View logs'];
        } elseif ($state === 'running' && $health === 'unhealthy') {
            $items[] = ['key' => 'unhealthy', 'tone' => 'warning', 'icon' => 'feedback', 'title' => 'The healthcheck fails',
                'reason' => 'The container runs, but it does not answer its healthcheck.', 'href' => $link('project.application.healthcheck'), 'link' => 'Open Healthcheck'];
        } elseif ($state === 'degraded') {
            $items[] = ['key' => 'degraded', 'tone' => 'warning', 'icon' => 'box2', 'title' => 'Some containers do not run',
                'reason' => 'Only a part of the application runs. The logs show why.', 'href' => $link('project.application.logs'), 'link' => 'View logs'];
        }

        $security = SecurityStatus::stored($application);
        if (in_array($security->status, [SecurityStatusType::UpdateNow, SecurityStatusType::UpdateAvailable], true)) {
            $now = $security->status === SecurityStatusType::UpdateNow;
            $items[] = ['key' => 'security', 'tone' => $now ? 'error' : 'warning', 'icon' => 'shield-alert',
                'title' => $now ? 'Security update needed' : 'Security update available',
                'reason' => trans_choice('{1} The image has 1 known vulnerability with a fix.|[2,*] The image has :count known vulnerabilities with a fix.', max(1, $security->problemCount)),
                'href' => $link('project.application.vulnerabilities'), 'link' => 'Open Security'];
        }

        if ($application->build_pack !== 'dockercompose' && $application->isHealthcheckDisabled()) {
            $items[] = ['key' => 'no-healthcheck', 'tone' => 'warning', 'icon' => 'feedback', 'title' => 'No healthcheck',
                'reason' => 'Coolify cannot tell when a new version is ready, so a broken version can replace a working one.',
                'href' => $link('project.application.healthcheck'), 'link' => 'Turn on'];
        }

        if ($application->build_pack === 'dockerimage' && in_array(strtolower((string) $application->docker_registry_image_tag), ['', 'latest'], true)) {
            $items[] = ['key' => 'latest-tag', 'tone' => 'info', 'icon' => 'layers', 'title' => 'The image uses the `latest` tag',
                'reason' => 'Each deploy can pull a different version, and a rollback cannot go back to an exact one. Use a version tag or a digest.',
                'href' => $link('project.application.configuration', '#build-pipeline-section'), 'link' => 'Change tag'];
        }

        $ignoredAt = (array) ($application->settings->ignored_attention ?? []);
        $active = array_values(array_filter($items, fn (array $item) => ! isset($ignoredAt[$item['key']])));
        $ignored = array_values(array_map(fn (array $item) => [...$item, 'ignored' => $ignoredAt[$item['key']]],
            array_filter($items, fn (array $item) => isset($ignoredAt[$item['key']]))));

        return [$active, $ignored];
    }

    private function lastDeployment(): ?ApplicationDeploymentQueue
    {
        return once(fn () => $this->application->deployment_queue()
            ->where('pull_request_id', 0)
            ->latest('id')
            ->first(['id', 'deployment_uuid', 'status', 'created_at', 'finished_at']));
    }

    /** @return array<string, string> */
    private function routeParameters(): array
    {
        return [
            'project_uuid' => $this->application->environment->project->uuid,
            'environment_uuid' => $this->application->environment->uuid,
            'application_uuid' => $this->application->uuid,
        ];
    }

    /**
     * Live runtime: where the application comes from, the servers it runs on (main first, then the scaling servers) with
     * the state of its container there, and the domains it answers on.
     *
     * @return array{source: array<string, mixed>, servers: list<array<string, mixed>>, domains: list<array<string, mixed>>}
     */
    private function whatRuns(): array
    {
        $application = $this->application;
        $link = fn (string $route, string $hash = ''): string => route($route, $this->routeParameters()).$hash;
        $deployed = $this->lastDeployment() !== null || $application->isRunning();

        // The registry is the first part of the image name when it is a host (has a dot or a port, or is localhost).
        $imageName = (string) $application->docker_registry_image_name;
        $firstPart = str($imageName)->before('/')->toString();
        $registry = str_contains($imageName, '/') && (str_contains($firstPart, '.') || str_contains($firstPart, ':') || $firstPart === 'localhost') ? $firstPart : 'docker.io';
        $source = match (true) {
            $application->build_pack === 'dockerimage' => ['name' => 'Image', 'icon' => 'layers', 'href' => $link('project.application.configuration', '#build-pipeline-section'),
                'title' => $imageName.':'.($application->docker_registry_image_tag ?: 'latest'), 'lines' => ['From '.$registry]],
            $application->git_based() => ['name' => 'Source', 'icon' => 'sources', 'href' => $link('project.application.source'),
                'title' => str((string) $application->git_repository)->afterLast(':')->replaceEnd('.git', '')->toString(),
                'lines' => array_filter([filled($application->git_branch) ? 'Branch '.$application->git_branch : null, 'Built with '.str($application->build_pack)->headline()])],
            default => ['name' => 'Dockerfile', 'icon' => 'file-content', 'href' => $link('project.application.configuration', '#build-pipeline-section'),
                'title' => 'Dockerfile', 'lines' => ['Written on the Configuration page']],
        };
        if ($application->build_pack !== 'dockercompose' && filled($application->ports_exposes)) {
            $source['lines'][] = 'Listens on port '.str_replace(',', ', ', (string) $application->ports_exposes);
        }

        $stateOf = function (?string $status) use ($deployed): array {
            [$state, $health] = array_pad(explode(':', (string) $status, 2), 2, '');

            return match (true) {
                ! $deployed => ['Not deployed', 'neutral'],
                $state === 'running' && $health === 'unhealthy' => ['Unhealthy', 'warning'],
                $state === 'running' && $health === 'healthy' => ['Healthy', 'success'],
                $state === 'running' => ['Running', 'success'],
                $state === 'degraded' => ['Degraded', 'warning'],
                $state === 'starting' => ['Starting', 'warning'],
                $state === 'restarting' => ['Restarting', 'error'],
                $state === 'exited' => ['Stopped', 'error'],
                default => [str($state ?: 'unknown')->headline()->toString(), 'neutral'],
            };
        };
        $main = $application->destination->server;
        $servers = collect([['server' => $main, 'status' => $application->status, 'main' => true]])
            ->concat($application->additional_servers->map(fn ($server) => ['server' => $server, 'status' => $server->pivot->status, 'main' => false]))
            ->map(fn (array $row) => [
                'id' => $row['server']->id,
                'name' => $row['server']->name,
                'icon' => $row['server']->icon_path ? server_icon_url($row['server']) : null,
                'href' => route('server.show', ['server_uuid' => $row['server']->uuid]),
                'main' => $row['main'],
                'state' => $row['server']->settings->is_reachable ? $stateOf($row['status']) : ['Unreachable', 'error'],
            ])->all();

        $domains = collect($this->domains())->map(fn (array $domain) => [
            'url' => $domain['url'],
            'host' => str($domain['url'])->after('://')->toString(),
            'https' => str_starts_with($domain['url'], 'https://'),
            'service' => $domain['service'],
        ])->all();

        return ['source' => $source, 'servers' => $servers, 'domains' => $domains];
    }

    /** @return list<array{url: string, service: ?string}> The domains with their scheme; for a compose application, per service. */
    private function domains(): array
    {
        $split = fn (?string $list) => str((string) $list)->explode(',')->map(fn ($domain) => trim($domain))->filter();
        if ($this->application->build_pack === 'dockercompose') {
            return collect(json_decode((string) $this->application->docker_compose_domains, true) ?: [])
                ->flatMap(fn ($row, $service) => $split(data_get($row, 'domain'))->map(fn ($url) => ['url' => $url, 'service' => (string) $service]))
                ->values()->all();
        }

        return $split($this->application->fqdn)->map(fn ($url) => ['url' => $url, 'service' => null])->values()->all();
    }

    public function render(): View
    {
        [$items, $ignored] = $this->attention();

        return view('livewire.project.application.overview', [
            'items' => $items,
            'ignored' => $ignored,
            'runs' => $this->whatRuns(),
            'routeParameters' => $this->routeParameters(),
            'canUpdate' => auth()->user()?->can('update', $this->application) ?? false,
        ]);
    }
}
