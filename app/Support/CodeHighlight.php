<?php

namespace App\Support;

/**
 * Syntax colors for <x-ui.code.block language="yaml|env|caddyfile|html">: one line of code in, escaped HTML out, with
 * <span class="ui-code-…"> around keys, values, numbers, comments and punctuation. A few rules per language (as the
 * highlighter of the web library, components/code/highlight.ts); it is not a parser.
 * resources/js/ui/code-highlight.js has the same rules for the editor of x-ui.files: change both.
 */
class CodeHighlight
{
    private const ALIASES = ['yml' => 'yaml', 'dotenv' => 'env', 'caddy' => 'caddyfile', 'htm' => 'html', 'sh' => 'shell', 'bash' => 'shell'];

    private const QUOTED = '"(?:[^"\\\\]|\\\\.)*"|\'[^\']*\'';

    /** A placeholder of Caddy: {http.request.host}, {$ENV}, {$ENV:default}. */
    private const CADDY_PLACEHOLDER = '\\{[^\\s{}"\'`]+\\}';

    private const HTML_START = ['m' => 'html', 'raw' => '', 'value' => false, 'quote' => ''];

    /** CSS in <style>, in order: [what it matches, its color]. */
    private const CSS_RULES = [
        ['/\s+/A', null],
        ['/"(?:[^"\\\\]|\\\\.)*"?/As', 'string'],
        ['/\'(?:[^\'\\\\]|\\\\.)*\'?/As', 'string'],
        ['/@[\w-]+/A', 'key'],
        ['/#[0-9a-f]{3,8}(?![\w-])/Ai', 'number'],
        ['/[.#][a-z_-][\w-]*/Ai', 'attr'],
        ['/[a-z_-][\w-]*(?=\s*:[^{;}]{0,500}(?:;|\}|$))/ADi', 'key'],
        ['/-?(?:\d+\.?\d*|\.\d+)(?:%|[a-z]+)?/Ai', 'number'],
        ['/[a-z_-][\w-]*/Ai', null],
        ['/[{}:;,()>+~*\[\]=!\/]/A', 'punct'],
        ['/[^\x00-\x7F]+/A', null],
    ];

    /** JavaScript in <script>, in order; `word`: a keyword, a literal or a plain name. */
    private const JS_RULES = [
        ['/\s+/A', null],
        ['/\/\/.*/As', 'comment'],
        ['/"(?:[^"\\\\]|\\\\.)*"?/As', 'string'],
        ['/\'(?:[^\'\\\\]|\\\\.)*\'?/As', 'string'],
        ['/0x[0-9a-f]+|\d+(?:\.\d+)?/Ai', 'number'],
        ['/[A-Za-z_$][\w$]*/A', 'word'],
        ['/[{}()\[\];,.=+\-*%<>!&|?:^~]+|\//A', 'punct'],
        ['/[^\x00-\x7F]+/A', null],
    ];

    private const JS_LITERALS = ['true', 'false', 'null', 'undefined'];

    private const JS_KEYWORDS = ['async', 'await', 'break', 'case', 'catch', 'class', 'const', 'continue', 'default', 'delete', 'do', 'else', 'export', 'extends', 'finally', 'for', 'from', 'function', 'if', 'import', 'in', 'instanceof', 'let', 'new', 'of', 'return', 'static', 'super', 'switch', 'this', 'throw', 'try', 'typeof', 'var', 'void', 'while', 'yield'];

    public static function supports(?string $language): bool
    {
        return in_array(self::ALIASES[$language] ?? $language, ['yaml', 'env', 'caddyfile', 'html', 'shell'], true);
    }

    /** The language of a file name (as languageFor of the web library), when it has colors here: yaml, env, caddyfile or html. */
    public static function languageFor(string $fileName): ?string
    {
        $name = strtolower(basename($fileName));

        return match (true) {
            $name === '.env' || str_starts_with($name, '.env.') || str_ends_with($name, '.env') => 'env',
            str_ends_with($name, '.yml') || str_ends_with($name, '.yaml') => 'yaml',
            $name === 'caddyfile' || str_ends_with($name, '.caddyfile') || str_ends_with($name, '.caddy') => 'caddyfile',
            str_ends_with($name, '.html') || str_ends_with($name, '.htm') => 'html',
            default => null,
        };
    }

    public static function line(string $line, ?string $language): string
    {
        return match (self::ALIASES[$language] ?? $language) {
            'yaml' => self::yaml($line),
            'env' => self::env($line),
            'caddyfile' => self::caddyfile($line),
            'html' => self::html($line),
            'shell' => self::shell($line),
            default => self::escape($line),
        };
    }

    /**
     * A shell command line: the command after the start, |, ;, && or || (key), flags (attr), quoted text (string),
     * $variables and {{ Go templates }} (placeholder), numbers, operators (punct) and # comments.
     */
    private static function shell(string $line): string
    {
        $rules = [
            ['/\s+/A', null],
            ['/(?<!\S)#.*/As', 'comment'],
            ['/"(?:[^"\\\\]|\\\\.)*"?/As', 'string'],
            ['/\'[^\']*\'?/As', 'string'],
            ['/\$\{[^}]*\}?|\$[A-Za-z_?$!#@*0-9][\w]*/A', 'placeholder'],
            ['/\{\{.*?\}\}/A', 'placeholder'],
            ['/&&|\|\||[|;&<>()]|\d?>&?\d?/A', 'punct'],
            ['/--?[A-Za-z][\w-]*(?:=[^\s|;&]*)?/A', 'attr'],
            ['/\d+(?:\.\d+)?(?![\w.:\/-])/A', 'number'],
            ['/[^\s|;&<>()"\'$]+/A', 'word'],
            ['/./As', null],
        ];
        $html = '';
        $pos = 0;
        $command = true;
        $length = strlen($line);
        while ($pos < $length) {
            foreach ($rules as [$pattern, $type]) {
                if (($token = self::at($pattern, $line, $pos)) === null || $token === '') {
                    continue;
                }
                if ($type === 'word') {
                    $html .= $command ? self::token('key', $token) : self::escape($token);
                    $command = false;
                } else {
                    $html .= $type === null ? self::escape($token) : self::token($type, $token);
                    if ($type === 'punct' && preg_match('/^(?:\|\||&&|[|;(])$/', $token)) {
                        $command = true;
                    } elseif ($type !== null && $type !== 'punct') {
                        $command = false;
                    }
                }
                $pos += strlen($token);
                break;
            }
        }

        return $html;
    }

    /** `# comment`, or `[export ]KEY=value`. */
    private static function env(string $line): string
    {
        if (preg_match('/^\s*#/', $line)) {
            return self::token('comment', $line);
        }
        if (! preg_match('/^(\s*(?:export\s+)?)([A-Za-z_][A-Za-z0-9_.]*)(=)(.*)$/', $line, $part)) {
            return self::escape($line);
        }

        return self::escape($part[1]).self::token('key', $part[2]).self::token('punct', $part[3]).self::token('string', $part[4]);
    }

    /** `[- ][key:] [value] [# comment]`. A key needs a space or the line end after its colon (`a:b` is a value). */
    private static function yaml(string $line): string
    {
        // A key may hold a <placeholder> (traefik.http.routers.<router>.rule).
        $key = '(?:'.self::QUOTED.'|[\w.\-\/<>]+)';
        if (! preg_match('/^(\s*)(-\s+|-$)?(?:('.$key.')(\s*:)(?=\s|$))?(.*)$/', $line, $part)) {
            return self::escape($line);
        }
        // The value, and a comment after it (a # at the start or after a space, outside quotes).
        preg_match('/^((?:'.self::QUOTED.'|[^"\'#]|(?<=\S)#|["\'])*?)((?:(?<=\s)|^)#.*)?$/', $part[5], $rest);
        $value = $rest[1] ?? $part[5];
        $lead = strlen($value) - strlen(ltrim($value));
        $scalar = rtrim(substr($value, $lead));
        $tail = substr($value, $lead + strlen($scalar));
        $type = match (true) {
            $scalar === '' => null,
            (bool) preg_match('/^-?\d+(?:\.\d+)?$/', $scalar),
            in_array(strtolower($scalar), ['true', 'false', 'null', 'yes', 'no', 'on', 'off', '~'], true) => 'number',
            (bool) preg_match('/^[|>][+-]?$/', $scalar) => 'punct',
            in_array($scalar[0], ['[', '{', '&', '*'], true) => null,
            default => 'string',
        };

        return self::escape($part[1]).self::token('punct', $part[2]).self::token('key', $part[3]).self::token('punct', $part[4])
            .self::escape(substr($value, 0, $lead)).($type ? self::token($type, $scalar) : self::escape($scalar)).self::escape($tail)
            .self::token('comment', $rest[2] ?? '');
    }

    /**
     * One line of a Caddyfile. Without the lines around it, the place tells what a word is: at the start of a line with
     * no indent, before a `{` or when it looks like an address, it is a site address; else the first word is a directive.
     */
    private static function caddyfile(string $line): string
    {
        preg_match_all('/\s+|#.*|"(?:[^"\\\\]|\\\\.)*(?:"|$)|`[^`]*(?:`|$)|\S+/', $line, $found);
        $tokens = $found[0];
        $words = array_values(array_filter($tokens, fn ($token) => ! preg_match('/^[\s#]/', $token)));
        $first = $words[0] ?? '';
        $site = $first !== '' && ! preg_match('/^\s/', $line) && ! in_array($first, ['{', '}'], true) && ! in_array($first[0], ['@', '"', '`'], true)
            && (end($words) === '{' || preg_match('/^(?:https?:\/\/|:\d|\*|\{\$|localhost(?:[:,\/]|$)|[\w-]+(?:\.[\w-]+)+(?::\d+)?(?:\/.*)?,?$)/i', $first));

        $html = '';
        $atStart = true;
        foreach ($tokens as $token) {
            if (preg_match('/^\s/', $token)) {
                $html .= self::escape($token);
            } elseif ($token[0] === '#') {
                $html .= self::token('comment', $token);
            } elseif ($token === '{' || $token === '}') {
                // What follows a brace on the same line starts again: `example.com { respond "ok" }`.
                $html .= self::token('punct', $token);
                $site = false;
                $atStart = true;
            } else {
                $html .= match (true) {
                    $token[0] === '"' || $token[0] === '`' => self::caddyParts('string', $token),
                    $token[0] === '@' => self::token('matcher', $token),
                    (bool) $site => self::caddyParts('site', rtrim($token, ',')).self::token('punct', str_ends_with($token, ',') ? ',' : ''),
                    $atStart => self::caddyParts('key', $token),
                    (bool) preg_match('/^(?:-?\d+(?:\.\d+)?[a-z]*|:\d+)$/i', $token) => self::token('number', $token),
                    default => self::caddyParts(null, $token),
                };
                // After `@name` at the start comes what it matches: `@api path /api/*`.
                $atStart = $atStart && $token[0] === '@';
            }
        }

        return $html;
    }

    /** A word or a string, with its placeholders in their own color. */
    private static function caddyParts(?string $type, string $text): string
    {
        $html = '';
        foreach (preg_split('/('.self::CADDY_PLACEHOLDER.')/', $text, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) as $part) {
            $html .= match (true) {
                (bool) preg_match('/^'.self::CADDY_PLACEHOLDER.'$/', $part) => self::token('placeholder', $part),
                $type !== null => self::token($type, $part),
                default => self::escape($part),
            };
        }

        return $html;
    }

    /** A file's lines with colors. HTML keeps its state from line to line (comments, tags, <style> and <script>). */
    public static function lines(array $lines, ?string $language): array
    {
        if ((self::ALIASES[$language] ?? $language) !== 'html') {
            return array_map(fn ($line) => self::line($line, $language), $lines);
        }
        $state = self::HTML_START;
        $out = [];
        foreach ($lines as $line) {
            [$out[], $state] = self::htmlLine($line, $state);
        }

        return $out;
    }

    /** The text that a regular expression matches at this place, or null. */
    private static function at(string $pattern, string $text, int $pos): ?string
    {
        return preg_match($pattern, $text, $match, 0, $pos) ? $match[0] : null;
    }

    private static function html(string $line): string
    {
        return self::htmlLine($line, self::HTML_START)[0];
    }

    /** @return array{string, array{m: string, raw: string, value: bool, quote: string}} the HTML, and the state after the line */
    private static function htmlLine(string $line, array $state): array
    {
        $pos = 0;
        $length = strlen($line);
        $html = '';
        while ($pos < $length) {
            $mode = $state['m'];
            if ($mode === 'comment' || $mode === 'tagq') {
                $mark = $mode === 'comment' ? '-->' : $state['quote'];
                $end = strpos($line, $mark, $pos);
                $stop = $end === false ? $length : $end + strlen($mark);
                $html .= self::token($mode === 'comment' ? 'comment' : 'string', substr($line, $pos, $stop - $pos));
                $pos = $stop;
                if ($end !== false) {
                    $state['m'] = $mode === 'comment' ? 'html' : 'tag';
                }
            } elseif ($mode === 'tag') {
                if (($token = self::at('/\s+/A', $line, $pos)) !== null) {
                    $html .= self::escape($token);
                } elseif (($token = self::at('/\/?>/A', $line, $pos)) !== null) {
                    $html .= self::token('punct', $token);
                    $state['m'] = $token === '/>' ? 'html' : (['style' => 'css', 'script' => 'js'][$state['raw']] ?? 'html');
                } elseif ($line[$pos] === '"' || $line[$pos] === "'") {
                    $end = strpos($line, $line[$pos], $pos + 1);
                    $token = $end === false ? substr($line, $pos) : substr($line, $pos, $end + 1 - $pos);
                    $html .= self::token('string', $token);
                    $state['value'] = false;
                    if ($end === false) {
                        $state = [...$state, 'm' => 'tagq', 'quote' => $line[$pos]];
                    }
                } elseif ($state['value']) {
                    $token = self::at('/[^\s>]+/A', $line, $pos);
                    $html .= self::token('string', $token);
                    $state['value'] = false;
                } elseif ($line[$pos] === '=' || $line[$pos] === '/') {
                    $token = $line[$pos];
                    $html .= self::token('punct', $token);
                    $state['value'] = $token === '=';
                } else {
                    $token = self::at('/[^\s=>"\'\/]+/A', $line, $pos);
                    $html .= self::token('attr', $token);
                }
                $pos += strlen($token);
            } elseif ($mode === 'html') {
                if (substr_compare($line, '<!--', $pos, 4) === 0) {
                    $state['m'] = 'comment';
                } elseif (($token = self::at('/<![^>]*>?/A', $line, $pos)) !== null) {
                    $html .= self::token('punct', $token);
                    $pos += strlen($token);
                } elseif (($token = self::at('/<\/?[a-z][^\s<>\/]*/Ai', $line, $pos)) !== null) {
                    $open = $token[1] === '/' ? 2 : 1;
                    $name = substr($token, $open);
                    $html .= self::token('punct', substr($token, 0, $open)).self::token('key', $name);
                    $lower = strtolower($name);
                    $state = [...$state, 'm' => 'tag', 'value' => false, 'raw' => $open === 1 && in_array($lower, ['style', 'script'], true) ? $lower : ''];
                    $pos += strlen($token);
                } elseif (($token = self::at('/&(?:[a-z][a-z0-9]*|#\d+|#x[0-9a-f]+);/Ai', $line, $pos)) !== null) {
                    $html .= self::token('number', $token);
                    $pos += strlen($token);
                } else {
                    $token = self::at('/[^<&]+/A', $line, $pos) ?? $line[$pos];
                    $html .= self::escape($token);
                    $pos += strlen($token);
                }
            } else {
                // <style> or <script>: up to its end tag, whatever comes before it.
                $isCss = $mode === 'css' || $mode === 'cssc';
                $close = stripos($line, $isCss ? '</style' : '</script', $pos);
                $stop = $close === false ? $length : $close;
                [$part, $mode] = $isCss ? self::css(substr($line, $pos, $stop - $pos), $mode) : self::js(substr($line, $pos, $stop - $pos), $mode);
                $html .= $part;
                $pos = $stop;
                $state['m'] = $close === false ? $mode : 'html';
            }
        }

        return [$html, $state];
    }

    /** @return array{string, string} */
    private static function css(string $text, string $mode): array
    {
        $pos = 0;
        $length = strlen($text);
        $html = '';
        while ($pos < $length) {
            if ($mode === 'cssc') {
                $end = strpos($text, '*/', $pos);
                $stop = $end === false ? $length : $end + 2;
                $html .= self::token('comment', substr($text, $pos, $stop - $pos));
                $pos = $stop;
                $mode = $end === false ? 'cssc' : 'css';

                continue;
            }
            if (substr_compare($text, '/*', $pos, 2) === 0) {
                $mode = 'cssc';

                continue;
            }
            $type = null;
            foreach (self::CSS_RULES as [$pattern, $rule]) {
                if (($token = self::at($pattern, $text, $pos)) !== null) {
                    $type = $rule;
                    break;
                }
            }
            $token ??= $text[$pos];
            $html .= $type ? self::token($type, $token) : self::escape($token);
            $pos += strlen($token);
        }

        return [$html, $mode];
    }

    /** @return array{string, string} */
    private static function js(string $text, string $mode): array
    {
        $pos = 0;
        $length = strlen($text);
        $html = '';
        while ($pos < $length) {
            if ($mode === 'jsc') {
                $end = strpos($text, '*/', $pos);
                $stop = $end === false ? $length : $end + 2;
                $html .= self::token('comment', substr($text, $pos, $stop - $pos));
                $pos = $stop;
                $mode = $end === false ? 'jsc' : 'js';

                continue;
            }
            if ($mode === 'jst' || $text[$pos] === '`') {
                $start = $mode === 'jst' ? $pos : $pos + 1;
                preg_match('/(?:[^`\\\\]|\\\\.)*(`)?/As', $text, $match, 0, $start);
                $stop = $start + strlen($match[0]);
                $html .= self::token('string', substr($text, $pos, $stop - $pos));
                $pos = $stop;
                $mode = isset($match[1]) ? 'js' : 'jst';

                continue;
            }
            if (substr_compare($text, '/*', $pos, 2) === 0) {
                $mode = 'jsc';

                continue;
            }
            $type = null;
            foreach (self::JS_RULES as [$pattern, $rule]) {
                if (($token = self::at($pattern, $text, $pos)) !== null) {
                    $type = $rule;
                    break;
                }
            }
            $token ??= $text[$pos];
            if ($type === 'word') {
                $type = in_array($token, self::JS_LITERALS, true) ? 'number' : (in_array($token, self::JS_KEYWORDS, true) ? 'key' : null);
            }
            $html .= $type ? self::token($type, $token) : self::escape($token);
            $pos += strlen($token);
        }

        return [$html, $mode];
    }

    private static function token(string $type, string $text): string
    {
        return $text === '' ? '' : '<span class="ui-code-'.$type.'">'.self::escape($text).'</span>';
    }

    private static function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
