<?php

use App\Livewire\Project\Application\InternalAccess;
use App\Models\Application;
use App\Models\Environment;
use App\Models\Project;
use App\Models\Server;
use App\Models\Team;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

it('shows the internal hostname state until a container is found', function () {
    $team = Team::factory()->create();
    $project = Project::factory()->create(['team_id' => $team->id]);
    $environment = Environment::factory()->create(['project_id' => $project->id]);
    $server = Server::factory()->create(['id' => 50, 'team_id' => $team->id]);
    $destination = $server->standaloneDockers()->firstOrFail();
    $application = Application::factory()->create([
        'environment_id' => $environment->id,
        'destination_id' => $destination->id,
        'destination_type' => $destination->getMorphClass(),
        'ports_exposes' => '3000',
    ]);

    Livewire::test(InternalAccess::class, ['application' => $application])
        ->assertSee('aria-label="Internal hostname"', false)
        ->assertSee('Loading…')
        ->set('currentInternalHostnameLoaded', true)
        ->assertSee('Not deployed yet')
        ->set('currentInternalHostname', 'app-abc123')
        ->assertSee('value="app-abc123"', false);
});
