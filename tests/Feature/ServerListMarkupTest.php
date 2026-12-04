<?php

use App\Actions\Star\ToggleStar;
use App\Livewire\Dashboard;
use App\Livewire\Server\Index as ServerIndex;
use App\Models\InstanceSettings;
use App\Models\Server;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

uses(RefreshDatabase::class);

/*
 * Guard: JavaScript inside a Blade attribute (x-data="{ … }") must not hold a double quote. One ends the
 * attribute early, the rest of the code becomes stray attributes and page text, and Alpine gets no
 * component (a comment with quotes in the /servers x-data broke the whole page). These tests parse the
 * rendered HTML like a browser does and check that every x-data is whole.
 */

beforeEach(function () {
    Queue::fake();

    InstanceSettings::unguarded(fn () => InstanceSettings::query()->create(['id' => 0]));

    $this->user = User::factory()->create();
    $this->team = Team::factory()->create();
    $this->user->teams()->attach($this->team, ['role' => 'owner']);
    $this->server = Server::factory()->create(['team_id' => $this->team->id, 'description' => 'Edge node']);
    $this->server->settings->update(['is_reachable' => true, 'is_usable' => true, 'force_disabled' => true]);

    $this->actingAs($this->user);
    session(['currentTeam' => $this->team]);
});

function parsedHtml(string $html): DOMXPath
{
    $dom = new DOMDocument;
    $previous = libxml_use_internal_errors(true);
    $dom->loadHTML('<?xml encoding="UTF-8"><body>'.$html.'</body>');
    libxml_clear_errors();
    libxml_use_internal_errors($previous);

    return new DOMXPath($dom);
}

/** Each x-data is a whole object literal or a whole call, as written in the view. */
function expectWholeXData(DOMXPath $xpath): void
{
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
}

it('renders the /servers list root with its whole x-data and only its own attributes', function () {
    $xpath = parsedHtml(Livewire::test(ServerIndex::class)->html());

    $roots = collect(iterator_to_array($xpath->query('//*[@x-keep-on-back]')))
        ->filter(fn (DOMElement $element) => str_contains($element->getAttribute('x-data'), 'viewMode'));
    expect($roots)->toHaveCount(1);

    $root = $roots->first();
    $data = trim($root->getAttribute('x-data'));
    expect($data)->toStartWith('{')
        ->toEndWith('}')
        ->toContain('othersSummary')
        ->toContain('serverStatusSummary(')
        ->toContain('setViewMode(mode)');
    $names = collect(iterator_to_array($root->attributes))->map(fn (DOMAttr $attribute) => $attribute->name)->values()->all();
    expect($names)->toEqualCanonicalizing(['x-data', 'x-keep-on-back', 'class']);

    // No code leaked into the page as text.
    expect($xpath->document->textContent)->not->toContain('this.otherServers');
    expectWholeXData($xpath);
});

it('renders the home page servers with whole x-data attributes', function () {
    app(ToggleStar::class)->handle($this->user, $this->server);
    $xpath = parsedHtml(Livewire::test(Dashboard::class)->html());

    $section = collect(iterator_to_array($xpath->query('//*[@x-keep-on-back]')))
        ->first(fn (DOMElement $element) => str_contains($element->getAttribute('x-data'), 'dashboard_servers'));
    expect($section)->not->toBeNull()
        ->and(trim($section->getAttribute('x-data')))->toEndWith('}');

    // The table row of the starred server: its facts with the badge note are one whole call.
    $rows = collect(iterator_to_array($xpath->query('//*[@x-data]')))
        ->filter(fn (DOMElement $element) => str_starts_with(trim($element->getAttribute('x-data')), 'serverTableRow('));
    expect($rows)->toHaveCount(1)
        ->and($rows->first()->getAttribute('x-data'))->toContain('Coolify does not connect');

    expectWholeXData($xpath);
});

it('gives the /servers and home page server tables a Columns menu for their kept table key', function () {
    app(ToggleStar::class)->handle($this->user, $this->server);

    foreach ([[ServerIndex::class, 'servers-table'], [Dashboard::class, 'dashboard-servers-table']] as [$component, $key]) {
        $xpath = parsedHtml(Livewire::test($component)->html());

        // The menu: one whole uiTableColumns call with the key, only in the table view.
        $menus = $xpath->query("//*[@x-data=\"uiTableColumns('{$key}')\"]");
        expect($menus->length)->toBe(1)
            ->and($menus->item(0)->getAttribute('x-show'))->toBe("viewMode === 'table'");

        // The tables it finds by that key; Actions always shows; the usage note follows the usage columns.
        $tables = $xpath->query("//*[@data-ui-table=\"{$key}\"]");
        expect($tables->length)->toBeGreaterThanOrEqual(1);
        $table = $tables->item(0);
        expect($xpath->query('.//*[@data-hideable="false"]', $table)->item(0)?->textContent)->toContain('Actions')
            ->and($xpath->query('.//*[@data-column="name"]', $table)->length)->toBe(1);

        expectWholeXData($xpath);
    }

    $xpath = parsedHtml(Livewire::test(Dashboard::class)->html());
    expect($xpath->query('//*[@data-span="cpu memory disk inbound outbound"]')->length)->toBe(1);
});

it('keeps the badge next to the server name and gives the card and row links the full name as title', function () {
    $this->server->update(['name' => 'Legacy API - US East']);
    app(ToggleStar::class)->handle($this->user, $this->server);
    $xpath = parsedHtml(Livewire::test(Dashboard::class)->html());

    // Home page card and row (server-rendered): the links carry the full name.
    $titles = collect(iterator_to_array($xpath->query('//a[@title]')))->map(fn (DOMElement $link) => $link->getAttribute('title'));
    expect($titles->filter(fn ($title) => $title === 'Legacy API - US East'))->toHaveCount(2);

    // The name and its badge share one name line (a container that can collapse the badge to its dot);
    // the badge keeps its label as text (screen readers) and as tooltip.
    $lines = iterator_to_array($xpath->query('//*[contains(concat(" ", @class, " "), " server-name-line ")]'));
    expect($lines)->not->toBeEmpty();
    foreach ($lines as $line) {
        expect($xpath->query('./*[contains(concat(" ", @class, " "), " server-name ")]', $line)->length)->toBe(1);
        expect($xpath->query('./*[contains(concat(" ", @class, " "), " ui-badge ")]', $line)->length)->toBe(1);
        // The card badge is server-rendered; the table row badge is an Alpine binding (checked below).
        $badges = $xpath->query('./*[contains(concat(" ", @class, " "), " server-card-badge ")]', $line);
        if ($badges->length === 0) {
            continue;
        }
        // No tooltip: a tooltip lifts the badge above the row link, and a click on it would not open the server.
        expect($badges->item(0)->getAttribute('data-state'))->toBe('disabled')
            ->and($badges->item(0)->hasAttribute('data-tooltip'))->toBeFalse()
            ->and(trim($badges->item(0)->textContent))->toBe('Disabled');
    }

    // When the badge collapses to its dot, the status line under the name starts with the state word: the card
    // head carries the state for the container query, and its status line has the word as text.
    $heads = iterator_to_array($xpath->query('//*[contains(concat(" ", @class, " "), " server-card-head ")]'));
    expect($heads)->toHaveCount(1)
        ->and($heads[0]->getAttribute('data-state'))->toBe('disabled');
    $line = $xpath->query('.//*[contains(concat(" ", @class, " "), " server-status-line ")]', $heads[0])->item(0);
    expect($line)->not->toBeNull()
        ->and($line->getAttribute('data-text'))->toBe('yes');
    $word = $xpath->query('./*[contains(concat(" ", @class, " "), " server-state-label ")]', $line)->item(0);
    expect(trim($word->textContent))->toBe('Disabled')
        ->and($word->isSameNode($xpath->query('./*', $line)->item(0)))->toBeTrue()
        ->and(str_contains($line->textContent, 'Coolify does not connect'))->toBeTrue();

    // /servers (Alpine templates): the card and row links bind the name as title; the badges bind their state.
    $list = Livewire::test(ServerIndex::class)->html();
    expect($list)->toContain(' :title="server.name"')
        ->toContain('x-bind:title="server.name"')
        ->toContain('x-bind:data-state="server.badge?.state"')
        ->toContain('x-bind:data-state="facts.badge?.state"')
        // The state word of a collapsed badge, on the card and the row status lines; the row name line can grow.
        ->toContain('x-bind:data-tone="server.badge?.tone" x-text="server.badge?.label"')
        ->toContain('x-bind:data-tone="facts.badge?.tone" x-text="facts.badge?.label"')
        ->toContain('server-name-line min-h-5')
        ->not->toContain('data-tooltip="facts.badge')
        ->not->toContain('data-tooltip="server.badge');
});
