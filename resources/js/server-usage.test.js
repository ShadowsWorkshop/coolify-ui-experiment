import { test } from 'node:test';
import assert from 'node:assert/strict';
import { byteRate, byteText, gauge, linkRate, meter, ring, serverStatusSummary, serverTableRow, serverUsageRings, shortRate, usageAmount } from './server-usage.js';

test('ring clamps the percent and picks the tone', () => {
    assert.deepEqual(ring(null), { known: false, percent: 0, label: '—', tone: 'none' });
    assert.equal(ring(42.4).label, '42%');
    assert.equal(ring(75).tone, 'warn');
    assert.equal(ring(120).percent, 100);
    assert.equal(ring(95).tone, 'bad');
});

test('gauge places the knob on the 270 degree arc', () => {
    const empty = gauge(0);
    assert.equal(empty.x, 44.85);
    assert.equal(empty.y, 155.15);
    const full = gauge(100);
    assert.equal(full.x, 155.15);
    assert.equal(full.y, 155.15);
    assert.equal(full.tone, 'bad');
    const half = gauge(50);
    assert.equal(half.x, 100);
    assert.equal(half.y, 22);
    assert.equal(half.text, '50');
    assert.equal(half.unit, '%');
});

test('gauge shows no data as a dash', () => {
    const none = gauge(undefined);
    assert.equal(none.known, false);
    assert.equal(none.text, '—');
    assert.equal(none.percent, 0);
});

test('network gauge uses the link speed as full scale', () => {
    const net = gauge(0.08, 1000, 'mbit');
    assert.equal(net.text, '80');
    assert.equal(net.unit, 'kbit/s');
    assert.equal(gauge(750, 1000, 'mbit').tone, 'warn');
    assert.deepEqual(linkRate(4.25), { text: '4.3', unit: 'Mbit/s' });
    assert.deepEqual(linkRate(1500), { text: '1.50', unit: 'Gbit/s' });
});

test('byteRate picks B, KB, MB or GB per second', () => {
    assert.equal(byteRate(null), '—');
    assert.equal(byteRate(512), '512 B/s');
    assert.equal(byteRate(7270), '7.1 KB/s');
    assert.equal(byteRate(10137), '9.9 KB/s');
    assert.equal(byteRate(5 * 1024 * 1024), '5.0 MB/s');
});

test('meter shows one decimal and the ring tones', () => {
    assert.equal(meter(0.94).text, '0.9 %');
    assert.equal(meter(21.5).tone, '');
    assert.equal(meter(75).tone, 'warn');
    assert.equal(meter(undefined).text, '—');
});

test('server table row formats load, containers and updates', () => {
    const row = serverTableRow('a', {
        facts: { os: 'Debian GNU/Linux 12 (bookworm)', arch: 'aarch64', patchStatus: { failed: false, updates: 2, security: 1 } },
        stats: { rx: 7270 },
    });
    assert.equal(row.system, 'Debian GNU/Linux 12 (bookworm) · aarch64');
    assert.equal(row.subtitle, 'Debian GNU/Linux 12 (bookworm) · aarch64');
    assert.equal(row.byteRate(row.stats.rx), '7.1 KB/s');
    assert.equal(row.byteRate(row.stats.tx), '—');
    assert.equal(row.updatesText, '2');
    assert.equal(row.updatesNote, '1 security');
    const empty = serverTableRow('b', { stats: {} });
    assert.equal(empty.updatesText, '—');
    assert.equal(empty.system, '');
    assert.equal(empty.subtitle, '');
});

test('a server table row shows the description and the badge note', () => {
    const facts = { description: 'Edge node', os: 'Debian', arch: 'aarch64', badge: { state: 'online', label: 'Online', tone: 'success', note: null } };
    assert.equal(serverTableRow('d', { facts, stats: {} }).subtitle, 'Edge node');
    assert.equal(serverTableRow('d', { facts, stats: {} }).note, '');
    const disabled = { ...facts, badge: { state: 'disabled', label: 'Disabled', tone: 'error', note: 'Coolify does not connect: unreachable 7+ days' } };
    assert.equal(serverTableRow('d', { facts: disabled, stats: {} }).note, 'Coolify does not connect: unreachable 7+ days');
});

test('the status summary counts each problem badge in words', () => {
    const badge = (state) => ({ state });
    assert.equal(serverStatusSummary([badge('online'), badge('online')]), '');
    assert.equal(serverStatusSummary([badge('attention')]), '1 with an issue');
    assert.equal(
        serverStatusSummary([badge('attention'), badge('online'), badge('disabled'), badge('unreachable'), badge('unreachable'), badge('attention'), badge('unknown')]),
        '2 unreachable, 1 disabled, 2 with issues, 1 unknown',
    );
});

test('a new server table row starts with the values of its target', () => {
    const target = { stats: { cpu: 12, containers: { running: 1, total: 2 } } };
    const row = serverTableRow('c', { target });
    assert.equal(row.state, 'ok');
    assert.equal(row.stats.cpu, 12);
    assert.equal(row.stats.memory, null);
});

test('shortRate keeps the network value short for the card row', () => {
    assert.equal(shortRate(null), '—');
    assert.equal(shortRate(512), '512B');
    assert.equal(shortRate(3891), '3.8KB');
    assert.equal(shortRate(123289), '120KB');
    assert.equal(shortRate(1258291), '1.2MB');
});

test('each usage state without values has its own visible reason; ok and loading have none', () => {
    const message = (state) => Object.assign(serverTableRow('m', { stats: {} }), { state }).message;
    assert.equal(message('ok'), '');
    assert.equal(message('loading'), '');
    const reasons = ['off', 'empty', 'unreachable', 'unusable', 'disabled', 'error'].map(message);
    assert.ok(reasons.every(Boolean));
    assert.equal(new Set(reasons).size, reasons.length);
    assert.equal(message('disabled'), 'No usage: Coolify does not connect');
});

test('a card and a table row of the same server share the last values, so a view switch does not load', async () => {
    const target = { uuid: 's' };
    const card = serverUsageRings('s', 'serverUsage', { target });
    assert.equal(card.state, 'loading');
    let calls = 0;
    card.$wire = { serverUsage: async () => { calls++; return { state: 'ok', cpu: 18, memory: 42, disk: 61, load: 0.1, rx: 10, tx: 20 }; } };
    await card.load();
    assert.equal(calls, 1);
    assert.deepEqual(target.stats, { cpu: 18, memory: 42, disk: 61, rx: 10, tx: 20 });
    assert.equal(target.usageState, 'ok');

    const row = serverTableRow('s', { target });
    assert.equal(row.state, 'ok');
    assert.equal(row.stats.memory, 42);
    assert.ok(row.loadedAt > 0);

    // A row made before the card loaded (both views are on the page) takes the newer values when it shows.
    const early = { uuid: 'e' };
    const hiddenRow = serverTableRow('e', { target: early });
    const shownCard = serverUsageRings('e', 'serverUsage', { target: early });
    shownCard.$wire = { serverUsage: async () => ({ state: 'empty', cpu: null, memory: null, disk: null, rx: null, tx: null }) };
    await shownCard.load();
    assert.equal(hiddenRow.state, 'loading');
    hiddenRow.adopt();
    assert.equal(hiddenRow.state, 'empty');
    assert.equal(hiddenRow.message, 'No data yet');
    assert.ok(Date.now() - hiddenRow.loadedAt < 30000);

    const unreachable = { stats: { cpu: null }, usageState: 'unreachable' };
    assert.equal(serverUsageRings('u', 'serverUsage', { target: unreachable }).message, 'No usage: server unreachable');
    assert.equal(serverTableRow('u', { target: unreachable }).message, 'No usage: server unreachable');
});

test('server card rings give their loaded values to the page row, so the grid sorts by them', async () => {
    const usage = { a: { state: 'ok', cpu: 5, memory: 12, disk: 30, rx: 10, tx: 20 }, b: { state: 'ok', cpu: 1, memory: 40, disk: 8, rx: null, tx: null } };
    const servers = [{ name: 'a', stats: null }, { name: 'b', stats: { containers: { running: 1, total: 1 } } }, { name: 'c', stats: null }];
    for (const server of servers.slice(0, 2)) {
        const rings = serverUsageRings(server.name, 'serverUsage', { target: server });
        rings.$wire = { serverUsage: async (uuid) => usage[uuid] };
        await rings.load();
    }
    assert.deepEqual(servers[0].stats, { cpu: 5, memory: 12, disk: 30, rx: 10, tx: 20 });
    assert.deepEqual(servers[1].stats, { containers: { running: 1, total: 1 }, cpu: 1, memory: 40, disk: 8, rx: null, tx: null });
    // A card that has not loaded keeps no value (the /servers sort puts it last).
    assert.equal(servers[2].stats, null);

    // Without a target (server page gauges, dashboard cards) nothing else changes.
    const gauges = serverUsageRings('a');
    gauges.$wire = { serverUsage: async () => usage.a };
    await gauges.load();
    assert.equal(gauges.usage.memory, 12);
});

test('the hover amounts use the unit that fits, never "0.00 of 2 cores" or "0.0 GB"', () => {
    assert.equal(usageAmount('cpu', 0.2, { cpu: 2 }), '4 millicores of 2 cores');
    assert.equal(usageAmount('cpu', 0.01, { cpu: 2 }), 'under 1 millicore of 2 cores');
    assert.equal(usageAmount('cpu', 60, { cpu: 2 }), '1.2 of 2 cores');
    assert.equal(usageAmount('cpu', 30, { cpu: 1 }), '300 millicores of 1 core');
    assert.equal(usageAmount('memory', 0.8, { memory: 4106698752 }), '31 MB of 3.8 GB');
    assert.equal(usageAmount('disk', 50, { disk: 17501736960 }), '8.1 GB of 16.3 GB');
    assert.equal(usageAmount('memory', 10, {}), '');
    assert.equal(byteText(500000), '488 KB');
});
