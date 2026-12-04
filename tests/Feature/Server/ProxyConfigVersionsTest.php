<?php

use App\Actions\Proxy\ApplyTraefikSettings;
use App\Actions\Proxy\SaveProxyConfiguration;
use App\Livewire\Server\Proxy\Config;
use App\Livewire\Server\Proxy\ConfigVersions;
use App\Models\InstanceSettings;
use App\Models\PrivateKey;
use App\Models\ProxyConfigVersion;
use App\Models\Server;
use App\Models\Team;
use App\Models\User;
use App\Support\ProxyConfigFiles;
use App\Support\TraefikSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    InstanceSettings::forceCreate(['id' => 0]);
    Queue::fake();
    config(['constants.ssh.mux_enabled' => false]);
    $this->user = User::factory()->create(['name' => 'Ada']);
    $this->team = Team::factory()->create();
    $this->user->teams()->attach($this->team, ['role' => 'owner']);
    $this->actingAs($this->user);
    session(['currentTeam' => $this->team]);
    $key = PrivateKey::factory()->create(['team_id' => $this->team->id]);
    $this->server = Server::factory()->create(['team_id' => $this->team->id, 'private_key_id' => $key->id]);
    $this->server->settings->forceFill(['is_reachable' => true, 'is_usable' => true])->save();
    $this->server->proxy->set('type', 'TRAEFIK');
    $this->server->proxy->set('status', 'running');
    $this->server->save();
    // Coolify manages the file (a server with a file of its own starts as Managed manually).
    TraefikSettings::save($this->server, TraefikSettings::defaults());

    // The files on the "server": what the read returns, and the commands that ran.
    $this->files = ['docker-compose.yml' => "services: {}\n", 'dynamic/a.yaml' => "http:\n  routers: {}\n"];
    $this->commands = [];
    Process::fake(function ($process) {
        $command = remoteProcessScript($process);
        $this->commands[] = $command;
        // A rollback that deletes a dynamic file: the "server" loses it.
        foreach (array_keys($this->files) as $path) {
            if (str_contains($command, 'rm -f') && str_contains($command, $path)) {
                unset($this->files[$path]);
            }
        }
        if (str_contains($command, '__COOLIFY_PROXY_CONFIG_FILE__')) {
            return Process::result(output: collect($this->files)->map(fn ($content, $path) => "__COOLIFY_PROXY_CONFIG_FILE__ {$path}\n".base64_encode($content))->implode("\n")."\n");
        }

        return Process::result();
    });
});

it('reads the files and makes a patch of what changed', function () {
    $files = ProxyConfigFiles::parse("__COOLIFY_PROXY_CONFIG_FILE__ docker-compose.yml\n".base64_encode("a\nb\n")."\n__COOLIFY_PROXY_CONFIG_FILE__ ../x\n".base64_encode('no')."\n");

    expect($files)->toBe(['docker-compose.yml' => "a\nb\n"])
        ->and(ProxyConfigFiles::parse('nothing'))->toBeNull()
        ->and(ProxyConfigFiles::patch(['f.yaml' => "a\nb\nc\n"], ['f.yaml' => "a\nB\nc\n", 'g.yaml' => "new\n"]))
        ->toBe(implode("\n", ['diff --git a/f.yaml b/f.yaml', '--- a/f.yaml', '+++ b/f.yaml', '@@ -1,3 +1,3 @@', ' a', '-b', '+B', ' c',
            'diff --git a/g.yaml b/g.yaml', '--- /dev/null', '+++ b/g.yaml', '@@ -0,0 +1,1 @@', '+new']));
});

it('records a version only when the files changed, with what changed and who', function () {
    $first = ProxyConfigFiles::record($this->server, 'Saved');
    expect($first->number)->toBe(1)->and($first->by)->toBe('Coolify')
        ->and(ProxyConfigFiles::record($this->server, 'Saved again'))->toBeNull();

    $this->files['dynamic/a.yaml'] = "http:\n  routers:\n    x: {}\n";
    $second = ProxyConfigFiles::record($this->server, 'Saved dynamic/a.yaml');

    expect($second->number)->toBe(2)
        ->and($second->changed)->toBe(['dynamic/a.yaml'])
        ->and($second->by)->toBe($this->user->name)
        ->and($second->files['dynamic/a.yaml'])->toContain('x: {}');
});

it('shows the files and versions, and rolls back to an older version', function () {
    ProxyConfigFiles::record($this->server, 'Saved');
    $this->files['dynamic/b.yaml'] = "http: {}\n";
    ProxyConfigFiles::record($this->server, 'Saved dynamic/b.yaml');

    $this->files['dynamic/b.yaml'] = "http:\n  routers: {}\n";
    ProxyConfigFiles::record($this->server, 'Saved dynamic/b.yaml again');
    $first = ProxyConfigVersion::where('number', 1)->value('id');

    // The files are on Config Files, the versions on Proxy › Configuration.
    Livewire::test(Config::class, ['server_uuid' => $this->server->uuid])
        ->assertSee('data-proxy-files', false)
        ->assertDontSee('server-proxy-versions-section', false);

    Livewire::test(ConfigVersions::class, ['server' => $this->server])
        ->assertSee('Saved dynamic/b.yaml')
        ->assertSee('Applied')
        ->assertDontSee('Roll back to v1')
        ->call('openVersion', ProxyConfigVersion::where('number', 2)->value('id'))
        ->assertSet('dialog', true)
        ->assertSee('v2 · Saved dynamic/b.yaml')
        ->assertSee('data-proxy-version-dialog', false)
        ->assertDontSee('No file changed')
        ->call('openVersion', $first)
        ->assertSee('Roll back to v1')
        ->call('rollback', $first)
        ->assertDispatched('success')
        ->assertSet('dialog', false)
        ->assertSee('Rolled back');

    // As n4-supervisor: the versions after the target turn "Rolled back", the new version is applied.
    expect(ProxyConfigVersion::orderBy('number')->pluck('result', 'number')->all())
        ->toBe([1 => 'applied', 2 => 'rolled_back', 3 => 'rolled_back', 4 => 'applied']);

    expect(collect($this->commands)->contains(fn ($c) => str_contains($c, "rm -f '".$this->server->proxyPath().'/dynamic/b.yaml\'') || str_contains($c, 'dynamic/b.yaml')))->toBeTrue();
});

it('hides the file contents from members', function () {
    $member = User::factory()->create();
    $member->teams()->attach($this->team, ['role' => 'member']);
    $this->actingAs($member);
    ProxyConfigFiles::record($this->server, 'Saved');

    Livewire::test(Config::class, ['server_uuid' => $this->server->uuid])
        ->assertSee('Only people who can change this server see the files')
        ->assertDontSee('data-proxy-files', false);

    Livewire::test(ConfigVersions::class, ['server' => $this->server])
        ->assertSee('Saved')
        ->call('openVersion', ProxyConfigVersion::first()->id)
        ->assertSee('Only people who can change this server see what a version changed')
        ->assertDontSee('data-proxy-rollback', false)
        ->call('rollback', ProxyConfigVersion::first()->id)
        ->assertDispatched('error');
});

it('records a change made on the server as its own version, for people who can change the server', function () {
    ProxyConfigFiles::record($this->server, 'Saved');
    $this->files['dynamic/a.yaml'] = "http: {}\n";

    Livewire::test(ConfigVersions::class, ['server' => $this->server])
        ->call('detectChanges')
        ->assertSee('Changed on the server, not by Coolify')
        ->assertSee('Outside Coolify');

    expect(ProxyConfigVersion::where('server_id', $this->server->id)->count())->toBe(2);
});

it('does not read the files for the versions of a member', function () {
    $member = User::factory()->create();
    $member->teams()->attach($this->team, ['role' => 'member']);
    $this->actingAs($member);

    Livewire::test(ConfigVersions::class, ['server' => $this->server])->call('detectChanges');

    expect(collect($this->commands)->contains(fn ($c) => str_contains($c, '__COOLIFY_PROXY_CONFIG_FILE__')))->toBeFalse();
});

it('shows the static configuration and the dynamic files apart, and edits and deletes a dynamic file', function () {
    $this->files['dynamic/coolify.yaml'] = "http: {}\n";
    ProxyConfigFiles::record($this->server, 'Saved');

    $page = Livewire::test(Config::class, ['server_uuid' => $this->server->uuid])
        ->assertSee('Static configuration')
        ->assertSee('data-proxy-static', false)
        ->assertSee('Dynamic configuration')
        ->assertSee('data-file="a.yaml"', false)
        ->assertSee('data-file="coolify.yaml"', false)
        ->assertSee('Managed')
        ->call('editDynamic', 'a.yaml')
        ->assertSet('editing', true)
        ->assertSet('editFile', 'a.yaml');

    // docker-compose.yml once: in the file view of Static configuration (no tree, no tabs), not among the dynamic files.
    expect(substr_count($page->html(), 'data-file="docker-compose.yml"'))->toBe(1);
    $page->assertSee(rtrim($this->server->proxyPath(), '/').'/docker-compose.yml');

    // Coolify's own file cannot be edited or deleted here.
    $page->call('editDynamic', 'coolify.yaml')->assertDispatched('error');

    $page->set('deleteFile', 'a.yaml')->call('deleteDynamicFile')->assertDispatched('success');
    expect(collect($this->commands)->contains(fn ($c) => str_contains($c, 'rm -f') && str_contains($c, '/dynamic/a.yaml')))->toBeTrue();
});

it('treats the Caddy files that Coolify writes as managed', function () {
    expect(ProxyConfigFiles::MANAGED)->toContain('dynamic/Caddyfile', 'dynamic/coolify.caddy', 'dynamic/default_redirect_503.caddy', 'dynamic/default_redirect_404.caddy');
});

it('does not read the files for a member', function () {
    $member = User::factory()->create();
    $member->teams()->attach($this->team, ['role' => 'member']);
    $this->actingAs($member);

    Livewire::test(Config::class, ['server_uuid' => $this->server->uuid])
        ->assertSee('Only people who can change this server see the configuration')
        ->assertDontSee('data-proxy-static', false)
        ->call('editDynamic', 'a.yaml')
        ->assertDispatched('error');

    expect(collect($this->commands)->contains(fn ($c) => str_contains($c, '__COOLIFY_PROXY_CONFIG_FILE__')))->toBeFalse();
});

it('opens Config Files from the old address of the dynamic configurations', function () {
    $this->get('/server/'.$this->server->uuid.'/proxy/dynamic')
        ->assertRedirect(route('server.proxy.config', ['server_uuid' => $this->server->uuid]).'#server-proxy-dynamic-section');
});

it('makes the static file editable with File management set to Managed manually, as the labels of an application', function () {
    SaveProxyConfiguration::mock()->shouldReceive('handle')->once()->withArgs(fn ($server, string $yaml) => $yaml === "services: {x: 1}\n");
    ApplyTraefikSettings::mock()->shouldReceive('handle')->once()->andReturn('');

    $page = Livewire::test(Config::class, ['server_uuid' => $this->server->uuid])
        ->assertSee('File management')
        ->assertSee('data-proxy-static', false)
        ->assertDontSee('data-proxy-static-editor', false)
        ->call('saveStatic')
        ->assertDispatched('error')
        ->set('managed', false)
        ->call('setManaged')
        ->assertSee('data-proxy-static-editor', false)
        ->assertSee('Reset to defaults');
    expect(TraefikSettings::mode($this->server->fresh()))->toBe('manual');

    $page->set('staticFile', "services: {x: 1}\n")->call('saveStatic')->assertDispatched('success');

    // Back to Managed by Coolify: Coolify writes the file from the settings.
    $page->set('managed', true)->call('setManaged')->assertDispatched('success');
});
