<?php

use App\Livewire\Server\Icon;
use App\Livewire\Server\Index as ServerIndex;
use App\Models\InstanceSettings;
use App\Models\Server;
use App\Models\Team;
use App\Models\User;
use App\Services\ServerIconStorageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    Queue::fake();
    Storage::fake('images');
    InstanceSettings::unguarded(fn () => InstanceSettings::query()->create([
        'id' => 0,
        'avatar_storage_type' => 'local',
    ]));

    $this->user = User::factory()->create();
    $this->team = Team::factory()->create();
    $this->user->teams()->attach($this->team, ['role' => 'owner']);
    $this->server = Server::factory()->create(['team_id' => $this->team->id]);
    $this->actingAs($this->user);
    session(['currentTeam' => $this->team]);
});

function actAsOtherTeam(): void
{
    $otherUser = User::factory()->create();
    $otherTeam = Team::factory()->create();
    $otherUser->teams()->attach($otherTeam, ['role' => 'owner']);
    test()->actingAs($otherUser);
    session(['currentTeam' => $otherTeam]);
}

function giveServerIcon(Server $server): string
{
    $path = "server-icons/{$server->uuid}/icon.jpg";
    $server->forceFill(['icon_path' => $path, 'icon_storage_type' => 'local'])->save();
    Storage::disk('images')->put($path, 'icon-content');

    return $path;
}

it('stores a server icon using the instance image storage setting', function () {
    $upload = UploadedFile::fake()->createWithContent('server.jpg', file_get_contents(base_path('tests/Fixtures/project-icon.jpg')));

    Livewire::test(Icon::class, ['server' => $this->server])
        ->set('icon', $upload)
        ->call('uploadIcon')
        ->assertHasNoErrors();

    $this->server->refresh();

    expect($this->server->icon_path)
        ->toBe("server-icons/{$this->server->uuid}/icon.jpg")
        ->and($this->server->icon_storage_type)->toBe('local')
        ->and($this->server->icon_s3_storage_id)->toBeNull();

    Storage::disk('images')->assertExists($this->server->icon_path);
});

it('rejects a server icon that is not an image', function () {
    Livewire::test(Icon::class, ['server' => $this->server])
        ->set('icon', UploadedFile::fake()->create('icon.txt', 10, 'text/plain'))
        ->call('uploadIcon')
        ->assertReturned(false);

    expect($this->server->refresh()->icon_path)->toBeNull();
});

it('serves a server icon only to a member of its team', function () {
    giveServerIcon($this->server);

    $this->get(route('server.icon', ['server_uuid' => $this->server->uuid]))
        ->assertSuccessful()
        ->assertHeader('content-type', 'image/jpeg')
        ->assertHeader('cache-control', 'immutable, max-age=31536000, private');

    actAsOtherTeam();

    $this->get(route('server.icon', ['server_uuid' => $this->server->uuid]))
        ->assertNotFound();
});

it('does not let another team upload or remove a server icon', function () {
    $path = giveServerIcon($this->server);
    actAsOtherTeam();

    // The server is not in the other team, so the component does not mount for it.
    Livewire::test(Icon::class, ['server' => $this->server])->assertForbidden();

    expect($this->server->refresh()->icon_path)->toBe($path);
    Storage::disk('images')->assertExists($path);
});

it('does not let a team member who is not an admin upload a server icon', function () {
    $member = User::factory()->create();
    $member->teams()->attach($this->team, ['role' => 'member']);
    $this->actingAs($member);
    session(['currentTeam' => $this->team]);
    $upload = UploadedFile::fake()->createWithContent('server.jpg', file_get_contents(base_path('tests/Fixtures/project-icon.jpg')));

    Livewire::test(Icon::class, ['server' => $this->server])
        ->set('icon', $upload)
        ->call('uploadIcon')
        ->assertReturned(false);

    expect($this->server->refresh()->icon_path)->toBeNull();
});

it('removes a server icon', function () {
    $path = giveServerIcon($this->server);

    Livewire::test(Icon::class, ['server' => $this->server])
        ->call('removeIcon')
        ->assertHasNoErrors();

    expect($this->server->refresh()->icon_path)->toBeNull();
    Storage::disk('images')->assertMissing($path);
});

it('deletes the icon file with the server', function () {
    $path = giveServerIcon($this->server);

    $this->server->forceDelete();

    Storage::disk('images')->assertMissing($path);
});

it('gives the server tables the icon URL and the description', function () {
    giveServerIcon($this->server);
    $this->server->update(['description' => 'Edge node']);
    $this->server->refresh();

    $facts = Livewire::test(ServerIndex::class)->instance()->serverTableFacts($this->server);

    expect($facts['iconUrl'])->toBe(route('server.icon', ['server_uuid' => $this->server->uuid, 'v' => $this->server->updated_at->timestamp]))
        ->and($facts['description'])->toBe('Edge node');
});

it('keeps a transparent 256px png icon as a png', function () {
    Storage::fake('images');
    // A 1×1 transparent PNG: the browser sends its 256px crop as a PNG, so the transparency stays.
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==');
    $upload = UploadedFile::fake()->createWithContent('server-icon.png', $png);

    app(ServerIconStorageService::class)->storeServer($this->server, $upload);

    expect($this->server->fresh()->icon_path)->toBe("server-icons/{$this->server->uuid}/icon.png");
    expect(Storage::disk('images')->get("server-icons/{$this->server->uuid}/icon.png"))->toBe($png);

    $this->get(route('server.icon', ['server_uuid' => $this->server->uuid]))
        ->assertOk()
        ->assertHeader('content-type', 'image/png');
});
