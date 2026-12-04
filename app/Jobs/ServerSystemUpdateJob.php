<?php

namespace App\Jobs;

use App\Actions\Server\UpdatePackage;
use App\Models\Server;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;

/**
 * Installs all package updates of a server by itself (Security › Automation › System updates): right after a
 * scheduled check that found updates (ServerPatchCheckJob), or every Sunday or every day at 04:00 (ServerManagerJob).
 * The same update as "Update all" on the Updates page (App\Actions\Server\UpdatePackage), so it has the same log, the
 * same History entry and the same check afterwards (App\Listeners\FinishServerPackagesUpdate).
 */
class ServerSystemUpdateJob implements ShouldBeEncrypted, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 1;

    public function __construct(public Server $server)
    {
        $this->onQueue(maintenance_queue());
    }

    public function middleware(): array
    {
        return [(new WithoutOverlapping('server-system-update-'.$this->server->uuid))->expireAfter(3600)->dontRelease()];
    }

    public function handle(): void
    {
        $settings = $this->server->settings;
        if (! $settings->is_auto_system_updates_enabled || $this->server->isTransferredAway() || ! $this->server->isFunctional()) {
            return;
        }
        $packageManager = data_get($settings->patch_check_result, 'package_manager');
        $osId = data_get($settings->patch_check_result, 'osId');
        if (blank($packageManager) || blank($osId)) {
            return;
        }

        $activity = UpdatePackage::run(server: $this->server, osId: $osId, packages: [], packageManager: $packageManager, all: true);
        auditLog('automation.server.system_updates_started', [
            'team_id' => $this->server->team_id,
            'server_uuid' => $this->server->uuid,
            'server_name' => $this->server->name,
            'schedule' => $settings->auto_system_updates_schedule,
            'result' => is_array($activity) ? 'failed' : 'started',
            'error' => is_array($activity) ? ($activity['error'] ?? null) : null,
            'activity_id' => is_array($activity) ? null : $activity->id,
        ], is_array($activity) ? 'error' : 'info');
    }
}
