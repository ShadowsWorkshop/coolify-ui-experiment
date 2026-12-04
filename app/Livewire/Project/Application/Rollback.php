<?php

namespace App\Livewire\Project\Application;

use App\Actions\Application\GetRollbackImages;
use App\Models\Application;
use App\Models\ApplicationDeploymentQueue;
use App\Traits\AuditsApplicationSettings;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Validate;
use Livewire\Component;

class Rollback extends Component
{
    use AuditsApplicationSettings;
    use AuthorizesRequests;

    public Application $application;

    public $images = [];

    /** @var list<array<string, mixed>> The images as versions: the running one first, then the newest first, with their deployment. */
    public array $versions = [];

    public bool $loaded = false;

    public ?string $current = null;

    public array $parameters;

    #[Validate(['integer', 'min:0', 'max:100'])]
    public int $dockerImagesToKeep = 2;

    public bool $serverRetentionDisabled = false;

    public function mount()
    {
        $this->parameters = get_route_parameters();
        $this->dockerImagesToKeep = $this->application->settings->docker_images_to_keep ?? 2;
        $server = $this->application->destination->server;
        $this->serverRetentionDisabled = $server->settings->disable_application_image_retention ?? false;
    }

    public function saveSettings()
    {
        try {
            $this->authorize('update', $this->application);
            $this->validate();
            $this->application->settings->docker_images_to_keep = $this->dockerImagesToKeep;
            $this->saveApplicationSettingsWithAudit($this->application);
            $this->dispatch('success', 'Settings saved.');
        } catch (\Throwable $e) {
            return handleError($e, $this);
        }
    }

    public function rollbackImage($commit)
    {
        $this->authorize('deploy', $this->application);

        $commit = validateGitRef($commit, 'rollback commit');
        if (! GetRollbackImages::allows($this->application, $commit)) {
            $this->dispatch('error', 'Rollback did not start.', 'The commit is not a rollback image or a successful deployment of this application.');

            return;
        }

        $deployment_uuid = new_public_id();

        $result = queue_application_deployment(
            application: $this->application,
            deployment_uuid: $deployment_uuid,
            commit: $commit,
            rollback: true,
            force_rebuild: false,
        );

        if ($result['status'] === 'queue_full') {
            $this->dispatch('error', 'Deployment queue full', $result['message']);

            return;
        }

        return redirectRoute($this, 'project.application.deployment.show', [
            'project_uuid' => $this->parameters['project_uuid'],
            'application_uuid' => $this->parameters['application_uuid'],
            'deployment_uuid' => $deployment_uuid,
            'environment_uuid' => $this->parameters['environment_uuid'],
        ]);
    }

    /**
     * Each image with the deployment that built it (the newest deployment of its commit): its number, message, state.
     *
     * @return list<array<string, mixed>>
     */
    private function versionsOf(array $images): array
    {
        $tags = collect($images)->pluck('tag')->filter()->values();
        $numbers = DB::query()->fromSub($this->application->deployment_queue()->getQuery()->selectRaw('id, commit, row_number() over (order by id) as number'), 'numbered')
            ->whereIn('commit', $tags)->orderByDesc('id')->get()->unique('commit')->keyBy('commit');
        $deployments = ApplicationDeploymentQueue::query()->whereIn('id', $numbers->pluck('id'))->get(['id', 'deployment_uuid', 'commit', 'commit_message', 'status', 'created_at'])->keyBy('id');

        return collect($images)->map(function (array $image) use ($numbers, $deployments) {
            $tag = (string) $image['tag'];
            $row = $numbers->get($tag);
            $deployment = $row ? $deployments->get($row->id) : null;

            return [
                'tag' => $tag,
                'created_at' => $image['created_at'] ?? null,
                'is_current' => (bool) ($image['is_current'] ?? false),
                'source' => $image['source'] ?? 'local',
                'rollbackable' => (bool) preg_match('/^[0-9a-f]{7,128}$|^pr-\d+$/i', $tag),
                'message' => $deployment?->commitMessage() ? (string) str($deployment->commitMessage())->before("\n") : null,
                'number' => $row?->number,
                'deployment_uuid' => $deployment?->deployment_uuid,
            ];
        })->sortByDesc(fn (array $version) => [$version['is_current'] ? 1 : 0, (string) $version['created_at']])->values()->all();
    }

    public function loadImages($showToast = false)
    {
        $this->authorize('view', $this->application);

        try {
            ['current' => $this->current, 'images' => $this->images] = GetRollbackImages::run($this->application);
            $this->versions = $this->versionsOf($this->images);
            $this->loaded = true;
            $showToast && $this->dispatch('success', 'Images loaded.');

            return [];
        } catch (\Throwable $e) {
            return handleError($e, $this);
        }
    }
}
