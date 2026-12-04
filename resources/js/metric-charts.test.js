import assert from 'node:assert/strict';
import test from 'node:test';
import { pointsOf, rangeMs, sparkPoints, toMs } from './metric-charts.js';

test('toMs reads seconds, milliseconds and date text', () => {
    assert.equal(toMs(1700000000), 1700000000000);
    assert.equal(toMs(1700000000000), 1700000000000);
    assert.equal(toMs('2026-01-01T00:00:00Z'), Date.UTC(2026, 0, 1));
});

test('rangeMs reads minutes and range names', () => {
    assert.equal(rangeMs(5), 300000);
    assert.equal(rangeMs('24h'), 86400000);
    assert.equal(rangeMs('7d'), 604800000);
});

test('pointsOf reads pairs, or values with their times, sorted and scaled', () => {
    assert.deepEqual(pointsOf({ cpu: [[2000000000000, 5], [1000000000000, 1]] }, { field: 'cpu' }), [[1000000000000, 1], [2000000000000, 5]]);
    assert.deepEqual(pointsOf({ t: { at: [1700000000], n: [3] } }, { field: 't.n', times: 't.at', scale: 2 }), [[1700000000000, 6]]);
    assert.deepEqual(pointsOf({}, { field: 'missing' }), []);
});

test('sparkPoints starts at zero, so a flat zero line stays at the bottom', () => {
    assert.deepEqual(sparkPoints([0, 0], 36), [[0, 34], [100, 34]]);
    assert.deepEqual(sparkPoints([0, 10], 36), [[0, 34], [100, 2]]);
});
