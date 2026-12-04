<?php

namespace App\Actions\Server;

use App\Models\Server;
use Illuminate\Support\Str;
use Lorisleiva\Actions\Concerns\AsAction;
use Spatie\Activitylog\Contracts\Activity;

/**
 * Removes packages that nothing needs anymore, and old kernels. The package managers keep the running kernel.
 * With package names (apt only): removes only these; the caller passes names from the last check
 * (CheckUpdates::parseAptAutoremove()), so nothing depends on them.
 */
class RemoveUnusedPackages
{
    use AsAction;

    public string $jobQueue = 'high';

    /**
     * @param  list<string>  $packages  Packages to remove; empty: all unused packages.
     */
    public function handle(Server $server, ?string $packageManager, array $packages = []): Activity|array
    {
        $packages = array_values(array_unique($packages));
        foreach ($packages as $package) {
            if (! is_string($package) || ! preg_match('/^[a-zA-Z0-9][a-zA-Z0-9._+:-]*$/', $package)) {
                return ['error' => 'Invalid package name.'];
            }
        }
        $commands = $packages === [] ? self::commands($packageManager) : self::removeCommands($packageManager, $packages);
        if ($commands === null) {
            return ['error' => 'Coolify cannot remove unused packages on this operating system.'];
        }
        if ($server->serverStatus() === false) {
            return ['error' => 'Server is not reachable or not ready.'];
        }

        $updateId = (string) Str::uuid();
        $user = auth()->user();

        return remote_process($commands, $server, type_uuid: $updateId, callEventOnFinish: 'ServerPackagesUpdateFinished', callEventData: [
            'update_id' => $updateId,
            'server_uuid' => $server->uuid,
            'packages' => $packages,
            'action' => 'remove_unused',
            'package_manager' => $packageManager,
            'actor_id' => $user?->id,
            'actor_name' => $user?->name,
            'actor_email' => $user?->email,
        ]);
    }

    /**
     * apt only: the other package managers do not list their unused packages.
     *
     * @param  list<string>  $packages
     * @return list<string>|null
     */
    public static function removeCommands(?string $packageManager, array $packages): ?array
    {
        return $packageManager === 'apt'
            ? ['env DEBIAN_FRONTEND=noninteractive apt-get -y remove '.implode(' ', array_map('escapeshellarg', $packages))]
            : null;
    }

    public static function supports(?string $packageManager): bool
    {
        return self::commands($packageManager) !== null;
    }

    /**
     * apt autoremove also removes old kernels. dnf autoremove does not, so old install-only packages (kernels) are
     * removed separately; dnf fails when there are none. zypper removes old kernels with purge-kernels.
     *
     * @return list<string>|null Null when the package manager is not supported.
     */
    public static function commands(?string $packageManager): ?array
    {
        return match ($packageManager) {
            'apt' => ['env DEBIAN_FRONTEND=noninteractive apt-get -y autoremove'],
            'dnf' => ['dnf autoremove -y', "sh -c 'dnf remove -y --oldinstallonly || true'"],
            'zypper' => ['zypper --non-interactive purge-kernels'],
            default => null,
        };
    }
}
