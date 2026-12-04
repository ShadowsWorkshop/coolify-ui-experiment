/**
 * Syntax colors in the browser, for the editor of x-ui.files: the same rules and the same HTML as
 * App\Support\CodeHighlight (change both). The classes \s and . are written out where JS and PCRE differ: PCRE without
 * the u flag has no Unicode spaces.
 */
const SPACE = ' \\t\\n\\v\\f\\r';
const S = `[${SPACE}]`;
const NOT_S = `[^${SPACE}]`;
const QUOTED = `"(?:[^"\\\\]|\\\\[^])*"|'[^']*'`;
const ALIASES = { yml: 'yaml', dotenv: 'env', caddy: 'caddyfile', htm: 'html' };
const PLACEHOLDER = `\\{[^${SPACE}{}"'\`]+\\}`;

const ENTITIES = { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' };

export function escapeHtml(text) {
    return text.replace(/[&<>"']/g, (char) => ENTITIES[char]);
}

const token = (type, text) => (text ? `<span class="ui-code-${type}">${escapeHtml(text)}</span>` : '');

// PHP's ltrim and rtrim without a list of characters.
const leadingBlank = (text) => /^[ \t\n\r\0\x0B]*/.exec(text)[0].length;
const trimEnd = (text) => text.replace(/[ \t\n\r\0\x0B]+$/, '');

const ENV_COMMENT = new RegExp(`^${S}*#`);
const ENV_LINE = new RegExp(`^(${S}*(?:export${S}+)?)([A-Za-z_][A-Za-z0-9_.]*)(=)([^]*)$`);

function env(line) {
    if (ENV_COMMENT.test(line)) return token('comment', line);
    const part = ENV_LINE.exec(line);
    if (!part) return escapeHtml(line);
    return escapeHtml(part[1]) + token('key', part[2]) + token('punct', part[3]) + token('string', part[4]);
}

const YAML_KEY = `(?:${QUOTED}|[\\w.\\-\\/<>]+)`;
const YAML_LINE = new RegExp(`^(${S}*)(-${S}+|-$)?(?:(${YAML_KEY})(${S}*:)(?=${S}|$))?([^]*)$`);
const YAML_VALUE = new RegExp(`^((?:${QUOTED}|[^"'#]|(?<=${NOT_S})#|["'])*?)((?:(?<=${S})|^)#[^]*)?$`);
const YAML_WORDS = ['true', 'false', 'null', 'yes', 'no', 'on', 'off', '~'];

function yamlType(scalar) {
    if (scalar === '') return null;
    if (/^-?\d+(?:\.\d+)?$/.test(scalar) || YAML_WORDS.includes(scalar.toLowerCase())) return 'number';
    if (/^[|>][+-]?$/.test(scalar)) return 'punct';
    return ['[', '{', '&', '*'].includes(scalar[0]) ? null : 'string';
}

function yaml(line) {
    const part = YAML_LINE.exec(line);
    if (!part) return escapeHtml(line);
    const rest = part[5];
    const found = YAML_VALUE.exec(rest);
    const value = found ? found[1] : rest;
    const lead = leadingBlank(value);
    const scalar = trimEnd(value.slice(lead));
    const tail = value.slice(lead + scalar.length);
    const type = yamlType(scalar);
    return (
        escapeHtml(part[1]) +
        token('punct', part[2] ?? '') +
        token('key', part[3] ?? '') +
        token('punct', part[4] ?? '') +
        escapeHtml(value.slice(0, lead)) +
        (type ? token(type, scalar) : escapeHtml(scalar)) +
        escapeHtml(tail) +
        token('comment', found?.[2] ?? '')
    );
}

const CADDY_TOKENS = new RegExp(`${S}+|#[^]*|"(?:[^"\\\\]|\\\\[^])*(?:"|$)|\`[^\`]*(?:\`|$)|${NOT_S}+`, 'g');
const CADDY_SPLIT = new RegExp(`(${PLACEHOLDER})`);
const CADDY_IS_PLACEHOLDER = new RegExp(`^${PLACEHOLDER}$`);
const CADDY_BLANK = new RegExp(`^${S}`);
const CADDY_ADDRESS = /^(?:https?:\/\/|:\d|\*|\{\$|localhost(?:[:,/]|$)|[\w-]+(?:\.[\w-]+)+(?::\d+)?(?:\/[^]*)?,?$)/i;

function caddyParts(type, text) {
    return text
        .split(CADDY_SPLIT)
        .filter(Boolean)
        .map((part) => {
            if (CADDY_IS_PLACEHOLDER.test(part)) return token('placeholder', part);
            return type ? token(type, part) : escapeHtml(part);
        })
        .join('');
}

function caddyfile(line) {
    const tokens = line.match(CADDY_TOKENS) ?? [];
    const words = tokens.filter((text) => !CADDY_BLANK.test(text) && text[0] !== '#');
    const first = words[0] ?? '';
    let site =
        first !== '' &&
        !CADDY_BLANK.test(line) &&
        first !== '{' &&
        first !== '}' &&
        !['@', '"', '`'].includes(first[0]) &&
        (words[words.length - 1] === '{' || CADDY_ADDRESS.test(first));
    let atStart = true;
    let html = '';
    for (const text of tokens) {
        if (CADDY_BLANK.test(text)) {
            html += escapeHtml(text);
        } else if (text[0] === '#') {
            html += token('comment', text);
        } else if (text === '{' || text === '}') {
            html += token('punct', text);
            site = false;
            atStart = true;
        } else {
            if (text[0] === '"' || text[0] === '`') html += caddyParts('string', text);
            else if (text[0] === '@') html += token('matcher', text);
            else if (site) html += caddyParts('site', text.replace(/,+$/, '')) + token('punct', text.endsWith(',') ? ',' : '');
            else if (atStart) html += caddyParts('key', text);
            else if (/^(?:-?\d+(?:\.\d+)?[a-z]*|:\d+)$/i.test(text)) html += token('number', text);
            else html += caddyParts(null, text);
            // After `@name` at the start comes what it matches: `@api path /api/*`.
            atStart = atStart && text[0] === '@';
        }
    }
    return html;
}

const HTML_START = { m: 'html', raw: '', value: false, quote: '' };
const sticky = (source, flags = '') => new RegExp(source, `y${flags}`);
const at = (re, text, pos) => {
    re.lastIndex = pos;
    return re.exec(text)?.[0] ?? null;
};
const BLANKS = sticky(`${S}+`);
const TAG_END = sticky('\\/?>');
const TAG_VALUE = sticky(`[^${SPACE}>]+`);
const TAG_ATTR = sticky(`[^${SPACE}=>"'\\/]+`);
const DOCTYPE = sticky('<![^>]*>?');
const TAG_OPEN = sticky(`<\\/?[a-z][^${SPACE}<>\\/]*`, 'i');
const ENTITY = sticky('&(?:[a-z][a-z0-9]*|#\\d+|#x[0-9a-f]+);', 'i');
const HTML_TEXT = sticky('[^<&]+');
const OTHER = '[^\\x00-\\x7F]+';
const STRINGS = [`"(?:[^"\\\\]|\\\\[^])*"?`, `'(?:[^'\\\\]|\\\\[^])*'?`];
const CSS_RULES = [
    [sticky(`${S}+`), null],
    [sticky(STRINGS[0]), 'string'],
    [sticky(STRINGS[1]), 'string'],
    [sticky('@[\\w-]+'), 'key'],
    [sticky('#[0-9a-f]{3,8}(?![\\w-])', 'i'), 'number'],
    [sticky('[.#][a-z_-][\\w-]*', 'i'), 'attr'],
    [sticky(`[a-z_-][\\w-]*(?=${S}*:[^{;}]{0,500}(?:;|\\}|$))`, 'i'), 'key'],
    [sticky('-?(?:\\d+\\.?\\d*|\\.\\d+)(?:%|[a-z]+)?', 'i'), 'number'],
    [sticky('[a-z_-][\\w-]*', 'i'), null],
    [sticky('[{}:;,()>+~*\\[\\]=!\\/]'), 'punct'],
    [sticky(OTHER), null],
];
const JS_RULES = [
    [sticky(`${S}+`), null],
    [sticky('\\/\\/[^]*'), 'comment'],
    [sticky(STRINGS[0]), 'string'],
    [sticky(STRINGS[1]), 'string'],
    [sticky('0x[0-9a-f]+|\\d+(?:\\.\\d+)?', 'i'), 'number'],
    [sticky('[A-Za-z_$][\\w$]*'), 'word'],
    [sticky('[{}()\\[\\];,.=+\\-*%<>!&|?:^~]+|\\/'), 'punct'],
    [sticky(OTHER), null],
];
const JS_TEMPLATE = sticky('(?:[^`\\\\]|\\\\[^])*(`)?');
const JS_LITERALS = ['true', 'false', 'null', 'undefined'];
const JS_KEYWORDS = ['async', 'await', 'break', 'case', 'catch', 'class', 'const', 'continue', 'default', 'delete', 'do', 'else', 'export', 'extends', 'finally', 'for', 'from', 'function', 'if', 'import', 'in', 'instanceof', 'let', 'new', 'of', 'return', 'static', 'super', 'switch', 'this', 'throw', 'try', 'typeof', 'var', 'void', 'while', 'yield'];

function ruleToken(rules, text, pos) {
    for (const [re, type] of rules) {
        const found = at(re, text, pos);
        if (found !== null) return [found, type];
    }
    return [text[pos], null];
}

function blockComment(text, pos) {
    const end = text.indexOf('*/', pos);
    const stop = end === -1 ? text.length : end + 2;
    return [token('comment', text.slice(pos, stop)), stop, end !== -1];
}

function css(text, start) {
    let mode = start;
    let pos = 0;
    let out = '';
    while (pos < text.length) {
        if (mode === 'cssc') {
            const [part, stop, closed] = blockComment(text, pos);
            out += part;
            pos = stop;
            mode = closed ? 'css' : 'cssc';
        } else if (text.startsWith('/*', pos)) {
            mode = 'cssc';
        } else {
            const [found, type] = ruleToken(CSS_RULES, text, pos);
            out += type ? token(type, found) : escapeHtml(found);
            pos += found.length;
        }
    }
    return [out, mode];
}

function js(text, start) {
    let mode = start;
    let pos = 0;
    let out = '';
    while (pos < text.length) {
        if (mode === 'jsc') {
            const [part, stop, closed] = blockComment(text, pos);
            out += part;
            pos = stop;
            mode = closed ? 'js' : 'jsc';
        } else if (mode === 'jst' || text[pos] === '`') {
            JS_TEMPLATE.lastIndex = mode === 'jst' ? pos : pos + 1;
            const match = JS_TEMPLATE.exec(text);
            const stop = JS_TEMPLATE.lastIndex;
            out += token('string', text.slice(pos, stop));
            pos = stop;
            mode = match[1] ? 'js' : 'jst';
        } else if (text.startsWith('/*', pos)) {
            mode = 'jsc';
        } else {
            const [found, rule] = ruleToken(JS_RULES, text, pos);
            let type = rule;
            if (rule === 'word') type = JS_LITERALS.includes(found) ? 'number' : JS_KEYWORDS.includes(found) ? 'key' : null;
            out += type ? token(type, found) : escapeHtml(found);
            pos += found.length;
        }
    }
    return [out, mode];
}

function htmlLine(line, start) {
    const state = { ...start };
    let pos = 0;
    let out = '';
    while (pos < line.length) {
        const mode = state.m;
        if (mode === 'comment' || mode === 'tagq') {
            const mark = mode === 'comment' ? '-->' : state.quote;
            const end = line.indexOf(mark, pos);
            const stop = end === -1 ? line.length : end + mark.length;
            out += token(mode === 'comment' ? 'comment' : 'string', line.slice(pos, stop));
            pos = stop;
            if (end !== -1) state.m = mode === 'comment' ? 'html' : 'tag';
        } else if (mode === 'tag') {
            let found = at(BLANKS, line, pos);
            const char = line[pos];
            if (found !== null) {
                out += escapeHtml(found);
            } else if ((found = at(TAG_END, line, pos)) !== null) {
                out += token('punct', found);
                state.m = found === '/>' ? 'html' : ({ style: 'css', script: 'js' }[state.raw] ?? 'html');
            } else if (char === '"' || char === "'") {
                const end = line.indexOf(char, pos + 1);
                found = end === -1 ? line.slice(pos) : line.slice(pos, end + 1);
                out += token('string', found);
                state.value = false;
                if (end === -1) {
                    state.m = 'tagq';
                    state.quote = char;
                }
            } else if (state.value) {
                found = at(TAG_VALUE, line, pos);
                out += token('string', found);
                state.value = false;
            } else if (char === '=' || char === '/') {
                found = char;
                out += token('punct', found);
                state.value = char === '=';
            } else {
                found = at(TAG_ATTR, line, pos);
                out += token('attr', found);
            }
            pos += found.length;
        } else if (mode === 'html') {
            let found;
            if (line.startsWith('<!--', pos)) {
                state.m = 'comment';
            } else if ((found = at(DOCTYPE, line, pos)) !== null) {
                out += token('punct', found);
                pos += found.length;
            } else if ((found = at(TAG_OPEN, line, pos)) !== null) {
                const open = found[1] === '/' ? 2 : 1;
                const name = found.slice(open);
                const lower = name.toLowerCase();
                out += token('punct', found.slice(0, open)) + token('key', name);
                state.m = 'tag';
                state.value = false;
                state.raw = open === 1 && (lower === 'style' || lower === 'script') ? lower : '';
                pos += found.length;
            } else if ((found = at(ENTITY, line, pos)) !== null) {
                out += token('number', found);
                pos += found.length;
            } else {
                found = at(HTML_TEXT, line, pos) ?? line[pos];
                out += escapeHtml(found);
                pos += found.length;
            }
        } else {
            // <style> or <script>: up to its end tag, whatever comes before it.
            const isCss = mode === 'css' || mode === 'cssc';
            const closing = isCss ? /<\/style/gi : /<\/script/gi;
            closing.lastIndex = pos;
            const close = closing.exec(line)?.index ?? -1;
            const stop = close === -1 ? line.length : close;
            const [part, next] = (isCss ? css : js)(line.slice(pos, stop), mode);
            out += part;
            pos = stop;
            state.m = close === -1 ? next : 'html';
        }
    }
    return [out, state];
}

const html = (line) => htmlLine(line, HTML_START)[0];

/** A file's lines with colors. HTML keeps its state from line to line (comments, tags, <style> and <script>). */
export function highlightLines(lines, language) {
    if ((ALIASES[language] ?? language) !== 'html') return lines.map((line) => highlightLine(line, language));
    let state = HTML_START;
    return lines.map((line) => {
        const [out, next] = htmlLine(line, state);
        state = next;
        return out;
    });
}

/** The language of a file name, when it has colors: yaml, env, caddyfile or html. */
export function languageFor(fileName) {
    const name = fileName.replace(/\/+$/, '').split('/').pop().toLowerCase();
    if (name === '.env' || name.startsWith('.env.') || name.endsWith('.env')) return 'env';
    if (name.endsWith('.yml') || name.endsWith('.yaml')) return 'yaml';
    if (name === 'caddyfile' || name.endsWith('.caddyfile') || name.endsWith('.caddy')) return 'caddyfile';
    if (name.endsWith('.html') || name.endsWith('.htm')) return 'html';
    return null;
}

/** One line of code in, escaped HTML out. */
export function highlightLine(line, language) {
    switch (ALIASES[language] ?? language) {
        case 'yaml':
            return yaml(line);
        case 'env':
            return env(line);
        case 'caddyfile':
            return caddyfile(line);
        case 'html':
            return html(line);
        default:
            return escapeHtml(line);
    }
}

/** The indent level (2 spaces) of each line; a blank line takes the smaller level of its neighbours. */
export function indentLevels(lines) {
    const own = lines.map((line) => (line.trim() === '' ? -1 : Math.floor(/^ */.exec(line)[0].length / 2)));
    const levels = [];
    let previous = 0;
    own.forEach((level, i) => {
        if (level >= 0) previous = level;
        levels[i] = previous;
    });
    let next = 0;
    for (let i = own.length - 1; i >= 0; i--) {
        if (own[i] >= 0) next = own[i];
        else levels[i] = Math.min(levels[i], next);
    }
    return levels;
}

/** The lines of CodeLines (x-ui.files): the HTML of components/ui/files/view.blade.php. */
export function codeLinesHtml(lines, language) {
    const levels = indentLevels(lines);
    const colored = highlightLines(lines, language);
    return lines
        .map((line, i) => {
            const guide = levels[i] > 0 ? `<span class="ui-files-guide" style="width: ${levels[i] * 2}ch" aria-hidden="true"></span>` : '';
            return `<span class="ui-files-line">${guide}${line === '' ? '&nbsp;' : colored[i]}</span>`;
        })
        .join('');
}
