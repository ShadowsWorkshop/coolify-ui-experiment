import { test } from 'node:test';
import assert from 'node:assert/strict';
import { agoLabel, alphaOf, axisStep, clip, gapOf, nearestPoint, rgbOf, segmentsOf, smoothPath, tint, valueAt } from './area-chart.js';

const minute = 60000;

test('axisStep gives about 5 to 6 round steps', () => {
    assert.equal(axisStep(5 * minute), minute);
    assert.equal(axisStep(10 * minute), 2 * minute);
    assert.equal(axisStep(30 * minute), 5 * minute);
    assert.equal(axisStep(60 * minute), 10 * minute);
    assert.equal(axisStep(24 * 60 * minute), 360 * minute);
});

test('agoLabel names the distance from now', () => {
    assert.equal(agoLabel(0), 'now');
    assert.equal(agoLabel(4 * minute), '4m ago');
    assert.equal(agoLabel(60 * minute), '1h ago');
    assert.equal(agoLabel(90 * minute), '90m ago');
    assert.equal(agoLabel(2 * 1440 * minute), '2d ago');
});

test('gapOf measures the usual interval of the samples, at least 30 s', () => {
    const disk = [0, 5, 10, 15].map((at) => [at * minute, 50]);
    assert.equal(gapOf(disk), 15 * minute);
    const cpu = Array.from({ length: 30 }, (_, index) => [index * 10000, 10]);
    assert.equal(gapOf(cpu), 30000);
    assert.equal(gapOf([[0, 1], [minute, 1]]), Infinity);
});

test('segmentsOf splits a line at missing data only', () => {
    const cpu = [0, 10, 20, 30, 40, 200, 210, 220].map((at) => [at * 1000, 1]);
    assert.deepEqual(segmentsOf(cpu, 30000).map((part) => part.length), [5, 3]);
    // A sparse line with the points the chart adds (left edge, live value, now) stays one part.
    const disk = [[11 * minute, 50], [15 * minute, 50], [15.8 * minute, 50], [16 * minute, 50]];
    assert.equal(segmentsOf(disk, 15 * minute).length, 1);
});

test('clip starts a line at the left edge with the value it had then', () => {
    assert.deepEqual(clip([[0, 1], [5, 2], [10, 3]], 6), [[6, 2], [10, 3]]);
    assert.deepEqual(clip([[10, 3]], 6), [[10, 3]]);
});

test('nearestPoint and valueAt read a line at a time', () => {
    const line = [[0, 10], [10, 20], [20, 40]];
    assert.deepEqual(nearestPoint(line, 14), [10, 20]);
    assert.deepEqual(nearestPoint(line, 16), [20, 40]);
    assert.equal(valueAt(line, 15), 30);
    assert.equal(valueAt(line, 10), 20);
    assert.equal(valueAt(line, 25), null);
});

test('smoothPath never overshoots a flat stretch', () => {
    const path = smoothPath([[0, 10], [10, 0], [20, 10], [30, 10]]);
    assert.ok(path.startsWith('M0,10C'));
    // The last segment is flat: both control points stay at y 10.
    assert.ok(path.endsWith('C23.3,10 26.7,10 30,10'));
    assert.equal(smoothPath([[0, 0]]), '');
});

test('tint mixes a color over a surface, from any computed color', () => {
    assert.deepEqual(rgbOf('#6250d6'), [98, 80, 214]);
    assert.deepEqual(rgbOf('color(srgb 1 0 0 / 0.5)'), [255, 0, 0]);
    assert.equal(alphaOf('color(srgb 0.04 0.04 0.04 / 0.006)'), 0.006);
    assert.equal(alphaOf('rgba(0, 0, 0, 0)'), 0);
    assert.equal(alphaOf('rgb(24, 24, 24)'), 1);
    assert.equal(tint('#ff0000', '#ffffff', 0.5), '#ff8080');
});
