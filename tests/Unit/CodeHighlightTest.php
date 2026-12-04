<?php

use App\Support\CodeHighlight;

$plain = fn (string $html) => html_entity_decode(strip_tags($html), ENT_QUOTES);

it('colors the key and the value of an env line and keeps the text', function () use ($plain) {
    $line = 'DATABASE_URL=postgres://USER:PASSWORD@db:5432/DB?sslmode=verify-full&sslrootcert=/etc/ssl/certs/coolify-ca.crt';
    $html = CodeHighlight::line($line, 'env');

    expect($html)->toStartWith('<span class="ui-code-key">DATABASE_URL</span><span class="ui-code-punct">=</span><span class="ui-code-string">postgres://')
        ->and($html)->toContain('verify-full&amp;sslrootcert=')
        ->and($plain($html))->toBe($line)
        ->and(CodeHighlight::line('# a note', 'env'))->toBe('<span class="ui-code-comment"># a note</span>')
        ->and(CodeHighlight::line('not a variable', 'dotenv'))->toBe('not a variable');
});

it('colors yaml keys, list marks, values and comments, and does not read a volume as a key', function () use ($plain) {
    expect(CodeHighlight::line('volumes:', 'yaml'))->toBe('<span class="ui-code-key">volumes</span><span class="ui-code-punct">:</span>');

    $volume = '  - /data/coolify/ssl/coolify-ca.crt:/etc/ssl/certs/coolify-ca.crt:ro';
    expect(CodeHighlight::line($volume, 'yaml'))
        ->toBe('  <span class="ui-code-punct">- </span><span class="ui-code-string">/data/coolify/ssl/coolify-ca.crt:/etc/ssl/certs/coolify-ca.crt:ro</span>');

    $line = '    image: "postgres:17" # the database';
    $html = CodeHighlight::line($line, 'yml');
    expect($html)->toContain('<span class="ui-code-key">image</span><span class="ui-code-punct">:</span>')
        ->and($html)->toContain('<span class="ui-code-string">&quot;postgres:17&quot;</span>')
        ->and($html)->toContain('<span class="ui-code-comment"># the database</span>')
        ->and($plain($html))->toBe($line)
        ->and(CodeHighlight::line('replicas: 3', 'yaml'))->toContain('<span class="ui-code-number">3</span>')
        ->and(CodeHighlight::line('enabled: true', 'yaml'))->toContain('<span class="ui-code-number">true</span>')
        ->and($plain(CodeHighlight::line('  url: http://a/#top', 'yaml')))->toBe('  url: http://a/#top');
});

it('finds the language of a Caddy file by its name', function () {
    foreach (['Caddyfile', 'dynamic/Caddyfile', 'site.caddyfile', 'coolify.caddy', 'default_redirect_503.caddy', 'APP.CADDY'] as $name) {
        expect(CodeHighlight::languageFor($name))->toBe('caddyfile');
    }

    expect(CodeHighlight::languageFor('Caddyfile.autosave'))->toBeNull()
        ->and(CodeHighlight::languageFor('coolify.yaml'))->toBe('yaml')
        ->and(CodeHighlight::supports('caddyfile'))->toBeTrue()
        ->and(CodeHighlight::supports('caddy'))->toBeTrue();
});

it('colors a Caddyfile: addresses, directives, matchers, placeholders, strings, numbers, braces, comments', function () use ($plain) {
    expect(CodeHighlight::line('example.com, *.example.com {', 'caddyfile'))
        ->toBe('<span class="ui-code-site">example.com</span><span class="ui-code-punct">,</span> <span class="ui-code-site">*.example.com</span> <span class="ui-code-punct">{</span>')
        ->and(CodeHighlight::line(':8080 {', 'caddyfile'))->toContain('<span class="ui-code-site">:8080</span>')
        ->and(CodeHighlight::line('(common) {', 'caddyfile'))->toContain('<span class="ui-code-site">(common)</span>')
        ->and(CodeHighlight::line('{$DOMAIN} {', 'caddyfile'))->toStartWith('<span class="ui-code-placeholder">{$DOMAIN}</span>')
        ->and(CodeHighlight::line('import /dynamic/*.caddy', 'caddyfile'))->toBe('<span class="ui-code-key">import</span> /dynamic/*.caddy')
        ->and(CodeHighlight::line('}', 'caddyfile'))->toBe('<span class="ui-code-punct">}</span>')
        ->and(CodeHighlight::line('# a note', 'caddyfile'))->toBe('<span class="ui-code-comment"># a note</span>');

    expect(CodeHighlight::line('    @api path /api/*', 'caddyfile'))
        ->toBe('    <span class="ui-code-matcher">@api</span> <span class="ui-code-key">path</span> /api/*')
        ->and(CodeHighlight::line('    reverse_proxy @api app:3000', 'caddyfile'))
        ->toBe('    <span class="ui-code-key">reverse_proxy</span> <span class="ui-code-matcher">@api</span> app:3000')
        ->and(CodeHighlight::line('    respond "host {http.request.host}" 200 # ok', 'caddyfile'))
        ->toBe('    <span class="ui-code-key">respond</span> <span class="ui-code-string">&quot;host </span><span class="ui-code-placeholder">{http.request.host}</span><span class="ui-code-string">&quot;</span> <span class="ui-code-number">200</span> <span class="ui-code-comment"># ok</span>')
        ->and(CodeHighlight::line('    lb_try_duration 30s', 'caddyfile'))->toContain('<span class="ui-code-number">30s</span>')
        ->and(CodeHighlight::line('example.com { respond "ok" }', 'caddyfile'))->toContain('<span class="ui-code-key">respond</span>');

    foreach (['  header_up X-Real-IP {remote_host}', "a.example.com:443/x, b {", 'tls `a b` "unclosed', "\t@x {", '<script> & "'] as $line) {
        expect($plain(CodeHighlight::line($line, 'caddyfile')))->toBe($line);
    }
});

it('colors html: tags, attributes, values, comments and entities', function () use ($plain) {
    expect(CodeHighlight::languageFor('error-pages/503.html'))->toBe('html')
        ->and(CodeHighlight::languageFor('old.HTM'))->toBe('html')
        ->and(CodeHighlight::supports('html'))->toBeTrue()
        ->and(CodeHighlight::supports('htm'))->toBeTrue()
        ->and(CodeHighlight::line('<a href="/x" hidden>A &amp; B</a>', 'html'))
        ->toBe('<span class="ui-code-punct">&lt;</span><span class="ui-code-key">a</span> <span class="ui-code-attr">href</span><span class="ui-code-punct">=</span><span class="ui-code-string">&quot;/x&quot;</span> <span class="ui-code-attr">hidden</span><span class="ui-code-punct">&gt;</span>A <span class="ui-code-number">&amp;amp;</span> B<span class="ui-code-punct">&lt;/</span><span class="ui-code-key">a</span><span class="ui-code-punct">&gt;</span>')
        ->and(CodeHighlight::line('<!-- note -->', 'html'))->toBe('<span class="ui-code-comment">&lt;!-- note --&gt;</span>')
        ->and(CodeHighlight::line('a < b', 'html'))->toBe('a &lt; b');

    foreach (['<!doctype html>', '<img src=a.png alt=\'x\' />', '<p class="open', 'body { color: red; }', '<a b="c>d">'] as $line) {
        expect($plain(CodeHighlight::line($line, 'html')))->toBe($line);
    }
});

it('keeps the state of html from line to line: comments, tags, style and script', function () use ($plain) {
    $lines = ['<!-- one', 'two -->', '<style>', '/* a', 'b */', '.x { color: #fff; }', '</style>', '<script>', '/* c', 'd */', 'const a = `t', 'u`; // e', '</script>', '<a', '  href="/x', 'y">z</a>'];
    $html = CodeHighlight::lines($lines, 'html');

    expect($html[1])->toBe('<span class="ui-code-comment">two --&gt;</span>')
        ->and($html[3])->toBe('<span class="ui-code-comment">/* a</span>')
        ->and($html[4])->toBe('<span class="ui-code-comment">b */</span>')
        ->and($html[5])->toContain('<span class="ui-code-attr">.x</span>', '<span class="ui-code-key">color</span>', '<span class="ui-code-number">#fff</span>')
        ->and($html[9])->toBe('<span class="ui-code-comment">d */</span>')
        ->and($html[10])->toContain('<span class="ui-code-key">const</span>', '<span class="ui-code-string">`t</span>')
        ->and($html[11])->toContain('<span class="ui-code-string">u`</span>', '<span class="ui-code-comment">// e</span>')
        ->and($html[12])->toContain('<span class="ui-code-key">script</span>')
        ->and($html[14])->toContain('<span class="ui-code-attr">href</span>', '<span class="ui-code-string">&quot;/x</span>')
        ->and($html[15])->toContain('<span class="ui-code-string">y&quot;</span>');

    foreach ($lines as $i => $line) {
        expect($plain($html[$i]))->toBe($line);
    }
});

it('escapes code in other languages and leaves it without colors', function () {
    expect(CodeHighlight::supports('yaml'))->toBeTrue()
        ->and(CodeHighlight::supports('env'))->toBeTrue()
        ->and(CodeHighlight::supports('bash'))->toBeFalse()
        ->and(CodeHighlight::supports(null))->toBeFalse()
        ->and(CodeHighlight::line('<b>echo</b>', 'bash'))->toBe('&lt;b&gt;echo&lt;/b&gt;');
});
