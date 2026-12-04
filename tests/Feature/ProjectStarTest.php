<?php

use App\Livewire\Project\Index as ProjectIndex;
use App\Livewire\Server\Index as ServerIndex;
use App\Livewire\StarToggle;
use App\Models\InstanceSettings;
use App\Models\Project;
use App\Models\Server;
use App\Models\Star;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    Queue::fake();

    InstanceSettings::unguarded(fn () => InstanceSettings::query()->create(['id' => 0]));

    $this->user = User::factory()->create();
    $this->team = Team::factory()->create();
    $this->user->teams()->attach($this->team, ['role' => 'owner']);
    $this->project = Project::factory()->create(['team_id' => $this->team->id]);

    $this->actingAs($this->user);
    session(['currentTeam' => $this->team]);
});

it('lets a team member star and unstar a project', function () {
    Livewire::test(StarToggle::class, ['resource' => $this->project])
        ->call('toggle')
        ->assertSet('starred', true);

    expect(Star::query()->where('user_id', $this->user->id)
        ->where('starrable_type', Project::class)->where('starrable_id', $this->project->id)->exists())->toBeTrue();

    Livewire::test(StarToggle::class, ['resource' => $this->project])
        ->call('toggle')
        ->assertSet('starred', false);

    expect(Star::query()->count())->toBe(0);
});

it('stars a project from the projects list and marks it as starred', function () {
    Livewire::test(ProjectIndex::class)
        ->call('toggleStar', $this->project->uuid)
        ->assertReturned(true);

    expect($this->user->stars()->where('starrable_type', Project::class)->pluck('starrable_id')->all())->toBe([$this->project->id]);

    Livewire::test(ProjectIndex::class)
        ->assertViewHas('projectsJs', fn (array $projects) => $projects[0]['starred'] === true);
});

it('does not let a user outside the team star a project', function () {
    $outsider = User::factory()->create();
    $otherTeam = Team::factory()->create();
    $outsider->teams()->attach($otherTeam, ['role' => 'owner']);
    $this->actingAs($outsider);
    session(['currentTeam' => $otherTeam]);

    Livewire::test(StarToggle::class, ['resource' => $this->project])->assertForbidden();

    expect(Star::query()->count())->toBe(0);
});

it('does not find a project of another team from the projects list', function () {
    $otherProject = Project::factory()->create(['team_id' => Team::factory()->create()->id]);

    expect(fn () => Livewire::test(ProjectIndex::class)->call('toggleStar', $otherProject->uuid))
        ->toThrow(ModelNotFoundException::class);

    expect(Star::query()->count())->toBe(0);
});

it('removes the stars of a deleted project', function () {
    $this->user->stars()->create(['starrable_type' => Project::class, 'starrable_id' => $this->project->id, 'position' => 0]);

    $this->project->delete();

    expect(Star::query()->count())->toBe(0);
});

it('stars a server from the servers list', function () {
    $server = Server::factory()->create(['team_id' => $this->team->id]);

    Livewire::test(ServerIndex::class)
        ->call('toggleStar', $server->uuid)
        ->assertReturned(true);

    expect($this->user->stars()->where('starrable_type', Server::class)->pluck('starrable_id')->all())->toBe([$server->id]);
});
