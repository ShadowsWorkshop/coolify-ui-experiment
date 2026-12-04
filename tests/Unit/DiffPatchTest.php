<?php

use App\Support\DiffPatch;

it('reads files, statuses and line numbers from a git patch', function () {
    $files = DiffPatch::parse(implode("\n", [
        'diff --git a/a.yaml b/a.yaml', '--- a/a.yaml', '+++ b/a.yaml', '@@ -1,3 +1,3 @@ http', ' a: 1', '-b: 2', '+b: 3', ' c: 4',
        'diff --git a/new.yaml b/new.yaml', '--- /dev/null', '+++ b/new.yaml', '@@ -0,0 +1,1 @@', '+--- x',
        'diff --git a/old.yaml b/old.yaml', '--- a/old.yaml', '+++ /dev/null', '@@ -1 +0,0 @@', '-gone',
        'diff --git a/x b/y', 'similarity index 100%', 'rename from x', 'rename to y',
    ]));

    expect(array_column($files, 'status', 'path'))->toBe(['a.yaml' => 'modified', 'new.yaml' => 'added', 'old.yaml' => 'deleted', 'y' => 'renamed'])
        ->and($files[0]['hunks'][0]['section'])->toBe('http')
        ->and($files[0]['hunks'][0]['header'])->toBe('@@ -1,3 +1,3 @@')
        ->and(array_map(fn ($l) => [$l['kind'], $l['old'], $l['new']], $files[0]['hunks'][0]['lines']))
        ->toBe([['context', 1, 1], ['del', 2, null], ['add', null, 2], ['context', 3, 3]])
        // A line that looks like a header stays content: the hunk counts say it belongs to the hunk.
        ->and($files[1]['hunks'][0]['lines'][0]['text'])->toBe('--- x')
        ->and($files[3]['oldPath'])->toBe('x')
        ->and(DiffPatch::note($files[3]))->toBe('File renamed without changes.');
});

it('marks the changed words of paired lines over the syntax colors', function () {
    [$file] = DiffPatch::parse("--- a/a.yaml\n+++ b/a.yaml\n@@ -1 +1 @@\n-image: traefik:v3.6\n+image: traefik:v3.7\n");
    $rows = DiffPatch::unifiedRows($file);

    expect(DiffPatch::changedRange('image: traefik:v3.6', 'image: traefik:v3.7'))->toBe([[18, 19], [18, 19]])
        ->and(DiffPatch::changedRange('abc', 'xyz'))->toBeNull()
        ->and($rows[1]['html'])->toBe('<span class="ui-code-key">image</span><span class="ui-code-punct">:</span> <span class="ui-code-string">traefik:v3.<span class="ui-diff-mark">6</span></span>')
        ->and(DiffPatch::splitRows($file)[1]['left']['line']['kind'])->toBe('del')
        ->and(DiffPatch::splitRows($file)[1]['right']['line']['kind'])->toBe('add');
});
