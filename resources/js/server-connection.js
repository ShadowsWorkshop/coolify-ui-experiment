// Server → Connection (Alpine x-data="serverConnection(config)"): the connection type, the route check (a circuit
// of gates from Coolify to the server).
// The Direct type is real: its fields and the access (user, SSH key) are the form fields, and its route check runs
// the connection check part by part ($wire.routeCheckStep(), App\Support\ServerRouteCheck).
// The Cloudflare Tunnel type is real too: "Set up and check" sets the tunnel up ($wire.setUpCloudflareTunnel()), and
// when the tunnel is on (config.tunnel), its route check is the real check, with the rows on the Cloudflare steps.
// PREVIEW: the other types are sample data, kept in this browser (localStorage, never a token); the
// route check of such a type passes with sample times.

const STORE = (uuid) => `coolify.preview.connection.${uuid}`;
// Not available yet: shown on the switcher with a Soon badge, not selectable.
const SOON = ['tailscale', 'netbird', 'wireguard'];
const LABELS = { direct: 'Direct', cloudflare: 'Cloudflare Tunnel', tailscale: 'Tailscale', netbird: 'NetBird', wireguard: 'WireGuard' };

// The checks per type, in order: [key, title, detail]. Only steps of a connection that can fail on their own; the
// last one is the same for every type: the command that the real connection check runs.
const TRACE = {
    direct: [
        ['resolve', 'Resolve the address', 'DNS or IP'],
        ['port', 'Port {port}', 'TCP, from Coolify over the public internet'],
        ['ssh', 'SSH handshake', 'OpenSSH answers'],
        ['hostkey', 'Host key', 'Matches the saved key'],
        ['auth', 'Sign in', '{user} with {key}'],
    ],
    cloudflare: [
        ['access', 'Cloudflare', 'ssh.example.com reaches the Cloudflare edge'],
        ['tunnel', 'Tunnel', 'cloudflared on the server dials out to the edge'],
        ['ssh', 'SSH handshake', 'OpenSSH answers, through the tunnel'],
        ['hostkey', 'Host key', 'Matches the saved key'],
        ['auth', 'Sign in', '{user} with {key}'],
    ],
    tailscale: [
        ['tailnet', 'Tailnet', 'Coolify is logged in'],
        ['peer', 'Peer online', '{server} answers inside your tailnet'],
        ['ssh', 'SSH handshake', 'OpenSSH answers'],
        ['hostkey', 'Host key', 'Matches the saved key'],
        ['auth', 'Sign in', '{user} with {key}'],
    ],
    netbird: [
        ['tailnet', 'NetBird', 'Coolify is connected'],
        ['peer', 'Peer online', '{server} answers inside your NetBird network'],
        ['ssh', 'SSH handshake', 'OpenSSH answers'],
        ['hostkey', 'Host key', 'Matches the saved key'],
        ['auth', 'Sign in', '{user} with {key}'],
    ],
    wireguard: [
        ['wg', 'WireGuard handshake', 'UDP 51820'],
        ['peer', 'Peer', '10.66.0.1, through the wg0 tunnel'],
        ['ssh', 'SSH handshake', 'OpenSSH answers'],
        ['hostkey', 'Host key', 'Matches the saved key'],
        ['auth', 'Sign in', '{user} with {key}'],
    ],
};
const LAST_CHECK = ['run', 'Run a test command', 'ls /, as root (with sudo for another user)'];
const TIMES = { resolve: 3, port: 38, ssh: 41, hostkey: 1, auth: 52, run: 118, access: 24, tunnel: 31, tailnet: 9, peer: 14, wg: 12 };

// Causes that the route check shows under a failed check: a title, a text, a command to copy, a field to go to.
const AUTH = {
    title: 'Permission denied (publickey)',
    text: 'The server does not accept the SSH key for {user}. Add the public key to the authorized_keys of {user}, or pick the key the server knows.',
    cmd: 'mkdir -p ~/.ssh && echo "{publicKey}" >> ~/.ssh/authorized_keys', field: 'key', fieldLabel: 'Change the SSH key',
};
const HOSTKEY = {
    title: 'The host key changed', link: 'security',
    text: 'The server sent another host key than the saved one. Rebuilt the server? Trust the new key in the Security section. If not, stop: someone may sit between Coolify and the server.',
};
const RUN = {
    title: 'sudo asks for a password',
    text: 'Coolify signed in, but the command needs root rights and sudo asked for a password. Use the root user, or give {user} sudo without a password.',
    cmd: 'echo "{user} ALL=(ALL) NOPASSWD:ALL" | sudo tee /etc/sudoers.d/{user}', field: 'user', fieldLabel: 'Change the user',
};
// By the kind that ServerRouteCheck gives for the failed step.
const CAUSES = {
    address: { title: 'No address yet', text: 'This server has no address. Enter it, then check again.', field: 'ip', fieldLabel: 'Enter the address' },
    resolve: { title: 'The address does not resolve', text: 'DNS has no record for this hostname. Check the spelling, or use the IP address of the server.', field: 'ip', fieldLabel: 'Check the address' },
    port: {
        title: 'Port {port} did not answer', text: 'A firewall blocks the port, SSH listens on another port, or the address is wrong.',
        cmd: 'sudo ufw allow proto tcp from <Coolify IP> to any port {port}', field: 'ip', fieldLabel: 'Check the address and port',
    },
    ssh: {
        title: 'No SSH server answered', field: 'port', fieldLabel: 'Check the SSH port',
        text: 'The port is open, but an SSH server did not answer on it, or it closed the connection. SSH may listen on another port, or the server limits new connections.',
    },
    hostkey: HOSTKEY,
    auth: AUTH,
    key: { title: 'The SSH key cannot be used', text: 'Coolify could not load the SSH key of this server. Pick another key, or add the key again in Keys & Tokens.', field: 'key', fieldLabel: 'Change the SSH key' },
    sudo: RUN,
    command: { title: 'The test command failed', text: 'Coolify signed in, but the test command did not run.' },
    disabled: { title: 'Coolify does not connect to this server', text: 'The server is disabled. Enable it, then check again.' },
    error: { title: 'The check did not run', text: '' },
};
// The real check through a tunnel: the address is the hostname at Cloudflare, and Coolify does not reach the port
// itself (ServerRouteCheck skips it), so a connection error there is the tunnel.
const TUNNEL_KEYS = { resolve: 'access', port: 'tunnel' };
const TUNNEL_CAUSES = {
    resolve: {
        title: 'The SSH hostname does not resolve', field: 'cf-hostname', fieldLabel: 'Check the SSH hostname',
        text: 'DNS has no record for the SSH hostname. Check the spelling, and that the hostname has a record of the tunnel in Cloudflare.',
    },
    tunnel: {
        title: 'The tunnel did not answer',
        text: 'Cloudflare got the request, but no cloudflared answered for this hostname, or it could not reach SSH on the server. Check that cloudflared runs on the server and that the tunnel routes the SSH hostname to the SSH service.',
    },
};
// States of a check that the probe passed.
const PASSED = ['ok', 'warn', 'skip'];
const DEFAULTS = () => ({
    // method: the way to set up the tunnel (preview): api, token or manual.
    cloudflare: { method: 'api', tokenId: '', tunnelId: '', token: '', hostname: '' },
    tailscale: { authKey: '', address: '' },
    netbird: { setupKey: '', managementUrl: 'https://api.netbird.io', address: '' },
    wireguard: { interfaceAddress: '10.66.0.2/32', endpoint: '', serverPublicKey: '' },
});
const sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

export function serverConnection(config) {
    return {
        mode: 'direct',
        configured: { direct: true },
        settings: DEFAULTS(),
        states: {},
        ms: {},
        // The rows of the real check, by step: what each one found (ServerRouteCheck).
        info: {},
        result: 'idle',
        failKey: null,
        running: false,
        // The Cloudflare Tunnel: on (config.tunnel); a DNS record that blocks the API setup (what it points to); the
        // setup runs or started (its log is open; the page loads again when the tunnel is up).
        cfOn: Boolean(config.tunnel?.enabled),
        cfConflict: null,
        cfBusy: false,
        cfStarted: false,
        // Route check: the glyphs of the gates.
        icons: {},

        init() {
            try {
                const saved = JSON.parse(localStorage.getItem(STORE(config.uuid)) ?? 'null');
                if (saved) {
                    this.mode = LABELS[saved.mode] && !SOON.includes(saved.mode) ? saved.mode : 'direct';
                    this.configured = { ...saved.configured, direct: true };
                    // Per type, so that a new field of a type gets its default.
                    this.settings = Object.fromEntries(Object.entries(DEFAULTS()).map(([type, values]) => [type, { ...values, ...saved.settings?.[type] }]));
                }
            } catch {
                // A broken entry: start fresh.
            }
            // The log of the setup ended. When the tunnel is up the page loads again (CloudflareTunnelConfigured);
            // else the log says why, and the setup can run again.
            window.Livewire?.on('activityFinished', () => {
                this.cfStarted = false;
            });
            // The real tunnel wins over this browser: on, the page shows how it was set up; off, it is not set up.
            this.configured.cloudflare = this.cfOn;
            if (this.cfOn) {
                const { method, hostname, tokenId } = config.tunnel;
                this.mode = 'cloudflare';
                this.settings.cloudflare = { ...this.settings.cloudflare, method, hostname, token: '', ...(method === 'api' ? { tokenId } : { tunnelId: tokenId }) };
            }
            this.applyLast();
        },
        save() {
            localStorage.setItem(STORE(config.uuid), JSON.stringify({
                mode: this.mode, configured: this.configured,
                // Never a secret in the browser storage.
                settings: { ...this.settings, cloudflare: { ...this.settings.cloudflare, token: '' } },
            }));
        },

        // ---- the type switcher (split-flap): the other types on a board; Soon types show but cannot be chosen
        glyphs: {},
        flapIndex: 0,
        flipping: false,
        isSoon(type) {
            return SOON.includes(type);
        },
        others() {
            return ['direct', 'cloudflare', 'tailscale', 'netbird', 'wireguard'].filter((key) => key !== this.mode);
        },
        flapType() {
            return this.others()[this.flapIndex % 4];
        },
        flapAnim: null,
        flip(step) {
            if (this.flipping) return;
            this.flipping = true;
            const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            this.flapAnim = step > 0 ? 'out-next' : 'out-prev';
            setTimeout(() => {
                this.flapIndex = (this.flapIndex + step + 4) % 4;
                this.flapAnim = step > 0 ? 'in-next' : 'in-prev';
                setTimeout(() => {
                    this.flapAnim = null;
                    this.flipping = false;
                }, reduce ? 0 : 230);
            }, reduce ? 0 : 130);
        },

        // ---- labels and texts
        label(mode = this.mode) {
            return LABELS[mode];
        },
        checks() {
            return [...TRACE[this.mode], LAST_CHECK].map(([key]) => key);
        },
        // The cause and fix of the failed check, from the row of the real check.
        failure() {
            const row = this.info[this.failKey];
            if (row?.state !== 'fail') return null;
            const tunnelKind = { address: 'resolve', resolve: 'resolve', port: 'tunnel', ssh: 'tunnel' }[row.kind];
            const cause = (this.mode === 'cloudflare' && TUNNEL_CAUSES[tunnelKind]) || CAUSES[row.kind] || CAUSES.error;
            return { step: row.key, ...cause, message: row.message };
        },
        fill(text) {
            return (text ?? '')
                .replaceAll('{port}', this.$wire.port || 22)
                .replaceAll('{timeout}', this.$wire.connectionTimeout || 10)
                .replaceAll('{user}', this.$wire.user || 'root')
                .replaceAll('{key}', config.keyName || 'the SSH key')
                .replaceAll('{server}', config.serverName)
                .replaceAll('{publicKey}', config.publicKey || 'ssh-ed25519 …');
        },
        totalMs() {
            return Object.values(this.ms).reduce((sum, value) => sum + value, 0);
        },
        statusText() {
            if (this.cfBusy || this.cfStarted) return 'Setting up the tunnel…';
            if (this.running) return 'Checking the route…';
            if (this.result === 'unset') return 'Not set up yet';
            if (this.result === 'fail') return 'Connection fails';
            if (this.result === 'ok') return 'Connected';
            if (this.result === 'unknown') return 'Not connected';
            return '';
        },
        statusMeta() {
            if (this.cfStarted) return 'The page loads again when the tunnel is up.';
            if (this.cfBusy) return 'The log opens when it starts.';
            if (this.running) return `via ${this.label()}`;
            if (this.result === 'unset') return 'Fill in the configuration, then check.';
            if (this.result === 'unknown') return 'Check the route to see where it stops.';
            // No times: the server is reachable, but no route check ran yet.
            if (this.result === 'ok') return this.totalMs() > 0 ? `via ${this.label()} · ${this.totalMs()} ms` : `via ${this.label()}`;
            return '';
        },
        stepState(key) {
            return this.states[key] ?? 'pending';
        },
        // ---- route check: the circuit
        // Every check with its state, what it found (the real check says it; else the text of the check), its time,
        // or a note where it has no time: the word of the real check, or "Not reached" after a failed check.
        steps() {
            const stopped = this.result === 'fail';
            return [...TRACE[this.mode], LAST_CHECK].map(([key, title, detail], index) => {
                const state = this.stepState(key);
                const row = this.info[key] ?? {};
                return {
                    key, index, state, title: this.fill(title), detail: row.detail ?? this.fill(detail), ms: this.ms[key],
                    note: row.value ?? (stopped && state === 'pending' ? 'Not reached' : ''),
                };
            });
        },
        // The probe got to this check (it passed, runs or failed there). The index after the last check is the server.
        reached(index) {
            const steps = this.steps();
            return index < steps.length ? steps[index].state !== 'pending' : this.serverState() === 'ok';
        },
        // The server at the end of the circuit: reached when every check passed.
        serverState() {
            return this.steps().every((step) => PASSED.includes(step.state)) ? 'ok' : 'pending';
        },

        // ---- state
        applyLast() {
            this.failKey = null;
            this.states = {};
            this.ms = {};
            this.info = {};
            if (this.isReal()) return this.applyLastReal();
            if (!this.configured[this.mode]) {
                this.result = 'unset';
                return;
            }
            for (const key of this.checks()) {
                this.states[key] = 'ok';
                this.ms[key] = TIMES[key];
            }
            this.result = 'ok';
        },
        // The Direct type: the result of the last real check, when it still fits what Coolify knows now (a failed
        // check for a server that is reachable again says nothing). Without one, a reachable server shows its checks
        // as passed, without times.
        applyLastReal() {
            const last = config.lastCheck;
            const failed = last?.rows?.some((row) => row.state === 'fail');
            if (last?.rows?.length && failed === !config.live) {
                this.takeRows(last.rows);
                this.result = failed ? 'fail' : 'ok';
                this.tunnelPassed();
                return;
            }
            if (config.live) {
                for (const key of this.checks()) this.states[key] = 'ok';
            }
            this.result = config.live ? 'ok' : 'unknown';
        },
        // The types with a real route check: Direct, and Cloudflare Tunnel when the tunnel is on.
        isReal() {
            return this.mode === 'direct' || (this.mode === 'cloudflare' && this.cfOn);
        },
        // Through a tunnel the check skips the port and the SSH banner ("Via tunnel"); when the sign-in passed, the
        // tunnel and the handshake did too.
        tunnelPassed() {
            if (this.mode !== 'cloudflare' || this.result !== 'ok') return;
            for (const key of ['tunnel', 'ssh']) {
                if (this.states[key] === 'skip') {
                    this.states[key] = 'ok';
                    delete this.info[key];
                }
            }
        },
        takeRows(rows) {
            for (const original of rows) {
                const row = this.mode === 'cloudflare' ? { ...original, key: TUNNEL_KEYS[original.key] ?? original.key } : original;
                this.states[row.key] = row.state;
                this.info[row.key] = row;
                if (Number.isFinite(row.ms)) this.ms[row.key] = row.ms;
                else delete this.ms[row.key];
                if (row.state === 'fail') this.failKey = row.key;
            }
        },
        setMode(mode) {
            if (this.running || mode === this.mode || SOON.includes(mode)) return;
            if (this.cfOn && mode !== 'cloudflare') {
                window.toast('This server uses the Cloudflare Tunnel.', { type: 'warning', description: 'Coolify connects to it through the tunnel.' });
                return;
            }
            this.mode = mode;
            this.applyLast();
        },
        // The real check of the Direct type: three parts on the server, each gives the rows of its steps. A row of a
        // later part can replace a row of an earlier one (the SSH handshake passes its first part and fails later).
        async testReal() {
            this.running = true;
            this.result = 'running';
            this.failKey = null;
            this.states = {};
            this.ms = {};
            this.info = {};
            for (const [part, first] of [['resolve', 'resolve'], ['reach', 'port'], ['login', 'hostkey']]) {
                // The gate of the part's first step, on the Cloudflare steps through a tunnel.
                const shown = this.mode === 'cloudflare' ? (TUNNEL_KEYS[first] ?? first) : first;
                this.states[shown] = 'run';
                let rows;
                try {
                    rows = await this.$wire.routeCheckStep(part);
                } catch {
                    rows = [{ key: first, state: 'fail', kind: 'error', message: 'Coolify did not answer. Try again.' }];
                }
                if (!rows.some((row) => row.key === first)) delete this.states[shown];
                for (const row of rows) {
                    this.takeRows([row]);
                    // One after the other, so that the eye can follow.
                    if (rows.length > 1) await sleep(140);
                }
                if (this.failKey) break;
            }
            this.result = this.failKey ? 'fail' : 'ok';
            this.tunnelPassed();
            this.running = false;
        },
        // Sets the Cloudflare Tunnel up in the chosen way. The server answers what happened: started (the log
        // opens), enabled (the page loads again), conflict (a DNS record to replace), or invalid / error (a toast).
        async setUpTunnel() {
            const cf = this.settings.cloudflare;
            const tokenId = cf.method === 'api' ? cf.tokenId : (cf.method === 'token' ? cf.tunnelId : null);
            const newToken = cf.method === 'token' && cf.tunnelId === 'new' ? cf.token : null;
            await this.runSetUp(() => this.$wire.setUpCloudflareTunnel(cf.method, cf.hostname, tokenId || null, newToken));
        },
        async replaceDnsRecord() {
            await this.runSetUp(() => this.$wire.replaceCloudflareDnsRecord());
        },
        async runSetUp(call) {
            if (this.running) return;
            this.running = true;
            this.cfBusy = true;
            this.cfConflict = null;
            let answer = null;
            try {
                answer = await call();
            } finally {
                this.running = false;
                this.cfBusy = false;
            }
            if (answer?.status === 'conflict') this.cfConflict = answer.current ?? '';
            if (answer?.status === 'started') {
                this.cfStarted = true;
                this.settings.cloudflare.token = '';
            }
        },
        // The preview types have no real check yet: their checks pass one by one with sample times.
        async test() {
            if (this.running) return;
            if (this.isReal()) return this.testReal();
            if (this.mode === 'cloudflare') return this.setUpTunnel();
            this.configured[this.mode] = true;
            this.running = true;
            this.result = 'running';
            this.failKey = null;
            this.states = {};
            this.ms = {};
            for (const key of this.checks()) {
                this.states[key] = 'run';
                await sleep(320);
                this.states[key] = 'ok';
                this.ms[key] = TIMES[key] + Math.round(Math.random() * 6);
            }
            this.result = 'ok';
            this.running = false;
        },
        removeRoute() {
            this.configured[this.mode] = false;
            this.applyLast();
        },
        goToField(field) {
            const el = this.$root.querySelector(`[data-cx-field="${field}"]`);
            if (!el) return;
            el.scrollIntoView({ behavior: 'smooth', block: 'center' });
            el.classList.remove('cx-flash');
            void el.offsetWidth;
            el.classList.add('cx-flash');
            // The control itself, not the info button next to its label.
            el.querySelector('input:not([type=hidden]), button[aria-haspopup]')?.focus({ preventScroll: true });
        },
    };
}
