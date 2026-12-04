<?php

use App\Helpers\SslHelper;
use App\Livewire\Server\CaCertificate\Show;
use App\Models\Application;
use App\Models\Environment;
use App\Models\InstanceSettings;
use App\Models\LocalFileVolume;
use App\Models\Project;
use App\Models\Server;
use App\Models\StandaloneDocker;
use App\Models\StandalonePostgresql;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Visus\Cuid2\Cuid2;

uses(RefreshDatabase::class);

beforeEach(function () {
    InstanceSettings::forceCreate(['id' => 0]);
    config(['constants.ssh.mux_enabled' => false]);
    Queue::fake();

    $this->user = User::factory()->create();
    $this->team = Team::factory()->create();
    $this->user->teams()->attach($this->team, ['role' => 'owner']);
    $this->actingAs($this->user);
    session(['currentTeam' => $this->team]);
    $this->server = Server::factory()->create(['team_id' => $this->team->id]);
});

it('shows the time left and the facts of the CA, the databases that use it, and the guide with their host', function () {
    $ca = SslHelper::generateSslCertificate(commonName: 'Coolify CA Certificate', serverId: $this->server->id, isCaCertificate: true, validityDays: 3650);
    $destination = StandaloneDocker::query()->where('server_id', $this->server->id)->firstOrFail();
    $environment = Environment::factory()->create(['project_id' => Project::factory()->create(['team_id' => $this->team->id])->id]);
    $database = StandalonePostgresql::create([
        'name' => 'orders-db', 'postgres_password' => 'secret', 'environment_id' => $environment->id,
        'destination_id' => $destination->id, 'destination_type' => $destination->getMorphClass(),
    ]);
    SslHelper::generateSslCertificate(commonName: 'orders-db', resourceType: $database->getMorphClass(), resourceId: $database->id,
        serverId: $this->server->id, validityDays: 20, caCert: $ca->ssl_certificate, caKey: $ca->ssl_private_key);

    $page = Livewire::test(Show::class, ['server_uuid' => $this->server->uuid])
        ->assertSee('data-ca-life', false)
        ->assertSee('data-state="valid"', false)
        ->assertSee('Expires in')
        ->assertSee('Valid')
        ->assertSee('years')
        ->assertSee('months')
        ->assertSee('Public key')
        ->assertSee('Its SSL certificate, signed by the CA')
        ->assertSee('Host file mount')
        ->assertSee('@'.$database->uuid.':5432', false)
        ->assertSee('/data/coolify/ssl/coolify-ca.crt:/etc/ssl/certs/coolify-ca.crt:ro')
        ->assertSee('Coolify CA Certificate')
        ->assertSee('SHA-256')
        ->assertSee(substr(Show::details($ca->ssl_certificate)['fingerprint'], 0, 23))
        ->assertSee('Issued')
        ->assertSee('self-signed')
        ->assertSee('Checks out with this CA')
        ->assertSee('orders-db')
        ->assertSee('PostgreSQL');
    expect(substr_count($page->html(), 'data-ca-user="database"'))->toBe(1)
        ->and(Show::details($ca->ssl_certificate))->toMatchArray(['name' => 'Coolify CA Certificate'])
        ->and(Show::details($ca->ssl_certificate)['key'])->not->toBeNull()
        ->and(Show::details($ca->ssl_certificate)['fingerprint'])->toMatch('/^([0-9A-F]{2}:){31}[0-9A-F]{2}$/');
});

it('marks a CA that expires within 30 days and has no signed certificates yet', function () {
    SslHelper::generateSslCertificate(commonName: 'Coolify CA Certificate', serverId: $this->server->id, isCaCertificate: true, validityDays: 10);

    Livewire::test(Show::class, ['server_uuid' => $this->server->uuid])
        ->assertSee('data-state="expiring"', false)
        ->assertSee('Expires soon')
        ->assertSee('hours')
        ->assertSee('minutes')
        ->assertSee('Nothing uses the CA yet')
        ->assertSee('DB_HOST');
});

it('lists the apps of this server that mount the CA file, and not those of another server', function () {
    SslHelper::generateSslCertificate(commonName: 'Coolify CA Certificate', serverId: $this->server->id, isCaCertificate: true, validityDays: 3650);
    $environment = Environment::factory()->create(['project_id' => Project::factory()->create(['team_id' => $this->team->id])->id]);
    $mount = function (Server $server, string $name) use ($environment): void {
        $destination = StandaloneDocker::query()->where('server_id', $server->id)->firstOrFail();
        $application = Application::factory()->create(['name' => $name, 'environment_id' => $environment->id, 'destination_id' => $destination->id, 'destination_type' => $destination->getMorphClass()]);
        (new LocalFileVolume)->forceFill([
            'uuid' => (string) new Cuid2, 'fs_path' => '/data/coolify/ssl/coolify-ca.crt', 'mount_path' => '/etc/ssl/certs/coolify-ca.crt',
            'resource_type' => $application->getMorphClass(), 'resource_id' => $application->id, 'is_directory' => false, 'is_host_file' => true,
        ])->saveQuietly();
    };
    $mount($this->server, 'shop-api');
    $mount(Server::factory()->create(['team_id' => $this->team->id]), 'other-api');

    $page = Livewire::test(Show::class, ['server_uuid' => $this->server->uuid])
        ->assertSee('shop-api')
        ->assertSee('Mounted at /etc/ssl/certs/coolify-ca.crt')
        ->assertDontSee('other-api');
    expect(substr_count($page->html(), 'data-ca-user="app"'))->toBe(1);
});

it('downloads the CA certificate and never its key', function () {
    $ca = SslHelper::generateSslCertificate(commonName: 'Coolify CA Certificate', serverId: $this->server->id, isCaCertificate: true, validityDays: 3650);

    Livewire::test(Show::class, ['server_uuid' => $this->server->uuid])
        ->call('downloadCertificate')
        ->assertFileDownloaded('coolify-ca.crt', $ca->ssl_certificate);
});

it('shows the certificate, and opens the replace field empty and drops unsaved text on cancel', function () {
    $ca = SslHelper::generateSslCertificate(commonName: 'Coolify CA Certificate', serverId: $this->server->id, isCaCertificate: true, validityDays: 3650);
    $firstLine = strtok($ca->ssl_certificate, "\n");

    Livewire::test(Show::class, ['server_uuid' => $this->server->uuid])
        ->assertSee('Actions')
        ->assertSee('Replace with your own certificate')
        ->assertSee('Regenerate certificate')
        ->call('showPanel', 'view')
        ->assertSee('data-ca-view', false)
        ->assertSee($firstLine)
        ->call('showPanel', 'replace')
        ->assertDontSee('data-ca-view', false)
        ->assertSee('data-ca-replace', false)
        ->assertSee('Use your own CA certificate')
        ->assertSet('certificateContent', '')
        ->set('certificateContent', 'draft')
        ->call('closePanel')
        ->assertDontSee('data-ca-replace', false)
        ->assertSet('certificateContent', $ca->ssl_certificate);
});
