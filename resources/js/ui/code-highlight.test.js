import { test } from 'node:test';
import assert from 'node:assert/strict';

import { codeLinesHtml, highlightLine, highlightLines, indentLevels, languageFor } from './code-highlight.js';

test('yaml: the same HTML as App\\Support\\CodeHighlight', () => {
    assert.equal(highlightLine('volumes:', 'yaml'), '<span class="ui-code-key">volumes</span><span class="ui-code-punct">:</span>');
    assert.equal(
        highlightLine('  - /data/ssl/ca.crt:/etc/ca.crt:ro', 'yaml'),
        '  <span class="ui-code-punct">- </span><span class="ui-code-string">/data/ssl/ca.crt:/etc/ca.crt:ro</span>',
    );
    const line = highlightLine('    image: "postgres:17" # the database', 'yml');
    assert.ok(line.includes('<span class="ui-code-string">&quot;postgres:17&quot;</span>'));
    assert.ok(line.includes('<span class="ui-code-comment"># the database</span>'));
    assert.ok(highlightLine('replicas: 3', 'yaml').includes('<span class="ui-code-number">3</span>'));
});

test('a comment has the comment color in every language', () => {
    for (const language of ['yaml', 'env', 'caddyfile']) {
        assert.equal(highlightLine('# test edit', language), '<span class="ui-code-comment"># test edit</span>');
    }
});

test('env and plain text are escaped', () => {
    assert.equal(highlightLine('A=b&c', 'env'), '<span class="ui-code-key">A</span><span class="ui-code-punct">=</span><span class="ui-code-string">b&amp;c</span>');
    assert.equal(highlightLine('<b>', null), '&lt;b&gt;');
});

test('caddyfile: addresses, directives, matchers, placeholders', () => {
    assert.equal(
        highlightLine('example.com, *.example.com {', 'caddyfile'),
        '<span class="ui-code-site">example.com</span><span class="ui-code-punct">,</span> <span class="ui-code-site">*.example.com</span> <span class="ui-code-punct">{</span>',
    );
    assert.equal(highlightLine('import /dynamic/*.caddy', 'caddy'), '<span class="ui-code-key">import</span> /dynamic/*.caddy');
    assert.equal(
        highlightLine('  reverse_proxy @api {$UPSTREAM} 30s', 'caddyfile'),
        '  <span class="ui-code-key">reverse_proxy</span> <span class="ui-code-matcher">@api</span> <span class="ui-code-placeholder">{$UPSTREAM}</span> <span class="ui-code-number">30s</span>',
    );
});

test('caddyfile: a matcher at the start of a line is followed by what it matches', () => {
    assert.equal(highlightLine('  @api path /api/*', 'caddyfile'), '  <span class="ui-code-matcher">@api</span> <span class="ui-code-key">path</span> /api/*');
});

test('html: tags, attributes, values, comments and entities', () => {
    assert.equal(
        highlightLine('<a href="/x" hidden>A &amp; B</a>', 'html'),
        '<span class="ui-code-punct">&lt;</span><span class="ui-code-key">a</span> <span class="ui-code-attr">href</span><span class="ui-code-punct">=</span><span class="ui-code-string">&quot;/x&quot;</span> <span class="ui-code-attr">hidden</span><span class="ui-code-punct">&gt;</span>A <span class="ui-code-number">&amp;amp;</span> B<span class="ui-code-punct">&lt;/</span><span class="ui-code-key">a</span><span class="ui-code-punct">&gt;</span>',
    );
    assert.equal(highlightLine('<!-- note -->', 'htm'), '<span class="ui-code-comment">&lt;!-- note --&gt;</span>');
    assert.equal(highlightLine('a < b', 'html'), 'a &lt; b');
    assert.equal(languageFor('error-pages/503.html'), 'html');
    assert.equal(languageFor('old.HTM'), 'html');
});

test('html keeps its state from line to line: comments, style and script', () => {
    const html = highlightLines(['<!-- one', 'two -->', '<style>', '/* a', 'b */', '.x { color: #fff; }', '</style>', '<script>', 'const a = `t', 'u`; // e', '</script>'], 'html');
    assert.equal(html[1], '<span class="ui-code-comment">two --&gt;</span>');
    assert.equal(html[4], '<span class="ui-code-comment">b */</span>');
    assert.ok(html[5].includes('<span class="ui-code-attr">.x</span>') && html[5].includes('<span class="ui-code-key">color</span>') && html[5].includes('<span class="ui-code-number">#fff</span>'));
    assert.ok(html[8].includes('<span class="ui-code-key">const</span>') && html[8].includes('<span class="ui-code-string">`t</span>'));
    assert.ok(html[9].includes('<span class="ui-code-string">u`</span>') && html[9].includes('<span class="ui-code-comment">// e</span>'));
});

test('languageFor knows the Caddy names', () => {
    for (const name of ['Caddyfile', 'dynamic/Caddyfile', 'a.caddyfile', 'coolify.caddy']) assert.equal(languageFor(name), 'caddyfile');
    assert.equal(languageFor('Caddyfile.autosave'), null);
    assert.equal(languageFor('docker-compose.yml'), 'yaml');
    assert.equal(languageFor('.env.local'), 'env');
});

test('indent levels: a blank line takes the smaller level of its neighbours', () => {
    assert.deepEqual(indentLevels(['a:', '  b:', '    c: 1', '', '  d: 2']), [0, 1, 2, 1, 1]);
});

test('code lines: an empty line keeps its height, guides follow the indent', () => {
    const html = codeLinesHtml(['a:', '', '  b: 1'], 'yaml');
    assert.equal(html.match(/class="ui-files-line"/g).length, 3);
    assert.ok(html.includes('&nbsp;'));
    assert.ok(html.includes('style="width: 2ch"'));
});
