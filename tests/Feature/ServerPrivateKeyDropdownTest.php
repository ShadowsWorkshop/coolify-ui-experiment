<?php

// The SSH key field of the Connection page (changePrivateKey); the keys themselves are managed in Keys & Tokens.
use App\Livewire\Server\Connection as Show;
use App\Models\InstanceSettings;
use App\Models\PrivateKey;
use App\Models\Server;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Once;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    if (! InstanceSettings::query()->whereKey(0)->exists()) {
        $settings = new InstanceSettings;
        $settings->id = 0;
        $settings->save();
    }

    Once::flush();

    $this->team = Team::factory()->create();
    $this->user = User::factory()->create();
    $this->team->members()->attach($this->user->id, ['role' => 'owner']);

    session(['currentTeam' => $this->team]);
    $this->actingAs($this->user);

    Config::set('cache.default', 'array');
    Storage::fake('ssh-keys');

    $this->currentPrivateKey = PrivateKey::factory()->create([
        'team_id' => $this->team->id,
    ]);

    $this->server = Server::factory()->create([
        'team_id' => $this->team->id,
        'private_key_id' => $this->currentPrivateKey->id,
    ]);
});

test('the Connection page has no SSH keys list', function () {
    // "Copy public key" is temporarily hidden on the preview page; assert it again when it returns.
    Livewire::test(Show::class, ['server_uuid' => $this->server->uuid])
        ->assertDontSee('id="server-ssh-keys-section"', false);
});

describe('after the user switches the session team', function () {
    beforeEach(function () {
        Process::fake();
        Storage::fake('ssh-mux');

        $this->otherTeam = Team::factory()->create();
        $this->otherTeam->members()->attach($this->user->id, ['role' => 'owner']);
        $this->otherTeamKey = PrivateKey::factory()->create([
            'team_id' => $this->otherTeam->id,
            'private_key' => PrivateKey::generateNewKeyPair('ed25519')['private_key'],
        ]);
        $this->sameTeamKey = PrivateKey::factory()->create([
            'team_id' => $this->team->id,
            'private_key' => PrivateKey::generateNewKeyPair('ed25519')['private_key'],
        ]);

        $this->component = Livewire::test(Show::class, ['server_uuid' => $this->server->uuid]);
        session(['currentTeam' => $this->otherTeam]);
        Once::flush();
    });

    test('rejects a key of the session team', function () {
        $this->component->set('privateKeyId', $this->otherTeamKey->id)->call('changePrivateKey')
            ->assertDispatched('error', 'You are not allowed to use this private key.');

        expect($this->server->fresh()->private_key_id)->toBe($this->currentPrivateKey->id);
    });

    test('accepts a key of the server team', function () {
        $this->component->set('privateKeyId', $this->sameTeamKey->id)->call('changePrivateKey')
            ->assertDispatched('success');

        expect($this->server->fresh()->private_key_id)->toBe($this->sameTeamKey->id);
    });
});

test('shows the SSH error when the new key cannot connect and keeps the old key', function () {
    Process::fake(['*' => Process::result(errorOutput: 'root@host.docker.internal: Permission denied (publickey,password).', exitCode: 255)]);
    Storage::fake('ssh-mux');
    $newKey = PrivateKey::factory()->create([
        'team_id' => $this->team->id,
        'private_key' => PrivateKey::generateNewKeyPair('ed25519')['private_key'],
    ]);

    Livewire::test(Show::class, ['server_uuid' => $this->server->uuid])
        ->set('privateKeyId', $newKey->id)
        ->call('changePrivateKey')
        ->assertDispatched('error', fn (string $event, array $params): bool => str_contains($params[0], 'Permission denied (publickey,password).')
            && str_contains($params[0], 'https://coolify.io/docs/knowledge-base/server/openssh'));

    expect($this->server->fresh()->private_key_id)->toBe($this->currentPrivateKey->id);
});
