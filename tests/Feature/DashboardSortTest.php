<?php

use App\Livewire\Dashboard;
use App\Models\InstanceSettings;
use App\Models\PrivateKey;
use App\Models\Project;
use App\Models\Server;
use App\Models\Team;
use App\Models\User;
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

    $this->actingAs($this->user);
    session(['currentTeam' => $this->team]);
});

// The dashboard tables sort in the browser (x-ui.table, resources/js/ui/data.js uiTable): the server
// renders the rows in name order with sortable headers and the sort values of the cells.
it('renders the starred projects in name order with sortable headers', function () {
    foreach ([9, 1, 2] as $number) {
        $project = Project::factory()->create([
            'team_id' => $this->team->id,
            'name' => sprintf('sort-project-%02d', $number),
        ]);
        $this->user->stars()->create(['starrable_type' => Project::class, 'starrable_id' => $project->id, 'position' => $number]);
    }

    Livewire::test(Dashboard::class)
        ->assertSeeInOrder(['sort-project-01', 'sort-project-02', 'sort-project-09'])
        ->assertSeeHtml('x-data="uiTable(')
        ->assertSeeHtml('&quot;persist&quot;:&quot;dashboard-projects&quot;')
        ->assertSeeHtml('data-column="name" data-type="text"')
        ->assertSeeHtml('data-column="resources" data-type="number"')
        ->assertSeeHtml('data-sort-key="resources"')
        ->assertSeeHtml('data-sort="0"')
        ->assertSeeHtml('data-row-link');
});

it('renders the starred servers with numeric usage columns and their status', function () {
    $privateKey = PrivateKey::factory()->create(['team_id' => $this->team->id]);
    $servers = collect(['charlie-host', 'alpha-host', 'bravo-host'])->map(fn (string $name) => Server::factory()->create([
        'team_id' => $this->team->id,
        'private_key_id' => $privateKey->id,
        'name' => $name,
    ]));
    $servers->each(fn (Server $server, int $position) => $this->user->stars()->create(['starrable_type' => Server::class, 'starrable_id' => $server->id, 'position' => $position]));
    $servers[0]->settings->update(['force_disabled' => true]);

    Livewire::test(Dashboard::class)
        ->assertSeeInOrder(['alpha-host', 'bravo-host', 'charlie-host'])
        ->assertSeeHtml('data-column="cpu" data-type="number"')
        ->assertSeeHtml('data-column="inbound" data-type="number"')
        ->assertSeeHtml('data-column="outbound" data-type="number"')
        ->assertDontSeeHtml('data-column="containers"')
        ->assertDontSeeHtml('data-column="load"')
        ->assertSeeHtml('Disabled')
        ->assertSeeHtml('aria-label="Resize Server column"');
});

it('has no server-side sort any more', function () {
    expect(method_exists(Dashboard::class, 'setProjectSort'))->toBeFalse()
        ->and(method_exists(Dashboard::class, 'setServerSort'))->toBeFalse();
});
