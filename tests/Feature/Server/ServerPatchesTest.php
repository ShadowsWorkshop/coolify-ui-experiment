<?php

use App\Actions\Server\CheckUpdates;
use App\Actions\Server\ConfigureAutomaticSecurityUpdates;
use App\Actions\Server\RebootServer;
use App\Actions\Server\RemoveUnusedPackages;
use App\Actions\Server\UpdatePackage;
use App\Events\ServerPackagesUpdateFinished;
use App\Events\ServerPatchCheckFinished;
use App\Jobs\ServerManagerJob;
use App\Jobs\ServerPatchCheckJob;
use App\Jobs\ServerSystemUpdateJob;
use App\Livewire\Server\Security\Automation;
use App\Livewire\Server\Security\Patches;
use App\Models\AuditEvent;
use App\Models\InstanceSettings;
use App\Models\PrivateKey;
use App\Models\Server;
use App\Models\Team;
use App\Models\User;
use App\Notifications\Server\ServerPatchCheck;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

beforeEach(function () {
    Server::flushIdentityMap();
    Storage::fake('ssh-keys');
    $this->withoutVite();
    InstanceSettings::forceCreate(['id' => 0]);

    $this->team = Team::factory()->create();
    $this->admin = User::factory()->create();
    $this->team->members()->attach($this->admin, ['role' => 'admin']);
    $this->server = Server::factory()->create([
        'team_id' => $this->team->id,
        'private_key_id' => PrivateKey::factory()->create(['team_id' => $this->team->id])->id,
    ]);
    $this->server->settings->forceFill(['is_reachable' => true, 'is_usable' => true])->saveQuietly();
});

function patchesTestResult(int $updates = 1): array
{
    return [
        'osId' => 'ubuntu',
        'package_manager' => 'apt',
        'total_updates' => $updates,
        'updates' => array_slice([
            ['package' => 'openssl', 'current_version' => '3.0.13-0ubuntu3.1', 'new_version' => '3.0.13-0ubuntu3.4', 'architecture' => 'amd64', 'repository' => 'noble-updates,noble-security'],
            ['package' => 'curl', 'current_version' => '8.5.0-2ubuntu10.1', 'new_version' => '8.5.0-2ubuntu10.6', 'architecture' => 'amd64', 'repository' => 'noble-updates'],
        ], 0, $updates),
    ];
}

function runPatchesTestJob(Server $server, bool $manual = false): void
{
    (new ServerPatchCheckJob($server->fresh(), $manual))->handle();
}

describe('patch check job', function () {
    beforeEach(function () {
        Notification::fake();
        Event::fake([ServerPatchCheckFinished::class]);
        $this->team->emailNotificationSettings()->update(['use_instance_email_settings' => true, 'server_patch_email_notifications' => true]);
    });

    it('saves the result, clears the running flag, and broadcasts to the server team', function () {
        CheckUpdates::shouldRun()->andReturn(patchesTestResult(2));
        Cache::put(ServerPatchCheckJob::runningCacheKey($this->server), true);

        runPatchesTestJob($this->server, manual: true);

        $settings = $this->server->settings->fresh();
        expect($settings->patch_check_result['total_updates'])->toBe(2)
            ->and($settings->patch_check_result['updates'][0]['package'])->toBe('openssl')
            ->and($settings->patch_check_error)->toBeNull()
            ->and($settings->patch_checked_at)->not->toBeNull()
            ->and(Cache::has(ServerPatchCheckJob::runningCacheKey($this->server)))->toBeFalse();
        Event::assertDispatched(ServerPatchCheckFinished::class, fn ($event) => $event->teamId === $this->team->id && $event->serverUuid === $this->server->uuid);
        Notification::assertNothingSent();
    });

    it('notifies about available updates on a scheduled check', function () {
        CheckUpdates::shouldRun()->andReturn(patchesTestResult());

        runPatchesTestJob($this->server);

        Notification::assertSentTo($this->team, ServerPatchCheck::class);
    });

    it('installs all updates right after a scheduled check when that is on, not after a manual one', function () {
        Queue::fake();
        CheckUpdates::shouldRun()->andReturn(patchesTestResult());
        $this->server->settings->forceFill(['is_auto_system_updates_enabled' => true, 'auto_system_updates_schedule' => 'after-check'])->saveQuietly();

        runPatchesTestJob($this->server, manual: true);
        Queue::assertNotPushed(ServerSystemUpdateJob::class);

        runPatchesTestJob($this->server);
        Queue::assertPushed(ServerSystemUpdateJob::class, fn ($job) => $job->server->is($this->server));
    });

    it('runs the full update from the system update job, only while it is on', function () {
        $this->server->settings->forceFill(['patch_check_result' => patchesTestResult(), 'patch_checked_at' => now()])->saveQuietly();
        $activity = Activity::query()->create(['log_name' => 'default', 'description' => '', 'properties' => []]);
        UpdatePackage::shouldRun()->once()->withArgs(fn (...$args) => ($args['all'] ?? $args[4] ?? false) === true)->andReturn($activity);

        (new ServerSystemUpdateJob($this->server->fresh()))->handle();

        $this->server->settings->forceFill(['is_auto_system_updates_enabled' => true])->saveQuietly();
        (new ServerSystemUpdateJob($this->server->fresh()))->handle();

        expect(AuditEvent::query()->where('event', 'automation.server.system_updates_started')->sole()->metadata['result'])->toBe('started');
    });

    it('sends the failure notification only when the check changes from ok to error', function () {
        CheckUpdates::shouldRun()->andReturn(
            ['osId' => 'ubuntu', 'package_manager' => 'apt', 'error' => 'apt is locked'],
            ['osId' => 'ubuntu', 'package_manager' => 'apt', 'error' => 'apt is locked'],
            patchesTestResult(0),
            ['osId' => 'ubuntu', 'package_manager' => 'apt', 'error' => 'apt is locked again'],
        );

        runPatchesTestJob($this->server);
        runPatchesTestJob($this->server);
        expect($this->server->settings->fresh()->patch_check_error)->toBe('apt is locked');
        Notification::assertSentToTimes($this->team, ServerPatchCheck::class, 1);

        runPatchesTestJob($this->server);
        expect($this->server->settings->fresh()->patch_check_error)->toBeNull();

        runPatchesTestJob($this->server);
        Notification::assertSentToTimes($this->team, ServerPatchCheck::class, 2);
    });

    it('saves an error for a manual check of a server that is not functional', function () {
        $this->server->settings->forceFill(['is_reachable' => false])->saveQuietly();
        CheckUpdates::shouldRun()->never();

        runPatchesTestJob($this->server, manual: true);

        expect($this->server->settings->fresh()->patch_check_error)->toBe('Server is not reachable or not ready.');
        Event::assertDispatched(ServerPatchCheckFinished::class);
    });
});

describe('check frequency', function () {
    it('uses the server frequency instead of the weekly default', function () {
        $default = ServerManagerJob::patchCheckCron($this->server);
        expect($default)->toEndWith('* * 0');

        $this->server->settings->forceFill(['patch_check_frequency' => 'daily'])->saveQuietly();
        expect(ServerManagerJob::patchCheckCron($this->server->fresh()))->toBe('0 0 * * *');

        $this->server->settings->forceFill(['patch_check_frequency' => '30 3 * * 1'])->saveQuietly();
        expect(ServerManagerJob::patchCheckCron($this->server->fresh()))->toBe('30 3 * * 1');
    });

    it('accepts presets and cron expressions that run at most once per hour', function (string $frequency, bool $valid) {
        expect(Automation::isValidPatchCheckFrequency($frequency))->toBe($valid);
    })->with([
        ['daily', true],
        ['hourly', true],
        ['0 3 * * *', true],
        ['every_minute', false],
        ['*/30 * * * *', false],
        ['not a cron', false],
    ]);

    it('saves a valid frequency and rejects an invalid one', function () {
        $this->actingAs($this->admin);
        session(['currentTeam' => $this->team]);

        Livewire::test(Automation::class, ['server_uuid' => $this->server->uuid])
            ->assertSet('frequency', '')
            ->set('frequency', 'daily')
            ->call('submit')
            ->assertDispatched('success')
            ->set('frequency', 'custom')->set('cron', '* * * * *')
            ->call('submit')
            ->assertDispatched('error');

        expect($this->server->settings->fresh()->patch_check_frequency)->toBe('daily');

        Livewire::test(Automation::class, ['server_uuid' => $this->server->uuid])
            ->assertSet('frequency', 'daily')
            ->set('frequency', 'custom')->set('cron', '30 4 * * 1')
            ->call('submit')
            ->assertDispatched('success')
            ->assertSee('Check for updates');

        expect($this->server->settings->fresh()->patch_check_frequency)->toBe('30 4 * * 1');
        Livewire::test(Automation::class, ['server_uuid' => $this->server->uuid])->assertSet('frequency', 'custom')->assertSet('cron', '30 4 * * 1');
    });
});

describe('patches page', function () {
    beforeEach(function () {
        Queue::fake();
    });

    it('shows the saved result of the last check', function () {
        $this->server->settings->forceFill(['patch_check_result' => patchesTestResult(2), 'patch_checked_at' => now()->subHour()])->saveQuietly();
        $this->actingAs($this->admin);
        session(['currentTeam' => $this->team]);

        Livewire::test(Patches::class, ['server_uuid' => $this->server->uuid])
            ->assertSee('1 hour ago')
            ->assertSee('openssl')
            ->assertSee('8.5.0-2ubuntu10.6');
    });

    it('queues the check for an admin and shows the progress', function () {
        $this->actingAs($this->admin);
        session(['currentTeam' => $this->team]);

        Livewire::test(Patches::class, ['server_uuid' => $this->server->uuid])
            ->call('checkForUpdates')
            ->assertSet('checking', true)
            ->assertSee('Checking for updates…');

        Queue::assertPushed(ServerPatchCheckJob::class, fn ($job) => $job->manual && $job->server->is($this->server));
    });

    it('refreshes from the saved result when the check finishes', function () {
        $this->actingAs($this->admin);
        session(['currentTeam' => $this->team]);
        $component = Livewire::test(Patches::class, ['server_uuid' => $this->server->uuid])->call('checkForUpdates');

        $this->server->settings->forceFill(['patch_check_result' => patchesTestResult(), 'patch_checked_at' => now()])->saveQuietly();
        Cache::forget(ServerPatchCheckJob::runningCacheKey($this->server));

        $component->call('patchCheckFinished', ['serverUuid' => $this->server->uuid])
            ->assertSet('checking', false)
            ->assertSee('openssl');
    });

    it('shows held back updates apart from the updates and does not update them', function () {
        $result = [...patchesTestResult(0), 'held_updates' => [
            ['package' => 'cloud-init', 'current_version' => '25.1.4-0ubuntu0~24.04.1', 'new_version' => '26.2-0ubuntu1~24.04.2', 'architecture' => 'all', 'repository' => 'noble-updates', 'held_reason' => 'phased'],
            ['package' => 'tzdata', 'current_version' => '2025b-0ubuntu0.24.04', 'new_version' => '2025b-0ubuntu0.24.04.1', 'architecture' => 'all', 'repository' => 'noble-updates', 'held_reason' => 'held'],
        ]];
        $this->server->settings->forceFill(['patch_check_result' => $result, 'patch_checked_at' => now()])->saveQuietly();
        $this->actingAs($this->admin);
        session(['currentTeam' => $this->team]);

        Livewire::test(Patches::class, ['server_uuid' => $this->server->uuid])
            ->assertSee('Nothing to update')
            ->assertSee('2 updates are held back on the server')
            ->assertSee('Held back: phased rollout')
            ->assertSee('Held back on the server')
            ->assertDontSee('id="select-package-tzdata"', false)
            ->assertSee('26.2-0ubuntu1~24.04.2')
            ->assertSee('2025b-0ubuntu0.24.04.1')
            ->call('updatePackage', 'tzdata')
            ->assertDispatched('error', message: 'This package has no update in the last check.');
    });

    it('updates only a package from the saved result', function () {
        $this->actingAs($this->admin);
        session(['currentTeam' => $this->team]);
        $this->server->settings->forceFill(['patch_check_result' => patchesTestResult(), 'patch_checked_at' => now()])->saveQuietly();

        Livewire::test(Patches::class, ['server_uuid' => $this->server->uuid])
            ->call('updatePackage', 'curl; reboot')
            ->assertDispatched('error', message: 'This package has no update in the last check.');
    });

    it('keeps the selected packages when the update does not start, and clears them when it starts', function () {
        $this->actingAs($this->admin);
        session(['currentTeam' => $this->team]);
        $this->server->settings->forceFill(['patch_check_result' => patchesTestResult(2), 'patch_checked_at' => now()])->saveQuietly();
        $activity = Activity::query()->create(['log_name' => 'default', 'description' => '', 'properties' => []]);
        UpdatePackage::shouldRun()->twice()->andReturn(['error' => 'Server is not reachable.'], $activity);

        Livewire::test(Patches::class, ['server_uuid' => $this->server->uuid])
            ->set('selectedPackages', ['openssl', 'curl'])
            ->call('updateSelectedPackages')
            ->assertDispatched('error', message: 'Server is not reachable.')
            ->assertSet('selectedPackages', ['openssl', 'curl'])
            ->call('updateSelectedPackages')
            ->assertDispatched('activityMonitor', $activity->id)
            ->assertSet('selectedPackages', []);
    });
});

describe('patches authorization', function () {
    beforeEach(function () {
        Queue::fake();
        $this->member = User::factory()->create();
        $this->team->members()->attach($this->member, ['role' => 'member']);
    });

    it('does not let a member open the page', function () {
        $this->actingAs($this->member);
        session(['currentTeam' => $this->team]);

        Livewire::test(Patches::class, ['server_uuid' => $this->server->uuid])->assertForbidden();
    });

    it('does not show a server of another team', function () {
        $otherTeam = Team::factory()->create();
        $this->admin->teams()->attach($otherTeam, ['role' => 'owner']);
        $this->actingAs($this->admin);
        session(['currentTeam' => $otherTeam]);

        expect(fn () => Livewire::test(Patches::class, ['server_uuid' => $this->server->uuid]))->toThrow(ModelNotFoundException::class);
    });

    it('uses the role in the server team after the session switches to a team the user owns', function () {
        $otherTeam = Team::factory()->create();
        $this->member->teams()->attach($otherTeam, ['role' => 'owner']);
        $this->member->teams()->updateExistingPivot($this->team->id, ['role' => 'admin']);
        $this->actingAs($this->member);
        session(['currentTeam' => $this->team]);

        $component = Livewire::test(Patches::class, ['server_uuid' => $this->server->uuid]);

        // The user is now only a member of the server team, but owns the session team.
        $this->member->teams()->updateExistingPivot($this->team->id, ['role' => 'member']);
        $this->member->unsetRelation('teams');
        session(['currentTeam' => $otherTeam]);

        $component->call('checkForUpdates')->assertDispatched('error');

        Queue::assertNothingPushed();
        expect($this->server->settings->fresh()->patch_check_frequency)->toBeNull();
    });
});

it('runs a new check when a package update finishes', function () {
    Queue::fake();

    ServerPackagesUpdateFinished::dispatch(['server_uuid' => $this->server->uuid, 'packages' => ['curl']]);

    Queue::assertPushed(ServerPatchCheckJob::class, fn ($job) => $job->manual && $job->server->is($this->server));
    expect(Cache::has(ServerPatchCheckJob::runningCacheKey($this->server)))->toBeTrue();
});

describe('security, reboot, and risk', function () {
    beforeEach(function () {
        Queue::fake();
        $this->actingAs($this->admin);
        session(['currentTeam' => $this->team]);
    });

    it('shows security updates, risky packages, and the reboot action', function () {
        $result = (new CheckUpdates)->addUpdateDetails([
            'osId' => 'ubuntu', 'package_manager' => 'apt', 'total_updates' => 2,
            'updates' => [
                ['package' => 'curl', 'new_version' => '8.5.0-2ubuntu10.6', 'repository' => 'noble-updates'],
                ['package' => 'docker-ce', 'new_version' => '5:28.0.0-1', 'repository' => 'noble-security'],
            ],
        ], 'apt');
        $result['reboot_required'] = true;
        $this->server->settings->forceFill(['patch_check_result' => $result, 'patch_checked_at' => now()])->saveQuietly();

        Livewire::test(Patches::class, ['server_uuid' => $this->server->uuid])
            ->assertSee('Action required')
            ->assertSee('1 security update waiting')
            ->assertSee('Reboot needed')
            ->assertSee('Reboot server')
            ->assertSee('Available updates')
            ->assertSee('Docker restarts: every container on this server stops and starts again.')
            ->assertSee(CheckUpdates::IMPACT_LABELS['docker'])
            ->assertSeeInOrder(['docker-ce', 'curl']);
    });

    it('builds the update plan from the selection', function () {
        $result = (new CheckUpdates)->addUpdateDetails([
            'osId' => 'debian', 'package_manager' => 'apt', 'total_updates' => 3,
            'updates' => [
                ['package' => 'curl', 'new_version' => '7.88.1-10+deb12u15', 'repository' => 'oldstable'],
                ['package' => 'openssh-server', 'new_version' => '1:9.2p1-2+deb12u10', 'repository' => 'oldstable-security'],
                ['package' => 'libc6', 'new_version' => '2.36-9+deb12u14', 'repository' => 'oldstable'],
            ],
        ], 'apt');
        $result['reboot_required'] = false;
        $this->server->settings->forceFill(['patch_check_result' => $result, 'patch_checked_at' => now()])->saveQuietly();

        Livewire::test(Patches::class, ['server_uuid' => $this->server->uuid])
            ->assertSee('1 with security fixes')
            ->assertSee('The SSH server restarts.')
            ->assertSee('The server needs a reboot to apply libc6.')
            ->assertSee('Update all')
            ->assertDontSee('upl-step', false)
            ->assertSee('Automatic security updates are off')
            ->assertSee(route('server.security.automation', ['server_uuid' => $this->server->uuid]), false)
            ->assertSee('data-type="security"', false)
            ->assertSee('data-type="normal"', false)
            ->assertSee('Update now')
            ->set('selectedPackages', ['curl'])
            ->assertSee('Nothing restarts, and no reboot is needed.')
            ->assertSee('Update 1 selected')
            ->set('kind', 'restart')
            ->assertSee('data-package="openssh-server"', false)
            ->assertSee('data-package="libc6"', false)
            ->assertDontSee('data-package="curl"', false)
            ->set('kind', 'security')
            ->assertSee('data-package="openssh-server"', false)
            ->assertDontSee('data-package="libc6"', false);
    });

    it('shows the unused packages and the history with the runs of Coolify', function () {
        $activity = Activity::query()->create(['log_name' => 'default', 'description' => '', 'properties' => ['server_uuid' => $this->server->uuid]]);
        $other = Activity::query()->create(['log_name' => 'default', 'description' => '', 'properties' => ['server_uuid' => 'another-server']]);
        $result = [...patchesTestResult(1), 'unused' => ['criu', 'libnet1'], 'history' => [
            ['at' => now()->subMinutes(10)->toIso8601ZuluString(), 'source' => 'coolify', 'command' => null, 'user' => null, 'counts' => ['upgrade' => 1],
                'packages' => [['package' => 'openssl', 'action' => 'upgrade', 'from' => '3.0.13-0ubuntu3.1', 'to' => '3.0.13-0ubuntu3.4']], 'error' => null],
            ['at' => now()->subDay()->toIso8601ZuluString(), 'source' => 'automatic', 'command' => null, 'user' => null, 'counts' => ['upgrade' => 2, 'install' => 1],
                'packages' => [['package' => 'tzdata', 'action' => 'upgrade', 'from' => 'a', 'to' => 'b']], 'error' => null],
            ['at' => now()->subDays(2)->toIso8601ZuluString(), 'source' => 'command', 'command' => 'apt-get install -y fail2ban', 'user' => null, 'counts' => ['install' => 3],
                'packages' => [], 'error' => null],
        ]];
        $this->server->settings->forceFill(['patch_check_result' => $result, 'patch_checked_at' => now()])->saveQuietly();
        $run = fn (array $metadata, $at) => AuditEvent::query()->create([
            'team_id' => $this->team->id, 'event' => 'ui.server.packages_update_finished', 'source' => 'ui', 'actor_type' => 'system', 'description' => 'Package update finished', 'action' => 'packages_update_finished', 'level' => 'info',
            'resource_type' => 'server', 'resource_uuid' => $this->server->uuid, 'metadata' => $metadata, 'created_at' => $at,
        ]);
        $run(['packages' => ['openssl'], 'result' => 'success', 'activity_id' => $activity->id, 'actor_name' => 'Ada'], now()->subMinutes(9));
        $run(['packages' => 'all', 'result' => 'failed', 'activity_id' => $activity->id, 'actor_name' => 'Grace'], now()->subHours(3));

        Livewire::test(Patches::class, ['server_uuid' => $this->server->uuid])
            ->assertSee('Remove all 2')
            ->assertSee('2 unused packages')
            ->assertSeeInOrder(['criu', 'libnet1'])
            ->assertSeeInOrder(['Updated 1 package', 'Coolify · Ada', 'Update all packages', 'Coolify · Grace', 'Failed', 'Updated 2 and installed 1 package', 'Automatic updates', 'Installed 3 packages', 'Command'])
            ->assertSee('apt-get install -y fail2ban')
            ->call('showLog', $activity->id)
            ->assertDispatched('activityMonitor', $activity->id)
            ->call('showLog', $other->id)
            ->assertDispatched('error', message: 'The log of this run is no longer kept.');
    });

    it('removes one, the selected or all unused packages, only those of the last check', function () {
        $this->server->settings->forceFill(['patch_check_result' => [...patchesTestResult(0), 'unused' => [
            ['package' => 'criu', 'version' => '3.17.1-2+deb12u2'], ['package' => 'libnet1', 'version' => '1.1.6+dfsg-3.2'],
        ]], 'patch_checked_at' => now()])->saveQuietly();
        $activity = Activity::query()->create(['log_name' => 'default', 'description' => '', 'properties' => []]);
        RemoveUnusedPackages::shouldRun()->once()->withArgs(fn ($server, $packageManager, $packages) => $packages === ['criu'])->andReturn($activity);
        RemoveUnusedPackages::shouldRun()->once()->withArgs(fn ($server, $packageManager, $packages) => $packages === ['criu', 'libnet1'])->andReturn($activity);

        Livewire::test(Patches::class, ['server_uuid' => $this->server->uuid])
            ->assertSee('data-unused="libnet1"', false)
            ->call('removeUnusedPackage', 'criu')
            ->assertDispatched('activityMonitor', $activity->id)
            ->call('removeUnusedPackage', 'curl; reboot')
            ->assertDispatched('error', message: 'These packages are not unused in the last check.')
            ->call('toggleAllUnused')
            ->assertSet('selectedUnused', ['criu', 'libnet1'])
            ->assertSee('Remove 2 selected')
            ->call('removeSelectedUnused')
            ->assertSet('selectedUnused', []);

        expect(RemoveUnusedPackages::removeCommands('apt', ['criu', 'libnet1']))->toBe(["env DEBIAN_FRONTEND=noninteractive apt-get -y remove 'criu' 'libnet1'"])
            ->and(RemoveUnusedPackages::removeCommands('dnf', ['criu']))->toBeNull();
    });

    it('ignores an item of Action required, also for the server Overview', function () {
        $this->server->settings->forceFill(['patch_check_result' => [...patchesTestResult(0), 'reboot_required' => true], 'patch_checked_at' => now()])->saveQuietly();

        Livewire::test(Patches::class, ['server_uuid' => $this->server->uuid])
            ->assertSee('data-attention="reboot"', false)
            ->call('ignoreAttention', 'reboot')
            ->assertSee('data-ignored="reboot"', false)
            ->call('restoreAttention', 'reboot')
            ->assertSee('data-attention="reboot"', false);
    });

    it('reboots the server for an admin and checks it again later', function () {
        RebootServer::shouldRun()->once()->with(Mockery::on(fn ($server) => $server->is($this->server)));

        Livewire::test(Patches::class, ['server_uuid' => $this->server->uuid])
            ->call('rebootServer')
            ->assertDispatched('success');
    });

    it('does not let a member of the server team reboot after the session switches to a team the user owns', function () {
        $user = User::factory()->create();
        $this->team->members()->attach($user, ['role' => 'admin']);
        $otherTeam = Team::factory()->create();
        $user->teams()->attach($otherTeam, ['role' => 'owner']);
        $this->actingAs($user);
        $component = Livewire::test(Patches::class, ['server_uuid' => $this->server->uuid]);

        $user->teams()->updateExistingPivot($this->team->id, ['role' => 'member']);
        $user->unsetRelation('teams');
        session(['currentTeam' => $otherTeam]);
        RebootServer::shouldRun()->never();

        $component->call('rebootServer')->assertDispatched('error');
    });

    it('does not reboot a server that another instance manages', function () {
        $this->server->forceFill(['server_metadata' => ['transfer' => ['status' => 'transferred']]])->saveQuietly();

        expect(fn () => RebootServer::run($this->server->fresh()))->toThrow(RuntimeException::class, 'managed by another Coolify instance');
    });

    it('marks the risky packages in the notification', function () {
        $result = (new CheckUpdates)->addUpdateDetails(['updates' => [
            ['package' => 'linux-image-6.8.0-45-generic', 'repository' => 'noble-security', 'current_version' => '1', 'new_version' => '2', 'architecture' => 'amd64'],
            ['package' => 'curl', 'repository' => 'noble-updates', 'current_version' => '1', 'new_version' => '2', 'architecture' => 'amd64'],
        ]], 'apt');

        $payload = (new ServerPatchCheck($this->server, [...$result, 'total_updates' => 2, 'reboot_required' => true]))->toWebhook();

        expect($payload['critical_packages_count'])->toBe(1)
            ->and($payload['security_updates'])->toBe(1)
            ->and($payload['reboot_required'])->toBeTrue();
    });
});

describe('automatic security updates', function () {
    beforeEach(function () {
        Queue::fake();
        $this->actingAs($this->admin);
        session(['currentTeam' => $this->team]);
        $this->server->settings->forceFill(['patch_check_result' => patchesTestResult(0), 'patch_checked_at' => now()])->saveQuietly();
    });

    it('turns automatic security updates on and off with the saved time', function () {
        $this->server->settings->forceFill(['auto_security_updates_time' => '04:30'])->saveQuietly();
        ConfigureAutomaticSecurityUpdates::shouldRun()->once()
            ->with(Mockery::on(fn ($server) => $server->is($this->server)), 'apt', true, '04:30', false, false);
        ConfigureAutomaticSecurityUpdates::shouldRun()->once()
            ->with(Mockery::on(fn ($server) => $server->is($this->server)), 'apt', false, '04:30', false, false);

        $component = Livewire::test(Automation::class, ['server_uuid' => $this->server->uuid])
            ->assertSee('Turn on automatic security updates?')
            ->assertSee('A kernel fix waits for a reboot')
            ->call('toggleAutomaticSecurityUpdates')
            ->assertDispatched('success')
            ->assertSet('autoSecurityUpdates', true);
        expect($this->server->settings->fresh()->is_auto_security_updates_enabled)->toBeTrue();

        $component->call('toggleAutomaticSecurityUpdates')->assertSet('autoSecurityUpdates', false);
        expect($this->server->settings->fresh()->is_auto_security_updates_enabled)->toBeFalse();
    });

    it('does not let the client turn on automatic updates without the confirmed action', function () {
        ConfigureAutomaticSecurityUpdates::shouldRun()->never();

        expect(fn () => Livewire::test(Automation::class, ['server_uuid' => $this->server->uuid])->set('autoSecurityUpdates', true))
            ->toThrow(CannotUpdateLockedPropertyException::class);
    });

    it('applies a new maintenance window only when automatic updates are on', function () {
        ConfigureAutomaticSecurityUpdates::shouldRun()->once()
            ->with(Mockery::on(fn ($server) => $server->is($this->server)), 'apt', true, '05:00', false, false);

        Livewire::test(Automation::class, ['server_uuid' => $this->server->uuid])
            ->set('autoSecurityUpdatesTime', '04:00')
            ->call('submit')
            ->assertDispatched('success');
        expect($this->server->settings->fresh()->auto_security_updates_time)->toBe('04:00');

        $this->server->settings->forceFill(['is_auto_security_updates_enabled' => true])->saveQuietly();
        Livewire::test(Automation::class, ['server_uuid' => $this->server->uuid])
            ->set('autoSecurityUpdatesTime', '05:00')
            ->call('submit')
            ->assertDispatched('success');
        expect($this->server->settings->fresh()->auto_security_updates_time)->toBe('05:00');
    });

    it('turns on automatic updates with the time in the field, also when it is not saved yet', function () {
        ConfigureAutomaticSecurityUpdates::shouldRun()->once()
            ->with(Mockery::on(fn ($server) => $server->is($this->server)), 'apt', true, '05:45', false, false);

        Livewire::test(Automation::class, ['server_uuid' => $this->server->uuid])
            ->set('autoSecurityUpdatesTime', '05:45')
            ->call('toggleAutomaticSecurityUpdates')
            ->assertDispatched('success');

        expect($this->server->settings->fresh())
            ->is_auto_security_updates_enabled->toBeTrue()
            ->auto_security_updates_time->toBe('05:45');
    });

    it('keeps the setting off when the server commands fail', function () {
        ConfigureAutomaticSecurityUpdates::shouldRun()->once()->andThrow(new RuntimeException('apt-get failed'));

        Livewire::test(Automation::class, ['server_uuid' => $this->server->uuid])
            ->call('toggleAutomaticSecurityUpdates')
            ->assertDispatched('error')
            ->assertSet('autoSecurityUpdates', false);

        expect($this->server->settings->fresh()->is_auto_security_updates_enabled)->toBeFalse();
    });

    it('shows that other package managers are not supported', function () {
        $this->server->settings->forceFill(['patch_check_result' => [...patchesTestResult(0), 'package_manager' => 'pacman']])->saveQuietly();
        ConfigureAutomaticSecurityUpdates::shouldRun()->never();

        Livewire::test(Automation::class, ['server_uuid' => $this->server->uuid])
            ->assertSee('This server uses pacman: Coolify checks for updates')
            ->assertDontSee('Turn on automatic security updates?')
            ->call('toggleAutomaticSecurityUpdates')
            ->assertDispatched('error');
    });

    it('turns on the reboot and the Docker fixes, only while the security updates are on', function () {
        ConfigureAutomaticSecurityUpdates::shouldRun()->once()
            ->with(Mockery::on(fn ($server) => $server->is($this->server)), 'apt', true, '03:00', true, false);
        ConfigureAutomaticSecurityUpdates::shouldRun()->once()
            ->with(Mockery::on(fn ($server) => $server->is($this->server)), 'apt', true, '03:00', true, true);

        Livewire::test(Automation::class, ['server_uuid' => $this->server->uuid])
            ->assertSee('off · fixes wait for you')
            ->call('toggleAutoReboot')
            ->assertDispatched('error');
        expect($this->server->settings->fresh()->is_auto_reboot_enabled)->toBeFalse();

        $this->server->settings->forceFill(['is_auto_security_updates_enabled' => true])->saveQuietly();
        Livewire::test(Automation::class, ['server_uuid' => $this->server->uuid])
            ->assertSee('Reboot after a kernel fix?')
            ->assertSee('Allow fixes that restart Docker?')
            ->assertSee('skipped · install by hand')
            ->call('toggleAutoReboot')
            ->assertSet('autoReboot', true)
            ->call('toggleDockerUpdates')
            ->assertSet('dockerUpdates', true)
            ->assertSee('Docker restarts');

        expect($this->server->settings->fresh())
            ->is_auto_reboot_enabled->toBeTrue()
            ->is_auto_docker_updates_enabled->toBeTrue();
    });

    it('installs all updates on a schedule or right after a scheduled check, and checks at the chosen time', function () {
        ConfigureAutomaticSecurityUpdates::shouldRun()->never();

        Livewire::test(Automation::class, ['server_uuid' => $this->server->uuid])
            ->assertSee('off · your team is told')
            ->assertSee('Install all updates automatically?')
            ->call('toggleSystemUpdates')
            ->assertSet('systemInstall', true)
            ->call('saveSystemWhen', 'sunday')
            ->assertSet('systemWhen', 'sunday')
            ->call('saveSystemWhen', 'hourly')
            ->assertDispatched('error')
            ->call('saveCheckTime', '05:30')
            ->assertSet('checkTime', '05:30');

        $server = $this->server->fresh();
        expect(ServerManagerJob::systemUpdateCron($server))->toBe('0 4 * * 0')
            ->and(ServerManagerJob::patchCheckCron($server))->toBe('30 5 * * 0');

        $server->settings->forceFill(['patch_check_frequency' => 'daily', 'auto_system_updates_schedule' => 'after-check'])->saveQuietly();
        $server = $server->fresh();
        expect(ServerManagerJob::patchCheckCron($server))->toBe('30 5 * * *')
            ->and(ServerManagerJob::systemUpdateCron($server))->toBeNull();

        // A custom cron keeps its own time.
        $server->settings->forceFill(['patch_check_frequency' => '15 2 * * 3'])->saveQuietly();
        expect(ServerManagerJob::patchCheckCron($server->fresh()))->toBe('15 2 * * 3');
    });

    it('saves the check frequency and the time from their dropdowns', function () {
        ConfigureAutomaticSecurityUpdates::shouldRun()->never();

        Livewire::test(Automation::class, ['server_uuid' => $this->server->uuid])
            ->call('saveFrequency', 'daily')
            ->assertDispatched('success')
            ->call('saveFrequency', 'custom')
            ->assertSee('Cron expression')
            ->call('saveTime', '04:30')
            ->assertDispatched('error');
        expect($this->server->settings->fresh()->patch_check_frequency)->toBe('daily');

        Livewire::test(Automation::class, ['server_uuid' => $this->server->uuid])
            ->call('saveTime', '04:30')
            ->assertDispatched('success');
        expect($this->server->settings->fresh()->auto_security_updates_time)->toBe('04:30');
    });

    it('rejects an invalid maintenance window', function () {
        ConfigureAutomaticSecurityUpdates::shouldRun()->never();

        Livewire::test(Automation::class, ['server_uuid' => $this->server->uuid])
            ->set('autoSecurityUpdatesTime', '25:00')
            ->call('submit')
            ->assertDispatched('error');
    });

    it('does not let a member turn on automatic updates', function () {
        $member = User::factory()->create();
        $this->team->members()->attach($member, ['role' => 'admin']);
        $this->actingAs($member);
        $component = Livewire::test(Automation::class, ['server_uuid' => $this->server->uuid]);
        $member->teams()->updateExistingPivot($this->team->id, ['role' => 'member']);
        $member->unsetRelation('teams');
        ConfigureAutomaticSecurityUpdates::shouldRun()->never();

        $component->call('toggleAutomaticSecurityUpdates')->assertDispatched('error');
        expect($this->server->settings->fresh()->is_auto_security_updates_enabled)->toBeFalse();
    });
});

describe('audit trail', function () {
    beforeEach(function () {
        Queue::fake();
        $this->withoutDefer();
        $this->actingAs($this->admin);
        session(['currentTeam' => $this->team]);
        $this->server->settings->forceFill(['patch_check_result' => patchesTestResult(), 'patch_checked_at' => now()])->saveQuietly();
    });

    it('records who requested a package update', function () {
        $activity = Activity::query()->create(['log_name' => 'default', 'description' => '', 'properties' => []]);
        UpdatePackage::shouldRun()->once()->andReturn($activity);

        Livewire::test(Patches::class, ['server_uuid' => $this->server->uuid])->call('updatePackage', 'openssl');

        $event = AuditEvent::query()->where('event', 'ui.server.packages_update_requested')->sole();
        expect($event->actor_email)->toBe($this->admin->email)
            ->and($event->team_id)->toBe($this->team->id)
            ->and($event->resource_uuid)->toBe($this->server->uuid)
            ->and($event->metadata['packages'])->toBe(['openssl'])
            ->and($event->metadata['activity_id'])->toBe($activity->id);
    });

    it('records the result of a finished package update and checks the server again', function (string $status, string $result) {
        $activity = Activity::query()->create(['log_name' => 'default', 'description' => '', 'properties' => [
            'type_uuid' => 'update-1', 'status' => $status, 'exitCode' => $status === 'finished' ? 0 : 100,
        ]]);
        auth()->logout();

        ServerPackagesUpdateFinished::dispatch([
            'update_id' => 'update-1', 'server_uuid' => $this->server->uuid, 'packages' => [], 'package_manager' => 'apt',
            'actor_id' => $this->admin->id, 'actor_name' => $this->admin->name, 'actor_email' => $this->admin->email,
        ]);

        $event = AuditEvent::query()->where('event', 'ui.server.packages_update_finished')->sole();
        expect($event->actor_email)->toBe($this->admin->email)
            ->and($event->team_id)->toBe($this->team->id)
            ->and($event->metadata)->toMatchArray(['packages' => 'all', 'result' => $result, 'activity_id' => $activity->id]);
        Queue::assertPushed(ServerPatchCheckJob::class);
    })->with([
        ['finished', 'success'],
        ['error', 'failed'],
    ]);

    it('records a reboot and a failed reboot', function () {
        RebootServer::shouldRun()->once();
        Livewire::test(Patches::class, ['server_uuid' => $this->server->uuid])->call('rebootServer');

        RebootServer::shouldRun()->once()->andThrow(new RuntimeException('Server is not reachable or not ready.'));
        Livewire::test(Patches::class, ['server_uuid' => $this->server->uuid])->call('rebootServer');

        expect(AuditEvent::query()->where('event', 'ui.server.reboot_requested')->orderBy('id')->get()->map(fn ($event) => $event->metadata['result'])->all())
            ->toBe(['started', 'failed']);
    });

    it('records a change of the automatic security updates', function () {
        ConfigureAutomaticSecurityUpdates::shouldRun()->once();

        Livewire::test(Automation::class, ['server_uuid' => $this->server->uuid])
            ->call('toggleAutomaticSecurityUpdates');

        $event = AuditEvent::query()->where('event', 'ui.server.auto_security_updates_updated')->sole();
        expect($event->actor_email)->toBe($this->admin->email)
            ->and($event->metadata)->toMatchArray(['enabled' => true, 'time' => '03:00', 'package_manager' => 'apt', 'result' => 'success']);
    });
});
