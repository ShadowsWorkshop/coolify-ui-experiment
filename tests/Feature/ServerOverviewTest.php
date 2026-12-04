<?php

use App\Enums\ProxyTypes;
use App\Livewire\Server\Overview;
use App\Models\AuditEvent;
use App\Models\DockerCleanupExecution;
use App\Models\InstanceSettings;
use App\Models\PrivateKey;
use App\Models\Server;
use App\Models\Team;
use App\Models\User;
use App\Support\ServerHealth;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    Queue::fake();
    InstanceSettings::unguarded(fn () => InstanceSettings::query()->create(['id' => 0]));

    $this->user = User::factory()->create();
    $this->team = Team::factory()->create(['show_boarding' => false]);
    $this->team->members()->attach($this->user->id, ['role' => 'owner']);
    $this->actingAs($this->user);
    session(['currentTeam' => $this->team]);

    // The localhost server, validated, with a running proxy and a live Sentinel: nothing needs attention.
    $this->server = Server::factory()->create([
        'id' => 0,
        'uuid' => 'localhost',
        'team_id' => $this->team->id,
        'name' => 'localhost',
        'ip' => 'host.docker.internal',
        'sentinel_updated_at' => now(),
        'server_metadata' => ['os' => 'Ubuntu 24.04.1 LTS (Noble Numbat) with a long name', 'kernel' => '6.8.0-49-generic #49-Ubuntu SMP PREEMPT_DYNAMIC', 'arch' => 'x86_64', 'cpus' => 2, 'memory_bytes' => 4294967296],
    ]);
    $this->server->forceFill(['proxy' => ['type' => ProxyTypes::TRAEFIK->value, 'status' => 'running']])->save();
    $this->server->settings->update(['is_reachable' => true, 'is_usable' => true, 'docker_version' => '27.3.1']);
    $this->server = $this->server->fresh();
});

function overviewXPath(string $html): DOMXPath
{
    $dom = new DOMDocument;
    $previous = libxml_use_internal_errors(true);
    $dom->loadHTML('<?xml encoding="UTF-8"><body>'.$html.'</body>');
    libxml_clear_errors();
    libxml_use_internal_errors($previous);

    return new DOMXPath($dom);
}

/** The text of the header status badges (the top bar and the narrow header show one each). */
function overviewBadgeLabels(DOMXPath $xpath): array
{
    return collect(iterator_to_array($xpath->query('//*[@data-server-health]')))
        ->map(fn (DOMElement $badge) => preg_replace('/\s+/', ' ', trim($badge->textContent)))
        ->unique()
        ->values()
        ->all();
}

it('renders the Overview of the localhost server with its blocks and no settings forms', function () {
    $html = $this->get(route('server.show', ['server_uuid' => $this->server->uuid]))
        ->assertSuccessful()
        ->assertSee('Everything is fine')
        ->assertSee('id="server-usage-section"', false)
        ->assertSee('View all metrics')
        ->assertDontSee('What runs here')
        ->assertSee('Recent activity')
        ->assertSee('id="server-state-section"', false)
        ->assertSee('Online')
        ->assertSee('Ubuntu 24.04.1 LTS')
        ->assertSee('id="server-attention-section"', false)
        ->assertDontSee('Server details')
        ->assertDontSee('id="server-connection-section"', false)
        ->getContent();

    $xpath = overviewXPath($html);
    expect(overviewBadgeLabels($xpath))->toBe(['Healthy']);
    // The sidebar opens with Overview (this page), then General (the settings form).
    expect($html)->toContain('href="'.route('server.general', ['server_uuid' => $this->server->uuid]).'"');
    $active = collect(iterator_to_array($xpath->query('//aside//a[contains(@class, "menu-item-active")]')))
        ->map(fn (DOMElement $link) => trim($link->textContent));
    expect($active->all())->toBe(['Overview']);
});

it('says Reachable in the status menu and counts the resources', function () {
    Livewire::test('server.navbar', ['server' => $this->server])
        ->assertSee('Healthy')
        ->assertSee('Reachable')
        ->assertSee('None yet')
        ->assertDontSee('Ready')
        ->assertDontSee('Unavailable');
});

it('lists what needs attention and the badge counts the same items', function () {
    $this->server->forceFill(['proxy' => ['type' => ProxyTypes::TRAEFIK->value, 'status' => 'exited']])->save();
    $this->server->settings->forceFill(['ssh_host_key_pending' => 'ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAIB2'])->save();
    DockerCleanupExecution::create(['server_id' => $this->server->id, 'status' => 'failed', 'message' => 'docker system prune failed']);
    $server = $this->server->fresh();

    $health = ServerHealth::for($server);
    expect(collect($health->items)->pluck('key')->all())->toBe(['host-key', 'proxy-down', 'cleanup'])
        ->and($health->state())->toBe('attention')
        ->and($health->label())->toBe('Needs attention · 3');

    $html = $this->get(route('server.show', ['server_uuid' => $server->uuid]))
        ->assertSuccessful()
        ->assertSee('SSH host key changed')
        ->assertSee('Proxy is not running')
        ->assertSee('Last Docker cleanup failed')
        ->assertSee('docker system prune failed')
        ->assertDontSee('Everything is fine')
        ->getContent();

    $xpath = overviewXPath($html);
    expect($xpath->query('//*[@data-attention]')->length)->toBe(3)
        ->and(overviewBadgeLabels($xpath))->toBe(['Needs attention · 3']);
    // Each item has one link to the page that fixes it.
    expect($xpath->query('//*[@data-attention="proxy-down"]//a[@href="'.route('server.proxy', ['server_uuid' => $server->uuid]).'"]')->length)->toBe(1);
});

it('counts stopped resources from their stored status', function () {
    expect(ServerHealth::resourceState('running:healthy'))->toBe('running')
        ->and(ServerHealth::resourceState('running:unknown'))->toBe('running')
        ->and(ServerHealth::resourceState('running:unhealthy'))->toBe('unhealthy')
        ->and(ServerHealth::resourceState('degraded:unhealthy'))->toBe('unhealthy')
        ->and(ServerHealth::resourceState('restarting'))->toBe('starting')
        ->and(ServerHealth::resourceState('exited:unhealthy'))->toBe('stopped')
        ->and(ServerHealth::resourceState(''))->toBe('stopped');
});

it('says Unreachable or Disabled when Coolify cannot use the server', function () {
    $this->server->settings->update(['is_reachable' => false]);
    $server = $this->server->fresh();

    expect(ServerHealth::for($server)->label())->toBe('Unreachable');
    $html = $this->get(route('server.show', ['server_uuid' => $server->uuid]))
        ->assertSuccessful()
        ->assertSee('Server unreachable')
        ->getContent();
    expect(overviewBadgeLabels(overviewXPath($html)))->toBe(['Unreachable']);

    $server->settings->update(['force_disabled' => true]);
    expect(ServerHealth::for($server->fresh())->label())->toBe('Disabled');
});

it('shows a setup checklist for a server that was never validated', function () {
    $server = Server::factory()->create(['team_id' => $this->team->id]);

    $health = ServerHealth::for($server->fresh());
    expect($health->needsSetup)->toBeTrue()
        ->and($health->label())->toBe('Not validated');

    $this->get(route('server.show', ['server_uuid' => $server->uuid]))
        ->assertSuccessful()
        ->assertSee('Set up this server')
        ->assertSee('Validate the connection')
        ->assertSee('Deploy a first resource')
        ->assertDontSee('id="server-attention-section"', false);
});

it('keeps the settings form on /general, without the usage gauges', function () {
    $this->get(route('server.general', ['server_uuid' => $this->server->uuid]))
        ->assertSuccessful()
        ->assertSee('id="server-identity-section"', false)
        ->assertSee('id="server-configuration-section"', false)
        ->assertDontSee('id="server-deployments-section"', false)
        ->assertDontSee('id="server-connection-section"', false)
        ->assertSee('id="server-information-section"', false)
        ->assertDontSee('id="server-resources-section"', false)
        ->assertDontSee('id="server-usage-section"', false);

    $this->get(route('server.connection', ['server_uuid' => $this->server->uuid]))
        ->assertSuccessful()
        ->assertSee('id="server-connection-section"', false)
        ->assertDontSee('id="server-ssh-keys-section"', false);
    $this->get(route('server.private-key', ['server_uuid' => $this->server->uuid]))
        ->assertRedirect(route('server.connection', ['server_uuid' => $this->server->uuid]));
});

it('renders the Overview with whole Alpine attributes', function () {
    $this->server->forceFill(['proxy' => ['type' => ProxyTypes::TRAEFIK->value, 'status' => 'exited']])->save();
    $xpath = overviewXPath(Livewire::test(Overview::class, ['server_uuid' => $this->server->uuid])->html());

    // Each x-data is a whole object literal or a whole call (a double quote in it would end the attribute).
    $values = collect(iterator_to_array($xpath->query('//*[@x-data]')))
        ->map(fn (DOMElement $element) => trim($element->getAttribute('x-data')))
        ->filter();
    expect($values)->not->toBeEmpty();
    foreach ($values as $value) {
        if (str_starts_with($value, '{')) {
            expect($value)->toEndWith('}');
        } elseif (str_contains($value, '(')) {
            expect($value)->toEndWith(')');
        }
    }

    // No code leaked into stray attributes.
    $names = collect(iterator_to_array($xpath->query('//@*')))->map(fn (DOMAttr $attribute) => $attribute->name)->unique();
    expect($names->filter(fn (string $name) => preg_match('/[\'"(){};`]/', $name))->all())->toBe([]);
    expect($xpath->query('//*[@data-testid="server-overview"]')->length)->toBe(1);
});

it('lists deployments, cleanups and server events in the recent activity table with who, trigger, source and values', function () {
    DockerCleanupExecution::query()->create([
        'server_id' => $this->server->id,
        'status' => 'success',
        'message' => 'Manual Docker cleanup job executed successfully. Disk usage before: 60%, Disk usage after: 47%.',
    ]);
    AuditEvent::query()->create([
        'team_id' => $this->team->id, 'event' => 'api.server.updated', 'source' => 'api', 'action' => 'updated',
        'actor_type' => 'api_token', 'actor_name' => 'Ada', 'resource_type' => 'server', 'resource_uuid' => $this->server->uuid,
        'resource_name' => $this->server->name, 'description' => 'localhost Updated',
        'metadata' => ['changed_fields' => ['description']],
        'changes' => ['description' => ['old' => 'Old text', 'new' => 'New text']],
    ]);
    AuditEvent::query()->create([
        'team_id' => $this->team->id, 'event' => 'system.server.unreachable', 'source' => 'system', 'action' => 'unreachable',
        'actor_type' => 'system', 'resource_type' => 'server', 'resource_uuid' => $this->server->uuid,
        'resource_name' => $this->server->name, 'description' => 'Coolify could not connect 2 times in a row.',
    ]);

    $html = $this->get(route('server.show', ['server_uuid' => $this->server->uuid]))
        ->assertSuccessful()
        ->assertSeeInOrder(['When', 'Who', 'What', 'Trigger', 'From'])
        ->assertSee('Disk 60% → 47%, freed 13%')
        ->assertSee('Changed description')
        ->assertSeeInOrder(['line-through', 'Old', 'bg-success/15', 'New'], false)
        ->assertSee('Ada')
        ->assertSee('API')
        ->assertSee('Server became unreachable')
        ->assertSee('Automated')
        ->assertSee('Schedule')
        ->getContent();

    // Rows open on click; the markup must stay valid (no quote breaks in Alpine attributes).
    expect(overviewXPath($html)->query('//*[@data-activity]')->length)->toBeGreaterThanOrEqual(3);
});

it('moves an ignored attention item to the Ignored tab and out of the badge count, and restores it', function () {
    $this->server->forceFill(['proxy' => ['type' => ProxyTypes::TRAEFIK->value, 'status' => 'exited']])->save();
    $server = $this->server->fresh();
    expect(ServerHealth::for($server)->label())->toBe('Needs attention · 1');

    Livewire::test(Overview::class, ['server_uuid' => $server->uuid])
        ->call('ignoreAttention', 'proxy-down')
        ->assertSee('data-ignored="proxy-down"', false);

    $server = $server->fresh();
    $health = ServerHealth::for($server);
    expect($health->label())->toBe('Healthy')
        ->and($health->items)->toBe([])
        ->and(collect($health->ignored)->pluck('key')->all())->toBe(['proxy-down']);

    Livewire::test(Overview::class, ['server_uuid' => $server->uuid])->call('restoreAttention', 'proxy-down');
    expect(ServerHealth::for($server->fresh())->label())->toBe('Needs attention · 1');
});

it('does not ignore an attention item that is not open', function () {
    Livewire::test(Overview::class, ['server_uuid' => $this->server->uuid])->call('ignoreAttention', 'made-up-key');

    expect($this->server->fresh()->settings->ignored_attention)->toBeNull();
});

it('shows the usage chart, usage rows, Display options, and a GPU line only on a server with a GPU', function () {
    // The chart (x-ui.area-chart) draws its lines and legend in the browser; the page gives it the totals.
    $this->get(route('server.show', ['server_uuid' => $this->server->uuid]))
        ->assertSuccessful()
        ->assertSee('ui-area-chart usage-chart', false)
        ->assertSee('serverUsageChart(', false)
        ->assertSee('\\u0022gpu\\u0022:false', false)
        ->assertSee('data-usage-row="load"', false)
        ->assertSeeInOrder(['data-usage-row="load"', 'data-usage-row="inodes"', 'data-usage-row="reclaim"', 'data-usage-row="builds"', 'data-usage-row="queue"'], false)
        ->assertSee('Auto reclaim at')
        ->assertDontSee('data-usage-row="swap"', false)
        ->assertDontSee('data-builds-off', false)
        ->assertSee('against the 2 logical CPUs')
        ->assertSee('Display options')
        ->assertSeeInOrder(['data-usage-display="cpu"', 'data-usage-display="memory"', 'data-usage-display="disk"', 'data-usage-display="load"', 'data-usage-display="queue"'], false)
        ->assertSeeInOrder(['data-usage-range="5"', 'data-usage-range="10"', 'data-usage-range="30"', 'data-usage-range="60"'], false)
        ->assertSee('GPU (not available)')
        ->assertDontSee('data-usage-display="swap"', false);

    $this->server->update(['server_metadata' => [...$this->server->server_metadata, 'gpus' => [['index' => 0, 'uuid' => 'GPU-1', 'memory_mb' => 24576, 'name' => 'NVIDIA L4']]]]);

    $this->get(route('server.show', ['server_uuid' => $this->server->uuid]))
        ->assertSuccessful()
        ->assertSee('\\u0022gpu\\u0022:true', false)
        ->assertSeeInOrder(['data-usage-display="disk"', 'data-usage-display="gpu"', 'data-usage-display="load"'], false)
        ->assertDontSee('GPU (not available)')
        ->assertDontSee('data-usage-row="gpu"', false)
        ->assertSee('L4');
});

it('records in the audit log when a server becomes unreachable and reachable again', function () {
    Notification::fake();

    $this->server->sendUnreachableNotification();
    $this->server->sendReachableNotification();

    $actions = AuditEvent::query()->where('resource_uuid', $this->server->uuid)->pluck('action')->all();
    expect($actions)->toContain('unreachable')->toContain('reachable');
});

it('pages the recent activity table with the shared pager and page size', function () {
    foreach (range(1, 12) as $index) {
        DockerCleanupExecution::query()->create([
            'server_id' => $this->server->id,
            'status' => 'success',
            'message' => "Cleanup {$index}. Disk usage before: 60%, Disk usage after: 50%.",
        ]);
    }
    $total = 12 + AuditEvent::query()->where('resource_uuid', $this->server->uuid)->count();
    $rows = fn ($component): int => overviewXPath($component->html())->query('//*[@data-activity]')->length;

    $component = Livewire::test(Overview::class, ['server_uuid' => $this->server->uuid])
        ->assertSee('1–10 of '.$total);
    expect($rows($component))->toBe(10);

    $component->call('nextPage')->assertSee('11–'.$total.' of '.$total);
    expect($rows($component))->toBe($total - 10);

    // A larger page size shows every row on page 1.
    $component->set('perPage', 25)->assertSee('1–'.$total.' of '.$total);
    expect($rows($component))->toBe($total);
});

it('shows the picture of the root user (id 0) in the recent activity', function () {
    $root = User::factory()->create(['id' => 0, 'avatar_path' => 'avatars/0/avatar.jpg', 'avatar_storage_type' => 'local']);
    $this->team->members()->attach($root->id, ['role' => 'owner']);
    AuditEvent::query()->create([
        'team_id' => $this->team->id, 'event' => 'ui.server.updated', 'source' => 'ui', 'action' => 'updated',
        'actor_type' => 'user', 'actor_id' => 0, 'actor_name' => $root->name, 'resource_type' => 'server',
        'resource_uuid' => $this->server->uuid, 'resource_name' => $this->server->name, 'description' => 'Updated',
        'changes' => ['description' => ['old' => 'a', 'new' => 'b']],
    ]);

    $html = $this->get(route('server.show', ['server_uuid' => $this->server->uuid]))->assertSuccessful()->getContent();

    expect(overviewXPath($html)->query('//*[@data-activity]//img[contains(@src, "avatar")]')->length)->toBeGreaterThan(0);
});

it('names terminal sessions in the recent activity and shows them as from the dashboard', function () {
    AuditEvent::query()->create([
        'team_id' => $this->team->id, 'event' => 'terminal.session.ended', 'source' => 'terminal', 'action' => 'ended',
        'actor_type' => 'user', 'actor_name' => 'Ada', 'resource_type' => 'server', 'resource_uuid' => $this->server->uuid,
        'resource_name' => $this->server->name, 'description' => 'Terminal session ended on localhost (host)',
        'metadata' => ['mode' => 'host', 'container' => null, 'reason' => 'disconnected'],
    ]);

    $html = $this->get(route('server.show', ['server_uuid' => $this->server->uuid]))
        ->assertSuccessful()
        ->assertSee('Terminal session ended')
        ->assertSee('On the host · Disconnected')
        ->getContent();

    $row = overviewXPath($html)->query('//*[@data-activity]')->item(0);
    expect(preg_replace('/\s+/', ' ', $row->textContent))->toContain('Dashboard')->not->toContain('Terminal Terminal');
});

it('names the part of the server and refreshes in the recent activity, without the generic description', function () {
    $event = fn (string $name, string $action, array $metadata) => AuditEvent::query()->create([
        'team_id' => $this->team->id, 'event' => $name, 'source' => 'ui', 'action' => $action,
        'actor_type' => 'user', 'actor_name' => 'Ada', 'resource_type' => 'server', 'resource_uuid' => $this->server->uuid,
        'resource_name' => $this->server->name, 'description' => $this->server->name.' '.str($action)->headline(),
        'metadata' => ['server_name' => $this->server->name, ...$metadata],
    ]);
    $event('ui.server.sentinel.restarted', 'restarted', []);
    $event('ui.server.updated', 'updated', ['changed_fields' => ['server_metadata']]);

    $this->get(route('server.show', ['server_uuid' => $this->server->uuid]))
        ->assertSuccessful()
        ->assertSee('Sentinel restarted')
        ->assertSee('Refreshed system details')
        ->assertDontSee('Changed settings')
        ->assertDontSee($this->server->name.' Restarted');
});

it('does not open an activity row that has nothing more than the row shows', function () {
    AuditEvent::query()->create([
        'team_id' => $this->team->id, 'event' => 'terminal.session.ended', 'source' => 'terminal', 'action' => 'ended',
        'actor_type' => 'user', 'actor_name' => 'Ada', 'resource_type' => 'server', 'resource_uuid' => $this->server->uuid,
        'resource_name' => $this->server->name, 'description' => 'Terminal session ended on localhost (host)',
        'metadata' => ['mode' => 'host', 'container' => null, 'reason' => 'disconnected'],
    ]);

    $html = $this->get(route('server.show', ['server_uuid' => $this->server->uuid]))->assertSuccessful()->getContent();

    $xpath = overviewXPath($html);
    $row = '//*[@data-activity][contains(., "Terminal session ended")]';
    expect($xpath->query($row)->length)->toBe(1)
        ->and($xpath->query($row.'/following-sibling::*[1][contains(@class, "ui-table-row-details")]')->length)->toBe(0);
});

it('strikes out build slots on a server whose role is deployments only', function () {
    $this->server->settings->update(['server_role' => 'deployment']);

    $this->get(route('server.show', ['server_uuid' => $this->server->uuid]))
        ->assertSuccessful()
        ->assertSee('data-builds-off', false)
        ->assertSee('<s>Build slots</s>', false)
        ->assertSee('Server role is set to Deployments only');
});

it('shows no swap on a server with swap', function () {
    $this->server->update(['server_metadata' => [...($this->server->server_metadata ?? []), 'swap_total_bytes' => 1043329024, 'swap_used_bytes' => 0]]);

    $this->get(route('server.show', ['server_uuid' => $this->server->uuid]))
        ->assertSuccessful()
        ->assertDontSee('data-usage-row="swap"', false)
        ->assertDontSee('data-usage-display="swap"', false);
});

it('gives no usage history while metrics are off', function () {
    $this->server->settings->forceFill(['is_metrics_enabled' => false])->saveQuietly();
    Process::fake();

    Livewire::test(Overview::class, ['server_uuid' => $this->server->uuid])
        ->call('usageHistory')
        ->assertReturned(['cpu' => [], 'memory' => [], 'disk' => [], 'gpu' => []]);
    Process::assertNothingRan();
});

it('keeps the GPU readings of the last hour for the GPU line', function () {
    $this->server->update(['server_metadata' => [...$this->server->server_metadata, 'gpus' => [['index' => 0, 'uuid' => 'GPU-1', 'memory_mb' => 24576, 'name' => 'NVIDIA L4']]]]);
    $this->server->settings->forceFill(['is_metrics_enabled' => false])->saveQuietly();
    Cache::put("server-gpu-history:{$this->server->id}", [[now()->subMinutes(90)->getTimestampMs(), 99.0], [now()->subMinutes(20)->getTimestampMs(), 10.0]], now()->addHour());
    config(['constants.ssh.mux_enabled' => false]);
    $this->server->update(['private_key_id' => PrivateKey::factory()->create(['team_id' => $this->team->id])->id]);
    Process::fake(fn () => Process::result("34, 6144, 24576\n"));

    Livewire::test(Overview::class, ['server_uuid' => $this->server->uuid])
        ->call('gpuUsage')
        ->assertReturned(fn (?array $usage) => $usage['util'] == 34);

    // The reading of 90 minutes ago is gone; the range of 10 minutes leaves only the new reading.
    $gpu = fn (int $minutes) => array_column(Livewire::test(Overview::class, ['server_uuid' => $this->server->uuid])->call('usageHistory', $minutes)->effects['returns'][0]['gpu'], 1);
    expect($gpu(60))->toEqual([10, 34])
        ->and($gpu(10))->toEqual([34]);
});

it('shows the tracked connections against the conntrack limit', function () {
    config(['constants.ssh.mux_enabled' => false]);
    $this->server->update(['private_key_id' => PrivateKey::factory()->create(['team_id' => $this->team->id])->id]);
    Process::fake(fn () => Process::result('11 65536 '));

    $this->get(route('server.show', ['server_uuid' => $this->server->uuid]))
        ->assertSeeInOrder(['data-usage-row="inodes"', 'data-usage-row="conntrack"', 'data-usage-row="reclaim"'], false)
        ->assertSee('data-usage-display="conntrack"', false);
    Livewire::test(Overview::class, ['server_uuid' => $this->server->uuid])
        ->call('conntrackUsage')
        ->assertReturned(['used' => 11, 'total' => 65536]);
});

it('reads the hour as raw samples, not as minute averages', function () {
    config(['constants.ssh.mux_enabled' => false]);
    $this->server->update(['private_key_id' => PrivateKey::factory()->create(['team_id' => $this->team->id])->id]);
    $this->server->settings->forceFill(['is_metrics_enabled' => true])->saveQuietly();
    $scripts = [];
    Process::fake(function (PendingProcess $process) use (&$scripts) {
        $scripts[] = remoteProcessScript($process);

        return Process::result(implode("\x1e", ['[]', '[]', '[]']));
    });

    Livewire::test(Overview::class, ['server_uuid' => $this->server->uuid])->call('usageHistory', 60);

    // Over 60 minutes Sentinel would answer whole-minute averages (bucket_ms), so the newest point would be old.
    expect(implode("\n", $scripts))->toContain('/api/cpu/history')->not->toContain('bucket_ms');
});

it('reads another time range as one hour', function () {
    $this->server->settings->forceFill(['is_metrics_enabled' => false])->saveQuietly();
    Cache::put("server-gpu-history:{$this->server->id}", [[now()->subMinutes(45)->getTimestampMs(), 12.0]], now()->addHour());

    Livewire::test(Overview::class, ['server_uuid' => $this->server->uuid])
        ->call('usageHistory', 7)
        ->assertReturned(fn (array $history) => array_column($history['gpu'], 1) == [12]);
});

it('reads the last hour of CPU, memory and disk from Sentinel in one SSH command', function () {
    config(['constants.ssh.mux_enabled' => false]);
    $this->server->update(['private_key_id' => PrivateKey::factory()->create(['team_id' => $this->team->id])->id]);
    $this->server->settings->forceFill(['is_metrics_enabled' => true])->saveQuietly();
    // Sentinel commands only (the first connection also scans the host key).
    $commands = 0;
    Process::fake(function (PendingProcess $process) use (&$commands) {
        $commands += str_contains(remoteProcessScript($process), 'coolify-sentinel') ? 1 : 0;

        return Process::result(implode("\x1e", [
            '[{"time":60000,"percent":12.5},{"time":120000,"percent":20}]',
            '[{"time":60000,"usedPercent":40}]',
            '[{"time":60000,"mount":"/","usedPercent":63}]',
        ]));
    });

    Livewire::test(Overview::class, ['server_uuid' => $this->server->uuid])
        ->call('usageHistory')
        ->assertReturned([
            'cpu' => [[60000, 12.5], [120000, 20.0]],
            'memory' => [[60000, 40.0]],
            'disk' => [[60000, 63.0]],
            'gpu' => [],
        ]);
    expect($commands)->toBe(1);
});

it('reads used and total from the inode and swap commands', function () {
    expect(Overview::parseUsedTotal("157009 1097728\n"))->toBe(['used' => 157009, 'total' => 1097728])
        ->and(Overview::parseUsedTotal('0 1043329024'))->toBe(['used' => 0, 'total' => 1043329024])
        ->and(Overview::parseUsedTotal('0 0'))->toBeNull()
        ->and(Overview::parseUsedTotal('df: /: No such file'))->toBeNull();
});

it('shows the usage rings in the top bar on server pages but not on the Overview page', function () {
    $this->get(route('server.show', ['server_uuid' => $this->server->uuid]))
        ->assertSuccessful()
        ->assertDontSee('topbar-rings', false);

    $this->get(route('server.general', ['server_uuid' => $this->server->uuid]))
        ->assertSuccessful()
        ->assertSee('topbar-rings', false);
});
