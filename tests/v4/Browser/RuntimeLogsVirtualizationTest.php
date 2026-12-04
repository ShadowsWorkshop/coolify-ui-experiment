<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;

uses(RefreshDatabase::class);

beforeEach(function () {
    config()->set('app.maintenance.store', 'array');
    $this->stack = seedBrowserResourceStack();

    // 50,000 timestamped lines, the maximum the viewer accepts.
    $this->bigLog = implode("\n", array_map(
        fn (int $i) => sprintf('2026-09-28T10:%02d:%02d.%09dZ log line %05d', intdiv($i, 3600) % 60, intdiv($i, 60) % 60, $i, $i),
        range(1, 50000),
    ));

    Process::fake(function (PendingProcess $process) {
        if (str_contains($process->command, '--since')) {
            return Process::result(output: '2026-09-28T23:59:59Z streamed line after since');
        }
        if (str_contains($process->command, 'docker logs')) {
            return Process::result(output: $this->bigLog);
        }

        return Process::result();
    });
});

function openSentinelLogs(): mixed
{
    return visit('/login')
        ->fill('email', 'test@example.com')
        ->fill('password', 'password')
        ->click('Login')
        ->assertSee('Dashboard');
}

it('shows 50,000 lines a page at a time, newest first', function () {
    $page = openSentinelLogs()->navigate("/server/{$this->stack['server']->uuid}/sentinel/logs");

    $page->assertSee('log line 50000')
        ->assertDontSee('log line 00001')
        ->assertSee('1–25 of 50000');

    expect($page->script('document.querySelectorAll("[data-log-line]").length'))->toBe(25);

    $page->click('[data-log-pager] [aria-label="Next page"]')
        ->wait(0.3)
        ->assertSee('log line 49975')
        ->assertDontSee('log line 50000');

    $page->screenshot(filename: 'runtime-logs-paged');
});

it('searches all loaded lines, highlights matches and goes to the next one', function () {
    $page = openSentinelLogs();

    $page->script('localStorage.setItem("coolify-log-format", "coolify")');
    $page->navigate("/server/{$this->stack['server']->uuid}/sentinel/logs")
        ->assertSee('log line 50000')
        ->click('[data-log-search] .ui-search-pill')
        ->type('[data-log-search] input', 'line 4999')
        ->wait(0.6)
        ->assertSee('log line 49990');

    expect($page->script('document.querySelectorAll(".log-highlight").length'))->toBe(10)
        ->and($page->script('document.querySelector(".log-highlight").textContent'))->toBe('line 4999');

    $page->click('[data-log-match="next"]')
        ->wait(0.3);

    expect($page->script('[...document.querySelectorAll("[data-log-match-count]")].find((el) => el.offsetParent).textContent'))->toBe('1 of 10');
});

it('moves ctrl+f to the log search and lets a second ctrl+f reach the browser', function () {
    $page = openSentinelLogs()->navigate("/server/{$this->stack['server']->uuid}/sentinel/logs");

    $page->assertSee('log line 50000')
        ->script('document.activeElement.blur()');

    $page->keys('body', 'Control+f');

    expect($page->script('document.activeElement.getAttribute("aria-label")'))->toBe('Find in logs');

    expect($page->script('(() => {
        const event = new KeyboardEvent("keydown", { key: "f", ctrlKey: true, bubbles: true, cancelable: true });
        document.activeElement.dispatchEvent(event);
        return event.defaultPrevented;
    })()'))->toBeFalse();
});

it('adds streamed lines at the top while Live is on', function () {
    $page = openSentinelLogs()->navigate("/server/{$this->stack['server']->uuid}/sentinel/logs");

    $page->assertSee('log line 50000')
        ->wait(3)
        ->assertSee('streamed line after since');

    expect($page->script('document.querySelector("[data-log-line]").textContent'))->toContain('streamed line after since');
});

it('falls back to the default level filters when the saved filters are invalid', function () {
    $page = openSentinelLogs();

    $page->script('localStorage.setItem("coolify-log-filters", "{")');
    $page->navigate("/server/{$this->stack['server']->uuid}/sentinel/logs")
        ->assertSee('log line 50000');

    $page->script('localStorage.setItem("coolify-log-filters", JSON.stringify({ info: false }))');
    $page->navigate("/server/{$this->stack['server']->uuid}/sentinel/logs")
        ->wait(1)
        ->assertDontSee('log line 50000');
});

it('switches the log format and remembers the choice', function () {
    $page = openSentinelLogs();

    $page->script('localStorage.removeItem("coolify-log-format")');
    $page->navigate("/server/{$this->stack['server']->uuid}/sentinel/logs")
        ->assertSee('log line 50000');

    expect($page->script('document.querySelector("[data-log-view]").dataset.logView'))->toBe('coolify')
        ->and($page->script('document.querySelectorAll("[data-log-line] [data-log-badge]").length'))->toBeGreaterThan(0);

    $page->click('[data-log-display-options]')
        ->click('[data-log-format="plain"]')
        ->wait(0.3);

    expect($page->script('document.querySelector("[data-log-line]").textContent'))->toBe('log line 50000');

    $page->click('[data-log-format="json"]')
        ->wait(0.3);

    expect($page->script('JSON.parse(document.querySelector("[data-log-line]").textContent).message'))->toBe('log line 50000');

    $page->navigate("/server/{$this->stack['server']->uuid}/sentinel/logs")
        ->assertSee('log line 50000');

    expect($page->script('document.querySelector("[data-log-view]").dataset.logView'))->toBe('json');
});
