<?php

use App\Livewire\Dashboard;
use App\Models\InstanceSettings;
use App\Models\Project;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    Queue::fake();

    InstanceSettings::unguarded(fn () => InstanceSettings::query()->create(['id' => 0]));

    $this->user = User::factory()->create();
    $this->team = Team::factory()->create();
    $this->user->teams()->attach($this->team, ['role' => 'owner']);

    $this->actingAs($this->user);
    session(['currentTeam' => $this->team]);
});

it('remembers the view of each dashboard section on its own', function () {
    Livewire::test(Dashboard::class)->call('saveListView', 'dashboard_projects', 'grid');

    expect(Cookie::queued("coolify_{$this->user->id}_dashboard_projects_view")?->getValue())->toBe('grid')
        ->and(Cookie::queued("coolify_{$this->user->id}_dashboard_servers_view"))->toBeNull();

    $this->withUnencryptedCookie("coolify_{$this->user->id}_dashboard_projects_view", 'grid')
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee("viewMode: 'grid'", false)
        ->assertSee("viewMode: 'table'", false);
});

it('shows only starred projects on home and links to all projects', function () {
    Livewire::test(Dashboard::class)->assertDontSee(route('project.index'), false);

    $starred = Project::factory()->create(['team_id' => $this->team->id, 'name' => 'Pinned Project']);
    Project::factory()->create(['team_id' => $this->team->id, 'name' => 'Other Project']);

    // "Open <name>" is the card link; the names alone are also in Recent activity (audit log).
    Livewire::test(Dashboard::class)
        ->assertSee(route('project.index'), false)
        ->assertSee('No favorites yet')
        ->assertDontSee('Open Pinned Project')
        ->call('toggleStar', $starred->uuid)
        ->assertSee('Open Pinned Project')
        ->assertDontSee('Open Other Project')
        ->assertDontSee('No favorites yet')
        ->call('toggleStar', $starred->uuid)
        ->assertDontSee('Open Pinned Project');

    expect($this->user->stars()->count())->toBe(0);
});
