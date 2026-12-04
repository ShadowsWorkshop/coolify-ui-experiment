@php
    $meta = $server->server_metadata ?? [];
    // Bytes as GB (one decimal), below 1 GB as MB.
    $size = function ($bytes) {
        if (! is_numeric($bytes)) {
            return null;
        }

        return $bytes >= 1073741824
            ? rtrim(rtrim(number_format($bytes / 1073741824, 1), '0'), '.').' GB'
            : round($bytes / 1048576).' MB';
    };
    $usedOf = fn ($used, $total) => is_numeric($total)
        ? (is_numeric($used) ? $size($used).' of '.$size($total).' used' : $size($total))
        : null;
    $cpus = $meta['cpus'] ?? null;
    $upSince = null;
    if (filled($meta['uptime_since'] ?? null)) {
        try {
            $upSince = \Illuminate\Support\Carbon::parse($meta['uptime_since']);
        } catch (\Throwable) {
            $upSince = null;
        }
    }
    $gpus = $server->detectedGpus();
    $gpuValue = $gpus ? (count($gpus) === 1 ? $gpus[0]['name'] : count($gpus).' × '.$gpus[0]['name']) : null;
    $swapValue = ($meta['swap_total_bytes'] ?? null) === 0 ? 'None' : $usedOf($meta['swap_used_bytes'] ?? null, $meta['swap_total_bytes'] ?? null);
    // systemd-detect-virt names → product names.
    $virt = $meta['virtualization'] ?? null;
    $virtValue = filled($virt) ? ([
        'none' => 'None (bare metal)', 'kvm' => 'KVM', 'qemu' => 'QEMU', 'vmware' => 'VMware', 'microsoft' => 'Hyper-V',
        'oracle' => 'VirtualBox', 'xen' => 'Xen', 'amazon' => 'AWS Nitro', 'google' => 'Google Compute Engine',
        'apple' => 'Apple Virtualization', 'parallels' => 'Parallels', 'bhyve' => 'bhyve', 'docker' => 'Docker container',
        'podman' => 'Podman container', 'lxc' => 'LXC container', 'lxc-libvirt' => 'LXC container', 'openvz' => 'OpenVZ',
        'wsl' => 'WSL', 'systemd-nspawn' => 'systemd-nspawn',
    ][$virt] ?? ucfirst($virt)) : null;
    $dockerValue = collect([
        $server->dockerVersion() ? 'Engine: '.$server->dockerVersion() : null,
        $server->composeVersion() ? 'Compose: '.$server->composeVersion() : null,
    ])->filter()->join(' | ') ?: null;
    $kernelUpdate = $meta['kernel_update'] ?? null;
    $kernelUpdateText = match ($kernelUpdate['type'] ?? null) {
        'reboot' => 'Kernel '.$kernelUpdate['version'].' is installed. Reboot the server to use it.',
        'package' => 'Kernel update '.$kernelUpdate['version'].' is available ('.($kernelUpdate['package'] ?? 'linux-image').'). Update the server packages, then reboot.',
        default => null,
    };
    $refresh = 'Refresh to read it';
    // Rows: what it is, what it has, how it runs (the grid flows, so a missing card moves the rest up).
    // Label, value (null: muted text), x-reicon name, muted text.
    $systemTiles = [
        ['Server ID', $server->uuid, 'server-square', null],
        ['Operating system', $meta['os'] ?? null, 'monitor', null],
        ['Kernel', $meta['kernel'] ?? null, 'terminal', null],
        ['Architecture', $meta['arch'] ?? null, 'structure', null],
        ['Virtualization', $virtValue, 'layers', $refresh],
        ['CPU', is_numeric($cpus) && $cpus > 0 ? $cpus.' Logical '.((int) $cpus === 1 ? 'CPU' : 'CPUs') : null, 'cpu', null],
        ['Memory', $size($meta['memory_bytes'] ?? null), 'sd-card', null],
        ['Swap', $swapValue, 'refresh3', $refresh],
        ['Disk', $usedOf($meta['disk_used_bytes'] ?? null, $meta['disk_total_bytes'] ?? null), 'ssd', $refresh],
        ['GPU', $gpuValue, 'cpu-bolt', $gpus === null ? 'Not checked' : null],
        ['Docker', $dockerValue, 'docker', null],
        ['Filesystem', $meta['filesystem'] ?? null, 'folder', $refresh],
        ['Uptime', $upSince ? $upSince->diffForHumans(['syntax' => \Carbon\CarbonInterface::DIFF_ABSOLUTE, 'parts' => 2, 'minimumUnit' => 'minute']) : null, 'time-back', null],
    ];
@endphp

{{-- System facts as the "Core systems" cards of the Overview page: an icon chip, the label, the value under it
     (a long value wraps to two lines). Two per row, five when the section is 60rem or wider. Without fetched
     details the header action fetches them. --}}
@if ($meta)
    <div class="@container min-w-0">
        <dl class="grid min-w-0 grid-cols-2 gap-2 @min-[60rem]:grid-cols-5">
            @foreach ($systemTiles as [$tileLabel, $tileValue, $tileIcon, $tileMissing])
                <div class="flex min-w-0 items-center gap-3 rounded-xl border border-neutral-200 bg-neutral-50 p-3 dark:border-white/[0.07] dark:bg-white/[0.04]"
                    data-server-info="{{ \Illuminate\Support\Str::slug($tileLabel) }}">
                    {{-- Neutral chip (a fact, no state); the icons as in the sidebar (Docker too). --}}
                    <span class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-neutral-500/10 text-neutral-500 dark:text-fg-dim"
                        aria-hidden="true">
                        <x-reicon :name="$tileIcon" class="size-[18px]" />
                    </span>
                    <span class="min-w-0 flex-1">
                        <dt class="block truncate text-[13px] font-medium text-neutral-950 dark:text-fg">{{ $tileLabel }}</dt>
                        @if (filled($tileValue))
                            <dd class="mt-0.5 flex min-w-0 items-start gap-1.5 text-[12px] text-neutral-500 dark:text-fg-dim">
                                <span class="line-clamp-2 min-w-0 break-words">{{ $tileValue }}</span>
                                @if ($tileLabel === 'Kernel' && $kernelUpdateText)
                                    {{-- A newer kernel: installed (reboot) or in the apt cache. --}}
                                    <x-ui.tooltip label="Kernel update available" align="start" class="shrink-0" data-kernel-update><x-reicon name="circle-arrow-up" variant="outline" class="server-info-update size-4" /><x-slot:content>{{ $kernelUpdateText }}</x-slot:content></x-ui.tooltip>
                                @endif
                            </dd>
                        @else
                            <dd class="mt-0.5 truncate text-[12px] text-neutral-400 italic dark:text-fg-faint">{{ $tileMissing ?? 'Not available' }}</dd>
                        @endif
                    </span>
                </div>
            @endforeach
        </dl>
    </div>
@else
    <p class="text-[13px] text-neutral-500 dark:text-fg-dim">
        No system details yet. Fetch them to see the operating system, hardware, and versions.
    </p>
@endif
{{-- The GPU card says the model; the list (with memory) only when GPUs were found. --}}
@if (filled($server->detectedGpus()))
    <div class="mt-5">
        <p class="text-xs font-medium text-neutral-500 dark:text-fg-dim">GPUs</p>
        <x-server.gpu-list :server="$server" class="mt-2" />
    </div>
@endif
