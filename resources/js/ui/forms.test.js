import test from 'node:test';
import assert from 'node:assert/strict';
import {
    acceptsFile, addMonths, addTags, dateKeyMove, formatFileSize, isLightColor, monthGrid, normalizeHex, splitTags,
} from './forms.js';

test('splits pasted tags on commas, semicolons and new lines', () => {
    assert.deepEqual(splitTags(' a, b;c\n\n d '), ['a', 'b', 'c', 'd']);
    assert.deepEqual(addTags(['a'], 'a, b'), ['a', 'b']);
});

test('moves the calendar focus by day, week, month and year', () => {
    assert.equal(dateKeyMove('2026-03-01', 'ArrowLeft'), '2026-02-28');
    assert.equal(dateKeyMove('2026-03-01', 'ArrowDown'), '2026-03-08');
    assert.equal(dateKeyMove('2026-01-31', 'PageDown'), '2026-02-28');
    assert.equal(dateKeyMove('2024-02-29', 'PageDown', true), '2025-02-28');
    assert.equal(dateKeyMove('2026-11-11', 'Home'), '2026-11-09');
    assert.equal(dateKeyMove('2026-11-11', 'End'), '2026-11-15');
    assert.equal(dateKeyMove('2026-11-11', 'x'), null);
    assert.equal(addMonths('2026-12-15', 1), '2027-01-15');
});

test('shows six Monday-first weeks for a month', () => {
    const days = monthGrid('2026-11-10');
    assert.equal(days.length, 42);
    assert.equal(days[0], '2026-10-26');
    assert.ok(days.includes('2026-11-30'));
});

test('normalizes hex colors', () => {
    assert.equal(normalizeHex('#ABC'), '#aabbcc');
    assert.equal(normalizeHex('6b16ed'), '#6b16ed');
    assert.equal(normalizeHex('red'), null);
    assert.equal(isLightColor('#ffffff'), true);
    assert.equal(isLightColor('#171717'), false);
});

test('checks files against accept and formats sizes', () => {
    const file = { name: 'app.ENV', type: '' };
    assert.equal(acceptsFile(file, '.env,.json'), true);
    assert.equal(acceptsFile({ name: 'a.png', type: 'image/png' }, 'image/*'), true);
    assert.equal(acceptsFile({ name: 'a.txt', type: 'text/plain' }, '.env'), false);
    assert.equal(formatFileSize(1536), '1.5 KB');
});
