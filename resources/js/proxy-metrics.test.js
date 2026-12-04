import assert from 'node:assert/strict';
import { test } from 'node:test';
import { byteTicks, bytesText, metricAmount, niceBytes, niceMax } from './proxy-metrics.js';

test('the axis top is the next round step over the highest value', () => {
    assert.equal(niceMax(0, 4), 4);
    assert.equal(niceMax(3, 4), 4);
    assert.equal(niceMax(17), 20);
    assert.equal(niceMax(42), 80);
    assert.equal(niceMax(180), 200);
    assert.equal(niceMax(230), 400);
});

test('bytes read as B, KB, MB and GB', () => {
    assert.equal(bytesText(512), '512 B');
    assert.equal(bytesText(3500), '3.4 KB');
    assert.equal(bytesText(12 * 1048576), '12 MB');
    assert.equal(bytesText(1.25 * 1073741824), '1.3 GB');
});

test('a byte scale is round in its unit', () => {
    assert.equal(niceBytes(0), 1024);
    assert.equal(niceBytes(48 * 1048576), 80 * 1048576);
    assert.equal(niceBytes(700 * 1024), 800 * 1024);
    assert.equal(niceBytes(3 * 1073741824), 4 * 1073741824);
});

test('the ticks of a byte axis use the unit of its top', () => {
    const label = byteTicks(2 * 1048576);
    assert.deepEqual([0, 524288, 1048576, 1572864].map(label), ['0', '0.5 MB', '1 MB', '1.5 MB']);
    assert.equal(byteTicks(800)(200), '200 B');
});

test('the hover says what CPU and memory are of the server', () => {
    const totals = { cpu: 2, memory: 4 * 1073741824 };
    assert.equal(metricAmount('cpu', 5, totals), '100 millicores of 2 cores');
    assert.equal(metricAmount('memory', 106 * 1048576, totals), 'of 4.0 GB');
    assert.equal(metricAmount('heap', 1000, totals), '');
});
