import test from 'node:test';
import assert from 'node:assert/strict';
import { explainDockerRunFlags, parseDockerRunFlags } from './docker-run-flags.js';

test('pairs flags with values, also with = and quotes', () => {
    assert.deepEqual(parseDockerRunFlags('--cap-add SYS_ADMIN --ulimit=nofile=1024 --hostname "my app" --init'), [
        { flag: '--cap-add', value: 'SYS_ADMIN' },
        { flag: '--ulimit', value: 'nofile=1024' },
        { flag: '--hostname', value: 'my app' },
        { flag: '--init', value: '' },
    ]);
});

test('explains capabilities, warns on privileged and unsupported flags', () => {
    const rows = explainDockerRunFlags('--cap-drop NET_RAW --privileged --memory 1g');
    assert.equal(rows[0].sign, '−');
    assert.equal(rows[0].text, 'Removes the raw network socket (ping) capability.');
    assert.equal(rows[1].warn, true);
    assert.equal(rows[1].ignored, false);
    assert.equal(rows[2].ignored, true);
    assert.equal(rows[2].text, 'Not supported. Coolify ignores it.');
});

test('empty options give no rows', () => {
    assert.deepEqual(explainDockerRunFlags(''), []);
});
