// Explains custom Docker run options the way Coolify applies them
// (convertDockerRunToCompose): the supported flags are described, any other
// flag is marked as ignored. Used by Application → General → Container.

const FLAGS = {
    '--cap-add': (v) => `Adds the ${v || '…'} Linux capability.`,
    '--cap-drop': (v) => `Removes the ${v || '…'} Linux capability.`,
    '--security-opt': (v) => `Security option ${v || '…'}.`,
    '--sysctl': (v) => `Kernel setting ${v || '…'}.`,
    '--device': (v) => `Gives the container the device ${v || '…'}.`,
    '--init': () => 'Runs a small init process that cleans up child processes.',
    '--ulimit': (v) => `Resource limit ${v || '…'}.`,
    '--privileged': () => 'Full access to the host. Use only when you must.',
    '--ip': (v) => `Fixed IPv4 address ${v || '…'}.`,
    '--ip6': (v) => `Fixed IPv6 address ${v || '…'}.`,
    '--shm-size': (v) => `Shared memory of ${v || '…'}.`,
    '--dns': (v) => `Uses the DNS server ${v || '…'}.`,
    '--gpus': (v) => `GPU access (${/device=([\w,-]+)/.exec(v || '')?.[1] || 'all'}).`,
    '--hostname': (v) => `Container hostname ${v || '…'}.`,
    '--entrypoint': (v) => `Starts with ${v || '…'} instead of the image's entrypoint.`,
};

const BOOLEAN = new Set(['--init', '--privileged']);

// What each Linux capability allows (man 7 capabilities), in short words.
const CAP_NAMES = {
    ALL: 'every', NET_ADMIN: 'network configuration', NET_RAW: 'raw network socket (ping)',
    NET_BIND_SERVICE: 'low port binding (below 1024)', NET_BROADCAST: 'network broadcast',
    SYS_ADMIN: 'system administration', SYS_PTRACE: 'process tracing (debuggers)', SYS_CHROOT: 'chroot',
    SYS_TIME: 'system clock', SYS_MODULE: 'kernel module loading', SYS_NICE: 'process priority',
    SYS_RESOURCE: 'resource limit override', SYS_BOOT: 'reboot', SYS_RAWIO: 'raw device I/O',
    SYS_PACCT: 'process accounting', SYS_TTY_CONFIG: 'terminal configuration', MKNOD: 'device file creation',
    CHOWN: 'file ownership change', DAC_OVERRIDE: 'file permission bypass',
    DAC_READ_SEARCH: 'file read permission bypass', FOWNER: 'file owner check bypass',
    FSETID: 'set-ID bit keeping', KILL: 'signal any process', SETUID: 'user ID switching',
    SETGID: 'group ID switching', SETPCAP: 'capability transfer', SETFCAP: 'file capability setting',
    AUDIT_WRITE: 'audit log writing', AUDIT_CONTROL: 'audit configuration', AUDIT_READ: 'audit log reading',
    IPC_LOCK: 'memory locking', IPC_OWNER: 'shared memory permission bypass', LEASE: 'file lease',
    LINUX_IMMUTABLE: 'immutable file flag', MAC_ADMIN: 'MAC policy administration',
    MAC_OVERRIDE: 'MAC policy override', SYSLOG: 'kernel log access', WAKE_ALARM: 'wake alarm',
    BLOCK_SUSPEND: 'suspend blocking', BPF: 'BPF program loading', PERFMON: 'performance monitoring',
    CHECKPOINT_RESTORE: 'checkpoint and restore',
};

const CAP = { '--cap-add': ['+', 'Adds'], '--cap-drop': ['−', 'Removes'] };

/** Split like a shell (quotes kept together), then pair each flag with its value. */
export function parseDockerRunFlags(text) {
    const tokens = String(text || '').match(/"(?:\\.|[^"])*"|'(?:\\.|[^'])*'|\S+/g) || [];
    const flags = [];
    for (let i = 0; i < tokens.length; i++) {
        const token = tokens[i];
        if (!token.startsWith('-')) continue;
        let [flag, value] = token.split(/=(.*)/s);
        if (value === undefined && !BOOLEAN.has(flag) && tokens[i + 1] && !tokens[i + 1].startsWith('-')) {
            value = tokens[++i];
        }
        flags.push({ flag, value: (value || '').replace(/^(['"])(.*)\1$/, '$2') });
    }
    return flags;
}

/** One row per flag: the codes to show, the sentence, and its tone. */
export function explainDockerRunFlags(text) {
    return parseDockerRunFlags(text).map(({ flag, value }) => {
        const known = FLAGS[flag];
        const title = value ? `${flag} ${value}` : flag;
        if (CAP[flag] && value) {
            const name = CAP_NAMES[String(value).toUpperCase().replace(/^CAP_/, '')];
            return {
                title, sign: CAP[flag][0], code: value, warn: false, ignored: false,
                text: name ? `${CAP[flag][1]} the ${name} capability.` : `${CAP[flag][1]} this Linux capability.`,
            };
        }
        return {
            title, sign: null, code: flag, ignored: !known, warn: !known || flag === '--privileged',
            text: known ? known(value) : 'Not supported. Coolify ignores it.',
        };
    });
}
