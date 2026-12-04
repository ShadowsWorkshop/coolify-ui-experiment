<?php

namespace App\Support;

/**
 * Unified diffs (git diff, git show) → files, hunks and lines for <x-ui.diff>: a port of patch.ts of the web library's
 * DiffView. Reads `diff --git` headers (added, deleted, renamed, copied, mode changes, binary), plain `--- / +++` diffs
 * too, and counts lines per hunk, so content that looks like a header ("--- x") stays content. Also: rows with syntax
 * colors (CodeHighlight) and word-level change marks.
 */
final class DiffPatch
{
    private const HUNK = '/^@@ -(\d+)(?:,(\d+))? \+(\d+)(?:,(\d+))? @@ ?(.*)$/';

    /**
     * Parses a unified diff with one or more files.
     *
     * @return list<array{path: string, oldPath: ?string, status: string, binary: bool, additions: int, deletions: int, hunks: list<array>, oldMode: ?string, newMode: ?string, similarity: ?int}>
     */
    public static function parse(string $patch): array
    {
        $files = [];
        $f = null;
        $h = null;
        $oldLeft = $newLeft = $oldNo = $newNo = 0;

        $start = function (string $oldPath, string $path) use (&$files, &$f, &$h) {
            $files[] = ['path' => $path, 'oldPath' => $oldPath !== $path ? $oldPath : null, 'status' => 'modified', 'binary' => false,
                'additions' => 0, 'deletions' => 0, 'hunks' => [], 'oldMode' => null, 'newMode' => null, 'similarity' => null];
            $f = array_key_last($files);
            $h = null;
        };

        foreach (explode("\n", $patch) as $raw) {
            $line = str_ends_with($raw, "\r") ? substr($raw, 0, -1) : $raw;
            // Inside a hunk: its line counts say how many lines belong to it.
            if ($h !== null && $f !== null && ($oldLeft > 0 || $newLeft > 0)) {
                $c = $line[0] ?? '';
                if ($c === '+') {
                    $files[$f]['hunks'][$h]['lines'][] = ['kind' => 'add', 'text' => substr($line, 1), 'old' => null, 'new' => $newNo++, 'noNewline' => false];
                    $files[$f]['additions']++;
                    $newLeft--;

                    continue;
                }
                if ($c === '-') {
                    $files[$f]['hunks'][$h]['lines'][] = ['kind' => 'del', 'text' => substr($line, 1), 'old' => $oldNo++, 'new' => null, 'noNewline' => false];
                    $files[$f]['deletions']++;
                    $oldLeft--;

                    continue;
                }
                // Some tools drop the space of an empty context line.
                if ($c === ' ' || $line === '') {
                    $files[$f]['hunks'][$h]['lines'][] = ['kind' => 'context', 'text' => substr($line, 1), 'old' => $oldNo++, 'new' => $newNo++, 'noNewline' => false];
                    $oldLeft--;
                    $newLeft--;

                    continue;
                }
                if ($c === '\\') {
                    self::markNoNewline($files[$f]['hunks'][$h]['lines']);

                    continue;
                }
                // Anything else ends the hunk early (a cut patch).
                $oldLeft = $newLeft = 0;
            }
            if (str_starts_with($line, '\\') && $h !== null) {
                self::markNoNewline($files[$f]['hunks'][$h]['lines']);

                continue;
            }
            if (str_starts_with($line, 'diff --git ')) {
                [$a, $b] = self::gitPaths(substr($line, 11));
                $start($a, $b);
            } elseif (preg_match(self::HUNK, $line, $m)) {
                if ($f === null) {
                    $start('', '');
                }
                $oldNo = (int) $m[1];
                $newNo = (int) $m[3];
                $oldLeft = ($m[2] ?? '') === '' ? 1 : (int) $m[2];
                $newLeft = ($m[4] ?? '') === '' ? 1 : (int) $m[4];
                $files[$f]['hunks'][] = ['header' => trim(substr($line, 0, strlen($line) - strlen($m[5]))), 'section' => $m[5],
                    'oldStart' => $oldNo, 'newStart' => $newNo, 'lines' => []];
                $h = array_key_last($files[$f]['hunks']);
            } elseif (str_starts_with($line, '--- ')) {
                $old = self::cleanPath(substr($line, 4));
                // A plain diff (no "diff --git"): each "---" after a hunk starts a new file.
                if ($f === null || $files[$f]['hunks'] !== []) {
                    $start($old, $old);
                }
                if ($old === '/dev/null') {
                    $files[$f]['status'] = 'added';
                } elseif ($files[$f]['path'] === '') {
                    $files[$f]['path'] = $old;
                } elseif ($old !== $files[$f]['path']) {
                    $files[$f]['oldPath'] = $old;
                }
            } elseif (str_starts_with($line, '+++ ') && $f !== null) {
                $path = self::cleanPath(substr($line, 4));
                if ($path === '/dev/null') {
                    $files[$f]['status'] = 'deleted';
                } else {
                    $file = &$files[$f];
                    if ($file['oldPath'] === null && $file['path'] !== '' && $file['path'] !== $path && $file['status'] !== 'added') {
                        $file['oldPath'] = $file['path'];
                    }
                    $file['path'] = $path;
                    if ($file['oldPath'] === $path) {
                        $file['oldPath'] = null;
                    }
                    unset($file);
                }
            } elseif ($f === null) {
                continue;
            } elseif (str_starts_with($line, 'new file mode ')) {
                $files[$f]['status'] = 'added';
                $files[$f]['newMode'] = substr($line, 14);
            } elseif (str_starts_with($line, 'deleted file mode ')) {
                $files[$f]['status'] = 'deleted';
                $files[$f]['oldMode'] = substr($line, 18);
            } elseif (str_starts_with($line, 'old mode ')) {
                $files[$f]['oldMode'] = substr($line, 9);
            } elseif (str_starts_with($line, 'new mode ')) {
                $files[$f]['newMode'] = substr($line, 9);
            } elseif (str_starts_with($line, 'rename from ')) {
                $files[$f]['oldPath'] = self::cleanPath(substr($line, 12));
                $files[$f]['status'] = 'renamed';
            } elseif (str_starts_with($line, 'rename to ')) {
                $files[$f]['path'] = self::cleanPath(substr($line, 10));
                $files[$f]['status'] = 'renamed';
            } elseif (str_starts_with($line, 'copy from ')) {
                $files[$f]['oldPath'] = self::cleanPath(substr($line, 10));
                $files[$f]['status'] = 'copied';
            } elseif (str_starts_with($line, 'copy to ')) {
                $files[$f]['path'] = self::cleanPath(substr($line, 8));
                $files[$f]['status'] = 'copied';
            } elseif (preg_match('/^(?:dis)?similarity index (\d+)%/', $line, $m)) {
                $files[$f]['similarity'] = (int) $m[1];
            } elseif (str_starts_with($line, 'Binary files ') || $line === 'GIT binary patch') {
                $files[$f]['binary'] = true;
            }
        }
        // A deleted file is named by its old path.
        foreach ($files as &$file) {
            if ($file['status'] === 'deleted' && $file['oldPath'] !== null) {
                $file['path'] = $file['oldPath'];
                $file['oldPath'] = null;
            }
            if ($file['status'] === 'modified' && $file['oldPath'] !== null) {
                $file['status'] = 'renamed';
            }
        }

        return $files;
    }

    /** Rows for the unified view: a hunk header, then its lines in order (['hunk' => …] or a cell ['line', 'html']). */
    public static function unifiedRows(array $file): array
    {
        $cells = self::cells($file);
        $rows = [];
        foreach ($file['hunks'] as $hi => $hunk) {
            $rows[] = ['hunk' => $hunk];
            foreach ($hunk['lines'] as $li => $line) {
                $rows[] = $cells[$hi][$li];
            }
        }

        return $rows;
    }

    /** Rows for the split view: removed lines on the left, added lines on the right (side by side within a change block), context on both sides. */
    public static function splitRows(array $file): array
    {
        $cells = self::cells($file);
        $rows = [];
        foreach ($file['hunks'] as $hi => $hunk) {
            $rows[] = ['hunk' => $hunk];
            $lines = $hunk['lines'];
            for ($i = 0; $i < count($lines);) {
                if ($lines[$i]['kind'] === 'context') {
                    $rows[] = ['left' => $cells[$hi][$i], 'right' => $cells[$hi][$i]];
                    $i++;

                    continue;
                }
                $dels = $adds = [];
                while ($i < count($lines) && $lines[$i]['kind'] === 'del') {
                    $dels[] = $cells[$hi][$i++];
                }
                while ($i < count($lines) && $lines[$i]['kind'] === 'add') {
                    $adds[] = $cells[$hi][$i++];
                }
                for ($n = 0; $n < max(count($dels), count($adds)); $n++) {
                    $rows[] = ['left' => $dels[$n] ?? null, 'right' => $adds[$n] ?? null];
                }
            }
        }

        return $rows;
    }

    /** Lines shown for a file (to decide whether it is too large to show at once). */
    public static function lineCount(array $file): int
    {
        return array_sum(array_map(fn ($hunk) => count($hunk['lines']) + 1, $file['hunks']));
    }

    /** Digits of the largest line number (the width of the number columns). */
    public static function digits(array $file): int
    {
        $last = end($file['hunks']);

        return strlen((string) ($last ? max($last['oldStart'], $last['newStart']) + count($last['lines']) : 1));
    }

    /** What a file without hunks says. */
    public static function note(array $file): string
    {
        return match (true) {
            $file['binary'] => 'Binary file not shown.',
            $file['oldMode'] !== null && $file['newMode'] !== null && $file['oldMode'] !== $file['newMode'] => "File mode changed from {$file['oldMode']} to {$file['newMode']}.",
            $file['status'] === 'renamed' => 'File renamed without changes.',
            $file['status'] === 'copied' => 'File copied without changes.',
            in_array($file['status'], ['added', 'deleted'], true) => 'Empty file.',
            default => 'No changes.',
        };
    }

    /**
     * The changed middle of two similar lines (shared start and end removed, widened to whole words), as character
     * ranges [[from, to] in a, [from, to] in b], or null when nearly all of the line changed.
     */
    public static function changedRange(string $a, string $b): ?array
    {
        $a = mb_str_split($a);
        $b = mb_str_split($b);
        $la = count($a);
        $lb = count($b);
        $max = min($la, $lb);
        $s = 0;
        while ($s < $max && $a[$s] === $b[$s]) {
            $s++;
        }
        $e = 0;
        while ($e < $max - $s && $a[$la - 1 - $e] === $b[$lb - 1 - $e]) {
            $e++;
        }
        $word = fn (string $char) => (bool) preg_match('/\w/', $char);
        while ($s > 0 && $word($a[$s - 1])) {
            $s--;
        }
        $ea = $la - $e;
        $eb = $lb - $e;
        while ($ea < $la && $eb < $lb && $word($a[$ea])) {
            $ea++;
            $eb++;
        }
        $shared = $s + ($la - $ea);
        if ($shared < 3 || $shared < min($la, $lb) * 0.25) {
            return null;
        }

        return [[$s, $ea], [$s, $eb]];
    }

    /** Syntax colors per line and word marks for paired changes: [hunk index][line index] => ['line' => …, 'html' => …]. */
    private static function cells(array $file): array
    {
        $language = CodeHighlight::languageFor($file['path']);
        $out = [];
        foreach ($file['hunks'] as $hi => $hunk) {
            $lines = $hunk['lines'];
            // Pair the n-th removed line of a change block with its n-th added line.
            $ranges = [];
            for ($i = 0; $i < count($lines);) {
                if ($lines[$i]['kind'] !== 'del') {
                    $i++;

                    continue;
                }
                $j = $i;
                while ($j < count($lines) && $lines[$j]['kind'] === 'del') {
                    $j++;
                }
                $k = $j;
                while ($k < count($lines) && $lines[$k]['kind'] === 'add') {
                    $k++;
                }
                for ($n = 0; $n < min($j - $i, $k - $j); $n++) {
                    $range = self::changedRange($lines[$i + $n]['text'], $lines[$j + $n]['text']);
                    if ($range) {
                        $ranges[$i + $n] = $range[0];
                        $ranges[$j + $n] = $range[1];
                    }
                }
                $i = $k;
            }
            foreach ($lines as $li => $line) {
                $out[$hi][$li] = ['line' => $line, 'html' => self::mark(CodeHighlight::line($line['text'], $language), $ranges[$li] ?? null)];
            }
        }

        return $out;
    }

    /** Wraps the characters in [from, to) of highlighted HTML in <span class="ui-diff-mark">, across its token spans. */
    private static function mark(string $html, ?array $range): string
    {
        if ($range === null || $range[0] >= $range[1]) {
            return $html;
        }
        [$from, $to] = $range;
        $at = 0;
        $out = '';
        foreach (preg_split('/(<[^>]*>)/', $html, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) as $part) {
            if ($part[0] === '<') {
                $out .= $part;

                continue;
            }
            $chars = mb_str_split(html_entity_decode($part, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $end = $at + count($chars);
            $cuts = [$at, min(max($from, $at), $end), min(max($to, $at), $end), $end];
            for ($k = 0; $k < 3; $k++) {
                if ($cuts[$k + 1] > $cuts[$k]) {
                    $text = htmlspecialchars(implode('', array_slice($chars, $cuts[$k] - $at, $cuts[$k + 1] - $cuts[$k])), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                    $out .= $k === 1 ? '<span class="ui-diff-mark">'.$text.'</span>' : $text;
                }
            }
            $at = $end;
        }

        return $out;
    }

    private static function markNoNewline(array &$lines): void
    {
        if ($lines !== []) {
            $lines[array_key_last($lines)]['noNewline'] = true;
        }
    }

    /** "a/src/x.ts" → "src/x.ts"; '"a/sp ace"' → "sp ace"; a trailing tab + timestamp goes. */
    private static function cleanPath(string $raw): string
    {
        $p = trim(explode("\t", $raw)[0]);
        if (strlen($p) >= 2 && str_starts_with($p, '"') && str_ends_with($p, '"')) {
            $p = str_replace(['\\t', '\\n'], ["\t", "\n"], (string) preg_replace('/\\\\(["\\\\])/', '$1', substr($p, 1, -1)));
        }

        return $p === '/dev/null' ? $p : (string) preg_replace('#^[ab]/#', '', $p);
    }

    /** The two paths of "diff --git a/x b/y" (also with spaces in names). */
    private static function gitPaths(string $rest): array
    {
        if ((str_starts_with($rest, '"') || str_ends_with($rest, '"'))
            && preg_match('/^("(?:[^"\\\\]|\\\\.)*"|\S+) ("(?:[^"\\\\]|\\\\.)*"|\S+)$/', $rest, $q)) {
            return [self::cleanPath($q[1]), self::cleanPath($q[2])];
        }
        // Same name on both sides: "a/" + X + " b/" + X.
        $double = strlen($rest) - 5;
        if ($double >= 0 && $double % 2 === 0) {
            $half = intdiv($double, 2);
            if (substr($rest, 2, $half) === substr($rest, 5 + $half)) {
                return [substr($rest, 2, $half), substr($rest, 5 + $half)];
            }
        }

        return preg_match('/^a\/(.+?) b\/(.+)$/', $rest, $m) ? [$m[1], $m[2]] : [$rest, $rest];
    }
}
