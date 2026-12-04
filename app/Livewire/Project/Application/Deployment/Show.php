<?php

namespace App\Livewire\Project\Application\Deployment;

use App\Enums\ApplicationDeploymentStatus;
use App\Jobs\ApplicationDeploymentJob;
use App\Models\Application;
use App\Models\ApplicationDeploymentQueue;
use App\Models\EnvironmentVariable;
use App\Models\StandaloneDocker;
use App\Services\DeploymentUsageSampler;
use App\Services\ImageScan\SecurityCard;
use App\Support\DeploymentSteps;
use App\Support\DeploymentUsage;
use App\Traits\AuditsApplicationSettings;
use Illuminate\Support\Facades\Cache;
use Livewire\Component;
use Throwable;

class Show extends Component
{
    use AuditsApplicationSettings;

    public Application $application;

    public ApplicationDeploymentQueue $application_deployment_queue;

    public string $deployment_uuid;

    public string $horizon_job_status;

    public $isKeepAliveOn = true;

    public bool $is_debug_enabled = false;

    public bool $fullscreen = false;

    private bool $deploymentFinishedDispatched = false;

    public function getListeners()
    {
        return [
            'refreshQueue',
            // A log line or a status change of this deployment, pushed over Reverb: refresh at once.
            "echo-private:deployment.{$this->deployment_uuid},DeploymentProgressed" => 'polling',
        ];
    }

    public function mount(string $project_uuid, string $environment_uuid, string $application_uuid, string $deployment_uuid)
    {
        $deploymentUuid = $deployment_uuid;

        $project = currentTeam()->load(['projects'])->projects->where('uuid', $project_uuid)->first();
        if (! $project) {
            return redirect()->route('dashboard');
        }
        $environment = $project->load(['environments'])->environments->where('uuid', $environment_uuid)->first();
        if (! $environment) {
            abort(404);
        }
        $environment->load(['applications']);
        $application = $environment->applications->where('uuid', $application_uuid)->first();
        if (! $application) {
            return redirect()->route('dashboard');
        }
        $application_deployment_queue = ApplicationDeploymentQueue::where('deployment_uuid', $deploymentUuid)
            ->where('application_id', $application->id)
            ->first();
        if (! $application_deployment_queue) {
            return redirect()->route('project.application.deployment.index', [
                'project_uuid' => $project->uuid,
                'environment_uuid' => $environment->uuid,
                'application_uuid' => $application->uuid,
            ]);
        }
        $this->application = $application;
        $this->application_deployment_queue = $application_deployment_queue;
        $this->horizon_job_status = $this->application_deployment_queue->getHorizonJobStatus();
        $this->deployment_uuid = $deploymentUuid;
        $this->is_debug_enabled = ! auth()->user()->can('update', $this->application)
            ? false
            : $this->application->settings->is_debug_enabled;
        $this->isKeepAliveOn();
    }

    /**
     * Deploy the same commit again, on the same server, as a new deployment.
     */
    public function redeploy()
    {
        $this->authorize('deploy', $this->application);

        try {
            $deployment = $this->application_deployment_queue;
            $server = $this->application->deploymentServer($deployment);
            $destination = $server === null ? null : StandaloneDocker::query()
                ->whereKey($deployment->destination_id)
                ->where('server_id', $server->id)
                ->first();

            $deploymentUuid = new_public_id();
            $result = queue_application_deployment(
                application: $this->application,
                deployment_uuid: $deploymentUuid,
                pull_request_id: $deployment->pull_request_id,
                commit: $deployment->commit,
                force_rebuild: false,
                git_type: $deployment->git_type,
                server: $server,
                destination: $destination,
                only_this_server: (bool) $deployment->only_this_server,
                docker_registry_image_tag: $deployment->docker_registry_image_tag,
            );
            if ($result['status'] !== 'queued') {
                $this->dispatch('error', 'Deploy did not start.', $result['message']);

                return;
            }

            return redirectRoute($this, 'project.application.deployment.show', [
                'project_uuid' => $this->application->environment->project->uuid,
                'environment_uuid' => $this->application->environment->uuid,
                'application_uuid' => $this->application->uuid,
                'deployment_uuid' => $deploymentUuid,
            ]);
        } catch (Throwable $e) {
            return handleError($e, $this);
        }
    }

    /** After a failure: deploy the latest commit of the branch (for example when the commit of this one is gone). */
    public function deployLatest()
    {
        $this->authorize('deploy', $this->application);
        try {
            $deploymentUuid = new_public_id();
            $result = queue_application_deployment(application: $this->application, deployment_uuid: $deploymentUuid, force_rebuild: false);
            if ($result['status'] !== 'queued') {
                $this->dispatch('error', 'Deploy did not start.', $result['message']);

                return;
            }

            return redirectRoute($this, 'project.application.deployment.show', [
                'project_uuid' => $this->application->environment->project->uuid,
                'environment_uuid' => $this->application->environment->uuid,
                'application_uuid' => $this->application->uuid,
                'deployment_uuid' => $deploymentUuid,
            ]);
        } catch (Throwable $e) {
            return handleError($e, $this);
        }
    }

    public function toggleDebug()
    {
        try {
            $this->authorize('update', $this->application);
            $this->application->settings->is_debug_enabled = ! $this->application->settings->is_debug_enabled;
            $this->saveApplicationSettingsWithAudit($this->application);
            $this->is_debug_enabled = $this->application->settings->is_debug_enabled;
            $this->application_deployment_queue->refresh();
        } catch (Throwable $e) {
            return handleError($e, $this);
        }
    }

    /**
     * Queue the blocked deployment again for the same commit, with the image scan gate bypassed.
     */
    public function deployAnyway()
    {
        $this->authorize('update', $this->application);

        try {
            $deployment = ApplicationDeploymentQueue::query()
                ->whereKey($this->application_deployment_queue->getKey())
                ->where('application_id', $this->application->id)
                ->firstOrFail();

            if (! $deployment->isImageScanBlocked()) {
                $this->dispatch('error', 'This deployment was not blocked.');

                return;
            }

            $latestDeploymentId = ApplicationDeploymentQueue::query()
                ->where('application_id', $this->application->id)
                ->where('pull_request_id', $deployment->pull_request_id)
                ->max('id');
            if ((int) $latestDeploymentId !== (int) $deployment->id) {
                $this->dispatch('error', 'A newer deployment exists.');

                return;
            }

            // The same server and destination as the blocked deployment, and the image it blocked.
            $server = $this->application->deploymentServer($deployment);
            $destination = $server === null ? null : StandaloneDocker::query()
                ->whereKey($deployment->destination_id)
                ->where('server_id', $server->id)
                ->first();
            $pinnedImage = data_get($deployment->scan_gate_result, 'repo_digest');

            $deploymentUuid = new_public_id();
            $result = queue_application_deployment(
                application: $this->application,
                deployment_uuid: $deploymentUuid,
                pull_request_id: $deployment->pull_request_id,
                commit: $deployment->commit,
                force_rebuild: false,
                git_type: $deployment->git_type,
                server: $server,
                destination: $destination,
                only_this_server: (bool) $deployment->only_this_server,
                docker_registry_image_tag: $deployment->docker_registry_image_tag,
                scan_gate_bypassed_by: auth()->id(),
                scan_gate_pinned_image: $this->application->build_pack === 'dockerimage' && is_string($pinnedImage) ? $pinnedImage : null,
            );
            if ($result['status'] !== 'queued') {
                $this->dispatch('error', 'Deploy did not start.', $result['message']);

                return;
            }

            $this->dispatch('success', 'Deploy started.');

            return redirectRoute($this, 'project.application.deployment.show', [
                'project_uuid' => $this->application->environment->project->uuid,
                'environment_uuid' => $this->application->environment->uuid,
                'application_uuid' => $this->application->uuid,
                'deployment_uuid' => $deploymentUuid,
            ]);
        } catch (Throwable $e) {
            return handleError($e, $this);
        }
    }

    /**
     * Gate result of the shown deployment, for the log toolbar. Null when the gate passed or did not run. `action` is
     * the sentence of the action that fixes the blocked image, from the Security page.
     *
     * @return array{result: array<string, mixed>, blocked: bool, action: ?string}|null
     */
    public function getImageScanGateProperty(): ?array
    {
        $deployment = $this->application_deployment_queue;
        if (! $deployment->isImageScanBlocked() && ! $deployment->isImageScanSkipped()) {
            return null;
        }

        return [
            'result' => $deployment->scan_gate_result,
            'blocked' => $deployment->isImageScanBlocked(),
            'action' => $deployment->isImageScanBlocked() ? SecurityCard::gateAction($this->application, $deployment)['sentence'] ?? null : null,
        ];
    }

    public function refreshQueue()
    {
        $this->application_deployment_queue->refresh();
    }

    private function isKeepAliveOn()
    {
        // Only a queued or running deployment changes: a cancelled one is finished too.
        $this->isKeepAliveOn = in_array(data_get($this->application_deployment_queue, 'status'), [
            ApplicationDeploymentStatus::QUEUED->value,
            ApplicationDeploymentStatus::IN_PROGRESS->value,
        ], true);
    }

    public function polling()
    {
        $this->application_deployment_queue->refresh();
        $this->horizon_job_status = $this->application_deployment_queue->getHorizonJobStatus();
        $this->isKeepAliveOn();

        // Dispatch event when deployment finishes to stop auto-scroll (only once)
        if (! $this->isKeepAliveOn && ! $this->deploymentFinishedDispatched) {
            $this->deploymentFinishedDispatched = true;
            $this->dispatch('deploymentFinished');
        }
    }

    /**
     * The Source page URL when a git command of Coolify failed because the Git host sent another SSH host key.
     * Only failed deployments are checked, so the logs are not searched on each poll of a running deployment.
     */
    public function getHostKeyChangedSourceUrlProperty(): ?string
    {
        if ($this->application_deployment_queue->status !== ApplicationDeploymentStatus::FAILED->value
            || ! str_contains((string) $this->application_deployment_queue->logs, ApplicationDeploymentJob::GIT_HOST_KEY_CHANGED_HINT)) {
            return null;
        }

        return route('project.application.source', [
            'project_uuid' => $this->application->environment->project->uuid,
            'environment_uuid' => $this->application->environment->uuid,
            'application_uuid' => $this->application->uuid,
        ]);
    }

    public function getLogLinesProperty()
    {
        return decode_remote_command_output($this->application_deployment_queue);
    }

    /**
     * The displayed log lines that match the search, with secrets hidden.
     */
    public function exportLogs(bool $withTimestamps = true, string $search = ''): string
    {
        $this->authorize('view', $this->application);

        $search = mb_strtolower(trim($search));
        $lines = $this->logLines
            ->map(fn (array $line): array => [
                'timestamp' => $line['timestamp'],
                'text' => $this->exportLineText($line),
            ])
            ->filter(fn (array $line): bool => $search === '' || str_contains(mb_strtolower($line['timestamp'].' '.$line['text']), $search))
            ->map(fn (array $line): string => $withTimestamps ? $line['timestamp'].' '.$line['text'] : $line['text'])
            ->join("\n");

        return sanitizeLogsForExport($lines, $this->logRedactionSecrets());
    }

    /**
     * Every log line, also the debug lines, with secrets hidden.
     */
    public function downloadAllLogs(): string
    {
        $this->authorize('update', $this->application);

        $logs = decode_remote_command_output($this->application_deployment_queue, includeAll: true)
            ->map(fn (array $line): string => $line['timestamp'].' '.($line['hidden'] ? '[DEBUG] ' : '').$this->exportLineText($line))
            ->join("\n");

        return sanitizeLogsForExport($logs, $this->logRedactionSecrets());
    }

    /**
     * @param  array{line: string, command?: bool|null}  $line
     */
    private function exportLineText(array $line): string
    {
        return (! empty($line['command']) ? '[CMD]: ' : '').trim($line['line']);
    }

    /**
     * @return array{known: list<string>, locked: list<string>}
     */
    private function logRedactionSecrets(): array
    {
        return EnvironmentVariable::logRedactionSecretsFor(
            $this->application,
            includePreview: (int) $this->application_deployment_queue->pull_request_id !== 0,
        );
    }

    /**
     * The deployment before and after this one of the application, for the header arrows, and its number (#1 is
     * the first deployment of the application, as in the Deployments list).
     *
     * @return array{older: ?string, newer: ?string, number: int}
     */
    private function neighbours(): array
    {
        $query = fn () => ApplicationDeploymentQueue::query()
            ->where('application_id', $this->application->id);
        $id = $this->application_deployment_queue->id;

        return [
            'older' => $query()->where('id', '<', $id)->orderByDesc('id')->value('deployment_uuid'),
            'newer' => $query()->where('id', '>', $id)->orderBy('id')->value('deployment_uuid'),
            'number' => $query()->where('id', '<=', $id)->count(),
        ];
    }

    /**
     * The estimate of each step (ms): its median time in the last 5 earlier deployments of the application (only steps that
     * finished there). Old deployments do not change, so it is kept for a day.
     *
     * @return array{plan: array<string, int>, runs: int}
     */
    private function plan(): array
    {
        $deployment = $this->application_deployment_queue;

        return Cache::remember('deployment-plan:v7:'.$deployment->id, now()->addDay(), function () use ($deployment) {
            $earlier = ApplicationDeploymentQueue::query()
                ->where('application_id', $this->application->id)
                ->where('id', '<', $deployment->id)
                ->where('pull_request_id', $deployment->pull_request_id)
                ->orderByDesc('id')->limit(5)->get();
            $times = [];
            foreach ($earlier as $run) {
                $lines = decode_remote_command_output($run, includeAll: true)->values();
                foreach (DeploymentSteps::of($run, $lines, $this->application)['steps'] as $step) {
                    if ($step['state'] === 'done' && $step['ms'] !== null) {
                        $times[$step['key']][] = $step['ms'];
                    }
                }
            }
            $plan = array_map(function (array $values) {
                sort($values);
                $middle = intdiv(count($values), 2);

                return count($values) % 2 ? $values[$middle] : (int) round(($values[$middle - 1] + $values[$middle]) / 2);
            }, $times);

            return ['plan' => $plan, 'runs' => $earlier->count()];
        });
    }

    /**
     * What this deployment used on its server (Resource usage), for the chart that the browser draws. The samples
     * of a running deployment come from the cache (two each second), else from the deployment.
     *
     * `state`: chart (with `payload`), none (it ended and nothing was recorded).
     *
     * @param  array<string, mixed>  $run  from DeploymentSteps::of()
     * @return array{state: string, payload: ?array<string, mixed>, server: ?array{name: string, cpus: ?int}, memoryPressure: ?float}
     */
    private function usage(array $run): array
    {
        $deployment = $this->application_deployment_queue;
        $live = Cache::get(DeploymentUsageSampler::liveKey($deployment->id));
        $snapshot = is_array($live) ? $live : $deployment->resource_usage;
        $snapshot = is_array($snapshot) && ($snapshot['version'] ?? null) === 2 ? $snapshot : null;
        if ($run['origin_ms'] === null || (! $this->isKeepAliveOn && ! DeploymentUsage::hasSamples($snapshot))) {
            return ['state' => 'none', 'payload' => null, 'server' => null, 'memoryPressure' => null];
        }

        return [
            'state' => 'chart',
            'payload' => DeploymentUsage::payload($snapshot, (int) $run['origin_ms'], (int) $run['origin_ms'] + (int) ($run['total_ms'] ?? 0), $run['steps'], (bool) $this->isKeepAliveOn),
            'server' => $snapshot['server'] ?? null,
            'memoryPressure' => DeploymentUsage::memoryPressure($snapshot),
        ];
    }

    public function render()
    {
        $lines = $this->logLines->values();
        // The timing comes from every line (also the hidden ones), so Debug logs does not change it; the shown lines get
        // their steps from that run.
        $all = decode_remote_command_output($this->application_deployment_queue, includeAll: true)->values();
        $run = DeploymentSteps::of($this->application_deployment_queue, $all, $this->application);
        if ($all->count() !== $lines->count()) {
            $kept = $all->keys()->filter(fn ($index) => ! data_get($all[$index], 'hidden'))->values();
            if ($kept->count() === $lines->count()) {
                $run['lineSteps'] = $kept->map(fn ($index) => $run['lineSteps'][$index] ?? 'prepare')->all();
                $counts = array_count_values($run['lineSteps']);
                $run['steps'] = array_map(fn (array $step) => [...$step, 'lines' => $counts[$step['key']] ?? 0], $run['steps']);
            } else {
                $run = DeploymentSteps::of($this->application_deployment_queue, $lines, $this->application);
            }
        }

        return view('livewire.project.application.deployment.show', [
            'lines' => $lines,
            'run' => $run,
            'neighbours' => $this->neighbours(),
            'plan' => $this->plan(),
            'usage' => $this->usage($run),
        ]);
    }
}
