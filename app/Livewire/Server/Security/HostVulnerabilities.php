<?php

namespace App\Livewire\Server\Security;

use App\Actions\Server\CheckUpdates;
use App\Jobs\ImageRescanJob;
use App\Jobs\ScanHostPackagesJob;
use App\Livewire\Concerns\ManagesServerPackageUpdates;
use App\Livewire\ImageScan\Vulnerabilities;
use App\Models\ImageScan;
use App\Models\Server;
use App\Models\ServerHostScan;
use App\Models\ServiceApplication;
use App\Models\ServiceDatabase;
use App\Services\ImageScan\Finding;
use App\Services\ImageScan\FindingsExport;
use App\Services\ImageScan\RelevanceRules;
use App\Services\ImageScan\ResourceScans;
use App\Services\ImageScan\SecurityRules;
use App\Services\ImageScan\TeamVulnerabilities;
use App\Traits\ListensToTeamChannel;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Vulnerabilities of a server: in its system packages (ScanHostPackages) and in the Docker images that run on it (the
 * current scan of every resource on the server). A row is a vulnerability with its type, packages and fix.
 */
class HostVulnerabilities extends Component
{
    use AuthorizesRequests;
    use ListensToTeamChannel;
    use ManagesServerPackageUpdates;
    use WithPagination;

    public Server $server;

    #[Locked]
    public bool $hostScanRunning = false;

    private const SORT_COLUMNS = ['vulnerability', 'package', 'fixed', 'severity'];

    private const SEVERITY_ORDER = ['unknown' => 0, 'low' => 1, 'medium' => 2, 'high' => 3, 'critical' => 4];

    public int $perPage = 10;

    /** `<column>_<asc|desc>`, or empty for the stored order: exploited first, then fixable, then risk. */
    #[Locked]
    public string $sortBy = '';

    public string $search = '';

    /** Shows the findings in installed kernels that the server does not run; they are no risk now, so they are hidden. */
    public bool $showOtherKernels = false;

    /** The filter of the list: one of SHOW. */
    public string $show = 'all';

    /** 'rows' (Split by app): one row per vulnerability in the system and in each app; 'cves' (Merge same CVEs): one row per vulnerability. */
    public string $view = 'rows';

    public function updatedView(): void
    {
        if (! in_array($this->view, ['rows', 'cves'], true)) {
            $this->view = 'rows';
        }
        $this->resetPage();
    }

    /** The key of the row that a finding row belongs to in the current view. */
    private function groupKey(array $row): string
    {
        $id = $row['finding']->displayId ?: $row['finding']->id;

        return $this->view === 'cves' ? $id : $row['type'].'|'.$row['where'].'|'.$id;
    }

    public const SHOW = [
        'all' => 'All',
        'system' => 'System packages',
        'images' => 'Docker images',
        'critical' => 'Critical',
        'severe' => 'Critical and high',
        'exploit' => 'Known or likely exploit',
        'fix' => 'Fix available',
    ];

    /** Whether a row is in a Show filter. */
    private static function inShow(string $show, array $row, mixed $patchResult): bool
    {
        $finding = $row['finding'];

        return match ($show) {
            'system' => $row['type'] === 'system',
            'images' => $row['type'] === 'image',
            'exploit' => SecurityRules::exploitSignal($finding) !== null,
            'fix' => filled($finding->fixedIn) || ($row['type'] === 'system' && self::hasFix($finding, $patchResult)),
            'critical' => $finding->severity === 'critical',
            'severe' => in_array($finding->severity, ['critical', 'high'], true),
            default => true,
        };
    }

    /**
     * The vulnerabilities of the Docker images on this server: the current scan of every resource on it, without the
     * ignored and the not relevant findings (as the Security page of the resource).
     *
     * @return list<array{finding: Finding, type: string, where: string, href: ?string, image: string}>
     */
    private function imageRows(): array
    {
        $rows = [];
        $owners = ImageScan::query()->where('server_id', $this->server->id)->select(['resource_type', 'resource_id'])->distinct()->get()
            ->map(fn (ImageScan $row) => $row->resource)->filter();
        foreach ($owners as $owner) {
            $resource = $owner instanceof ServiceApplication || $owner instanceof ServiceDatabase ? $owner->service : $owner;
            if ($resource === null) {
                continue;
            }
            $rules = RelevanceRules::forResource($owner);
            $where = $resource === $owner ? (string) $owner->name : $resource->name.' › '.$owner->name;
            $href = TeamVulnerabilities::vulnerabilitiesUrl($resource);
            foreach (ResourceScans::currentFor($owner)->where('server_id', $this->server->id) as $scan) {
                foreach (ResourceScans::findings($scan) as $finding) {
                    if (SecurityRules::isRelevant($finding, $rules)) {
                        $rows[] = ['finding' => $finding, 'type' => 'image', 'where' => $where, 'href' => $href, 'image' => (string) $scan->image_ref];
                    }
                }
            }
        }

        return $rows;
    }

    public function updatedShow(): void
    {
        if (! array_key_exists($this->show, self::SHOW)) {
            $this->show = 'all';
        }
        $this->resetPage();
    }

    /** Moves an attention item to the Ignored list (shared with the server Overview and Security › Overview). */
    public function ignoreAttention(string $key): void
    {
        $this->authorize('update', $this->server);
        if (! collect($this->attention($this->findingSets())['items'])->contains('key', $key)) {
            return;
        }
        $ignored = (array) ($this->server->settings->ignored_attention ?? []);
        $ignored[$key] = ['at' => now()->toIso8601String(), 'by' => auth()->user()?->name];
        $this->server->settings->update(['ignored_attention' => $ignored]);
        $this->dispatch('refreshServerShow');
    }

    public function restoreAttention(string $key): void
    {
        $this->authorize('update', $this->server);
        $ignored = (array) ($this->server->settings->ignored_attention ?? []);
        unset($ignored[$key]);
        $this->server->settings->update(['ignored_attention' => $ignored ?: null]);
        $this->dispatch('refreshServerShow');
    }

    /** Whether an update from the last patch check, or a reboot, fixes the finding. */
    private static function hasFix(Finding $finding, mixed $patchResult): bool
    {
        return CheckUpdates::fixingUpdates($finding->package, $patchResult) !== []
            || CheckUpdates::kernelStatus($finding->package, $finding->version, $finding->fixedIn, $patchResult) === 'fixed_after_reboot';
    }

    /**
     * What to do about the vulnerabilities of this server, most urgent first, in the shape of x-server.attention.
     *
     * @param  array{hostScan: ?ServerHostScan, patchResult: mixed, runningKernel: ?string, active: list<Finding>}  $sets
     * @return array{items: list<array<string, mixed>>, ignored: list<array<string, mixed>>}
     */
    private function attention(array $sets): array
    {
        $hostScan = $sets['hostScan'];
        $patchResult = $sets['patchResult'];
        $active = collect($sets['active']);
        $canUpdate = auth()->user()?->can('update', $this->server) ?? false;
        $updatesUrl = route('server.security.patches', ['server_uuid' => $this->server->uuid]);
        $items = [];
        $add = function (string $key, string $tone, string $icon, string $title, string $reason, ?string $href = null, ?string $link = null, ?string $click = null) use (&$items): void {
            $items[] = compact('key', 'tone', 'icon', 'title', 'reason', 'href', 'link', 'click');
        };
        $names = fn ($packages, int $shown = 3) => collect($packages)->unique()->values()->pipe(fn ($all) => $all->take($shown)->implode(', ').($all->count() > $shown ? ' and '.($all->count() - $shown).' more' : ''));
        $ids = fn ($findings) => collect($findings)->map(fn (Finding $f) => $f->displayId ?: $f->id)->unique()->count();

        if ($hostScan?->error_code !== null && ! $this->hostScanRunning) {
            $add('vuln-scan-failed', 'warning', 'refresh', 'The last scan failed',
                str($hostScan->error_code->message([...($hostScan->error_context ?? []), 'server' => $this->server->name]))->limit(160)->value(),
                click: $canUpdate ? '$wire.scanHostPackages()' : null, link: 'Scan again');
        }
        $exploited = collect($sets['rows'])->filter(fn (array $row) => SecurityRules::exploitSignal($row['finding']) === SecurityRules::EXPLOITED);
        if ($exploited->isNotEmpty()) {
            $n = $exploited->map(fn (array $row) => $row['type'].($row['finding']->displayId ?: $row['finding']->id))->unique()->count();
            $fixed = $exploited->filter(fn (array $row) => $row['type'] === 'system' && self::hasFix($row['finding'], $patchResult))->isNotEmpty();
            $places = $exploited->map(fn (array $row) => $row['type'] === 'image' ? $row['where'] : $row['finding']->package);
            $add('vuln-exploited', 'warning', 'siren', $n.' '.str('vulnerability')->plural($n).' with a known exploit',
                'In '.$names($places).'. A known exploit makes an attack easier; it does not mean that this server was attacked. '.($fixed ? 'An update fixes it.' : 'Update when a fix comes out.'),
                click: "\$wire.set('show', 'exploit')", link: 'Show');
        }
        $rebootFix = $active->filter(fn (Finding $f) => CheckUpdates::kernelStatus($f->package, $f->version, $f->fixedIn, $patchResult) === 'fixed_after_reboot');
        if ($rebootFix->isNotEmpty()) {
            $n = $ids($rebootFix);
            $add('vuln-reboot', 'warning', 'restart', 'Reboot to fix '.$n.' kernel '.str('vulnerability')->plural($n),
                'The fixed kernel is installed. Containers stop until the server is back.',
                click: $canUpdate ? "document.getElementById('server-vulns-reboot-trigger')?.click()" : null, link: 'Reboot server');
        }
        $byUpdate = $active->filter(fn (Finding $f) => CheckUpdates::fixingUpdates($f->package, $patchResult) !== []);
        if ($byUpdate->isNotEmpty()) {
            $n = $ids($byUpdate);
            $add('vuln-updates', 'info', 'download', $n.' '.str('vulnerability')->plural($n).' fixed by an update',
                'Update '.$names($byUpdate->pluck('package')).'.', $updatesUrl.'#server-available-updates-section', 'Open Updates');
        }
        if ($hostScan?->eol) {
            $add('vuln-eol', 'warning', 'alert-triangle', 'The operating system gets no security updates',
                trim(data_get($hostScan->eol, 'name').' '.data_get($hostScan->eol, 'version')).' is end of life. Upgrade the operating system of this server.');
        }
        if ($active->isNotEmpty() && ! is_array($patchResult)) {
            $add('vuln-patch-check', 'info', 'refresh', 'Updates not checked yet', 'Check for updates to see which vulnerabilities an update fixes.', $updatesUrl, 'Open Updates');
        }

        $ignoredKeys = (array) ($this->server->settings->ignored_attention ?? []);

        return [
            'items' => array_values(array_filter($items, fn (array $item) => ! array_key_exists($item['key'], $ignoredKeys))),
            'ignored' => array_values(array_map(fn (array $item) => [...$item, 'ignored' => $ignoredKeys[$item['key']]], array_filter($items, fn (array $item) => array_key_exists($item['key'], $ignoredKeys)))),
        ];
    }

    public function sortFindings(string $sortBy): void
    {
        [$column, $direction] = array_pad(explode('_', $sortBy, 2), 2, null);
        if (! in_array($column, self::SORT_COLUMNS, true) || ! in_array($direction, ['asc', 'desc'], true)) {
            return;
        }
        $this->sortBy = $sortBy;
        $this->resetPage();
    }

    /**
     * @param  list<array{finding: Finding}>  $findings  Rows.
     * @return list<array{finding: Finding}>
     */
    private function sortedFindings(array $findings): array
    {
        if ($this->sortBy === '') {
            return $findings;
        }
        [$column, $direction] = explode('_', $this->sortBy, 2);
        $compare = match ($column) {
            'vulnerability' => fn (Finding $a, Finding $b): int => strnatcasecmp($a->displayId, $b->displayId),
            'package' => fn (Finding $a, Finding $b): int => strnatcasecmp($a->package, $b->package),
            'fixed' => fn (Finding $a, Finding $b): int => version_compare($a->fixedIn ?? '', $b->fixedIn ?? ''),
            'severity' => fn (Finding $a, Finding $b): int => (self::SEVERITY_ORDER[$a->severity] ?? 0) <=> (self::SEVERITY_ORDER[$b->severity] ?? 0),
        };
        // Findings without a fix stay last in both directions; usort keeps the stored order for equal values.
        usort($findings, function (array $a, array $b) use ($column, $compare, $direction): int {
            [$a, $b] = [$a['finding'], $b['finding']];
            if ($column === 'fixed' && ($a->fixedIn === null) !== ($b->fixedIn === null)) {
                return $a->fixedIn === null ? 1 : -1;
            }

            return $direction === 'asc' ? $compare($a, $b) : $compare($b, $a);
        });

        return $findings;
    }

    public function updatedShowOtherKernels(): void
    {
        $this->resetPage();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedPerPage(): void
    {
        $this->perPage = max(1, min(100, $this->perPage));
        $this->resetPage();
    }

    public function getListeners(): array
    {
        return $this->teamChannelListeners([
            'ServerPatchCheckFinished' => 'scanFinished',
        ]);
    }

    public function mount(string $server_uuid): void
    {
        $this->server = Server::ownedByCurrentTeam()->whereUuid($server_uuid)->firstOrFail();
        $this->authorize('viewSecurity', $this->server);
        $this->loadResult();
    }

    public function loadResult(): void
    {
        $this->server->settings->refresh();
        $this->hostScanRunning = Cache::has(ScanHostPackagesJob::runningCacheKey($this->server));
    }

    public function scanFinished(array $event = []): void
    {
        $serverUuid = data_get($event, 'serverUuid');
        if ($serverUuid !== null && $serverUuid !== $this->server->uuid) {
            return;
        }
        $this->loadResult();
    }

    public function scanHostPackages(): mixed
    {
        try {
            $this->authorize('update', $this->server);
            if ($this->server->isTransferredAway()) {
                throw new \RuntimeException('This server is managed by another Coolify instance.');
            }
            if (! ImageRescanJob::canRunOn($this->server)) {
                $this->dispatch('error', message: 'Turn on image scanning for this server first.');

                return null;
            }
            ScanHostPackagesJob::dispatchManual($this->server);
            $this->hostScanRunning = true;

            return null;
        } catch (\Throwable $e) {
            return handleError($e, $this);
        }
    }

    /**
     * Updates the package of a host finding with the updates that the last patch check found for it.
     */
    public function updateVulnerablePackage(string $package): mixed
    {
        try {
            $this->authorize('update', $this->server);
            $isFinding = collect($this->server->hostScan()->first()?->findingList() ?? [])->contains(fn ($finding) => $finding->package === $package);
            $packages = array_column(CheckUpdates::fixingUpdates($package, $this->server->settings->patch_check_result), 'package');
            if (! $isFinding || $packages === []) {
                $this->dispatch('error', message: 'This package has no update in the last check. Run "Check for updates" on the Patching page.');

                return null;
            }
            $this->runUpdate(packages: $packages);

            return null;
        } catch (\Throwable $e) {
            return handleError($e, $this);
        }
    }

    /**
     * The host scan, the patch check with the kernel that ran during the scan, and the findings: in the running kernel
     * (active), in other installed kernels, and the ones that the list shows on all pages (search and sort).
     *
     * @return array{hostScan: ?ServerHostScan, patchResult: mixed, runningKernel: ?string, active: list<Finding>, otherKernels: list<Finding>, rows: list<array<string, mixed>>, shown: list<array<string, mixed>>}
     */
    private function findingSets(): array
    {
        $hostScan = $this->server->hostScan()->first();
        $patchResult = $this->server->settings->patch_check_result;
        // The kernel that ran during the scan; the patch check can be older, for example from before a reboot.
        $runningKernel = data_get($hostScan?->summary, 'running_kernel') ?? data_get($patchResult, 'kernels.running');
        if (is_array($patchResult) && $runningKernel !== null) {
            data_set($patchResult, 'kernels.running', $runningKernel);
        }
        [$otherKernelFindings, $activeFindings] = collect($hostScan?->findingList() ?? [])
            ->partition(fn ($finding) => CheckUpdates::isOtherKernelPackage($finding->package, $finding->version, $runningKernel))
            ->map(fn ($findings) => $findings->values()->all());
        $hostFindings = $this->showOtherKernels ? [...$activeFindings, ...$otherKernelFindings] : $activeFindings;
        $rows = [
            ...array_map(fn (Finding $finding) => ['finding' => $finding, 'type' => 'system', 'where' => '', 'href' => null, 'image' => ''], $hostFindings),
            ...$this->imageRows(),
        ];
        $search = trim($this->search);
        $shown = array_values(array_filter($this->sortedFindings($rows), fn (array $row): bool => self::inShow($this->show, $row, $patchResult)
            && ($search === '' || str(implode(' ', [$row['finding']->displayId, $row['finding']->id, ...$row['finding']->aliases, $row['finding']->package, $row['finding']->title, $row['where'], $row['image']]))
                ->contains($search, ignoreCase: true))));

        return [
            'hostScan' => $hostScan,
            'patchResult' => $patchResult,
            'runningKernel' => $runningKernel,
            'active' => $activeFindings,
            'otherKernels' => $otherKernelFindings,
            'rows' => $rows,
            'shown' => $shown,
        ];
    }

    /**
     * The shown findings as export rows, with the ID that the page shows.
     *
     * @return list<array{finding: Finding, state: string, ignore: null, image: string, id: string}>
     */
    private function exportRows(): array
    {
        $this->authorize('viewSecurity', $this->server);

        return array_map(fn (array $row): array => [
            'finding' => $row['finding'],
            'state' => filled($row['finding']->fixedIn) ? 'fixed' : 'no_fix',
            'ignore' => null,
            'image' => $row['type'] === 'image' ? $row['image'] : 'system',
            'id' => $row['finding']->displayId !== '' ? $row['finding']->displayId : $row['finding']->id,
        ], $this->findingSets()['shown']);
    }

    /**
     * The shown findings as text for the clipboard: a Markdown table or the IDs.
     */
    public function copyList(string $format): string
    {
        abort_unless(in_array($format, ['markdown', 'ids'], true), 404);
        $this->skipRender();
        $rows = $this->exportRows();
        if ($format === 'ids') {
            return FindingsExport::ids($rows);
        }

        $count = trans_choice('{1} 1 finding|[2,*] :count findings', count($rows), ['count' => number_format(count($rows))]);

        return FindingsExport::markdown("Vulnerabilities of the server {$this->server->name} ({$count})", $rows, false, false);
    }

    /**
     * Downloads the shown findings as CSV or JSON.
     */
    public function downloadList(string $format): StreamedResponse
    {
        abort_unless(in_array($format, ['csv', 'json'], true), 404);
        $rows = $this->exportRows();
        $content = $format === 'csv'
            ? FindingsExport::csv($rows, Vulnerabilities::FIX_STATES)
            : FindingsExport::json(['type' => 'server', 'name' => (string) $this->server->name, 'uuid' => (string) $this->server->uuid], $rows, Vulnerabilities::FIX_STATES);
        $name = (Str::slug((string) $this->server->name) ?: 'server').'-host-vulnerabilities-'.now()->toDateString().'.'.$format;

        return response()->streamDownload(function () use ($content): void {
            echo $content;
        }, $name, ['Content-Type' => $format === 'csv' ? 'text/csv; charset=UTF-8' : 'application/json']);
    }

    public function render(): View
    {
        $sets = $this->findingSets();
        [
            'hostScan' => $hostScan,
            'patchResult' => $patchResult,
            'runningKernel' => $runningKernel,
            'active' => $activeFindings,
            'otherKernels' => $otherKernelFindings,
            'shown' => $matchingFindings,
        ] = $sets;
        $hostFindings = $this->showOtherKernels ? [...$activeFindings, ...$otherKernelFindings] : $activeFindings;
        $installedKernels = collect(data_get($patchResult, 'kernels.installed', []));
        $runningKernelVersion = data_get($installedKernels->firstWhere('release', $runningKernel), 'version');

        $this->perPage = max(1, min(100, $this->perPage));
        // One row per vulnerability, with all its packages (the same CVE in openssh-client and openssh-server).
        $groups = collect($matchingFindings)->groupBy(fn (array $row) => $this->groupKey($row))->map(fn ($rows) => $rows->values()->all())->values();
        $lastPage = max(1, (int) ceil($groups->count() / $this->perPage));
        $page = max(1, min((int) $this->getPage(), $lastPage));
        if ($page !== $this->getPage()) {
            $this->setPage($page);
        }

        $kernelStatusCounts = collect($activeFindings)
            ->map(fn ($finding) => CheckUpdates::kernelStatus($finding->package, $finding->version, $finding->fixedIn, $patchResult))
            ->filter()
            ->countBy();

        $showCounts = collect(self::SHOW)->map(fn ($label, $key) => collect($sets['rows'])
            ->filter(fn (array $row): bool => self::inShow($key, $row, $patchResult))
            ->map(fn (array $row) => $this->groupKey($row))->unique()->count())->all();

        return view('livewire.server.security.host-vulnerabilities', [
            'attention' => $this->attention($sets),
            'showCounts' => $showCounts,
            'kernelStatusCounts' => $kernelStatusCounts,
            'otherKernelCount' => max(count($otherKernelFindings), (int) data_get($hostScan?->summary, 'other_kernels', 0)),
            'hasOldKernels' => $runningKernelVersion !== null && $installedKernels->contains(fn ($kernel) => version_compare($kernel['version'], $runningKernelVersion, '<')),
            'runningKernel' => $runningKernel,
            'bootKernel' => data_get(CheckUpdates::bootKernel($patchResult), 'release'),
            'hostScan' => $hostScan,
            'hostFindings' => $hostFindings,
            'hasRows' => $sets['rows'] !== [],
            'shownCount' => count($matchingFindings),
            'shownHostFindings' => new LengthAwarePaginator(
                $groups->forPage($page, $this->perPage)->values(),
                $groups->count(),
                $this->perPage,
                $page,
            ),
            'hostScanAvailable' => ImageRescanJob::canRunOn($this->server),
            'result' => $patchResult,
        ]);
    }
}
