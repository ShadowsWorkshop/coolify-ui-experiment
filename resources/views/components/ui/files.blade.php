{{--
    File browser (docs/ui/data.md#files): FileEditor of the web library in its read-only mode (n4-supervisor's running
    config). Left the TreePane: a header band (root, file count) over the FileTree (28px rows, 12px indent per level,
    chevrons, material file icons, folders first; a right-click menu with Open and Copy path). Right: the open files as
    tabs (FileTabs), then the chosen file (FileView: header band with icon, name, lines · size and Copy; the code with a
    line-number gutter, indent guides and syntax colors) or the chosen folder (FolderView: its files in a table, and its
    README). Side by side from a 48rem wide component, else the tree over the file. A file shows `lines` lines at a time
    (a number in its header changes that) and is shorter when it has fewer; :lines="false" fills the height you give it.
    <x-ui.files :files="['docker-compose.yml' => $yaml, 'dynamic/a.yaml' => $a]" root="/data/coolify/proxy" open="docker-compose.yml" />
    <x-ui.files :files="$files" :lines="false" class="h-[40rem]" />
    <x-ui.files :files="['docker-compose.yml' => $text]" open="docker-compose.yml" :tree="false" editable model="text" />
    <x-ui.files :files="$pages" editable :models="['a.html' => 'pages.a', 'b.html' => 'pages.b']" />
    <x-ui.files :files="$files" :file-actions="['a.yaml' => [['key' => 'edit', 'label' => 'Edit', 'icon' => 'edit']], 'coolify.yaml' => 'Managed']" />
--}}
@props([
    // path (with / for folders) => content
    'files' => [],
    // Name of the root folder in the tree header (Copy path puts it before the path).
    'root' => 'Files',
    // The file or folder that shows first ('' is the root folder).
    'open' => null,
    // path => [['key' => 'edit', 'label' => 'Edit', 'icon' => 'edit', 'danger' => false], …] (icon buttons in the file
    // header; a click sends the window event `ui-files-action` with { action, path }), or path => 'Managed' (a tag).
    'fileActions' => [],
    // false: only the file view (no TreePane, no tabs, no folder views), so no other file or folder opens: one file shown
    // as in the browser, its header with the full path (root + path).
    'tree' => true,
    // Lines of a file that show at once (5 to 200; the code scrolls inside). The user can change it in the file header,
    // and the browser keeps that. false: no limit, the component fills the height that the page gives it.
    'lines' => 20,
    // The open file can be edited: `model` is the Livewire property with its text. `models` (path => property): every
    // file in it can be edited.
    'editable' => false,
    'model' => null,
    'models' => [],
])

@php
    $open = $open !== null && (array_key_exists($open, $files) || $open === '') ? $open : (array_key_first($files) ?? '');
    $lineCap = $lines === false ? null : max(5, min(200, (int) $lines));
    $editModels = ! $editable ? [] : ($models ?: (filled($model) ? [$open => $model] : []));
    // The tree: a folder is an array (name/ => children), a file its path.
    $nodes = [];
    $dirs = [];
    foreach (array_keys($files) as $path) {
        $parts = explode('/', $path);
        $node = &$nodes;
        foreach (array_slice($parts, 0, -1) as $i => $dir) {
            $dirs[implode('/', array_slice($parts, 0, $i + 1))] = true;
            $node[$dir.'/'] ??= [];
            $node = &$node[$dir.'/'];
        }
        $node[end($parts)] = $path;
        unset($node);
    }
    $sort = function (array $nodes): array {
        uksort($nodes, function ($a, $b) use ($nodes) {
            $dirA = is_array($nodes[$a]);
            $dirB = is_array($nodes[$b]);

            return $dirA !== $dirB ? ($dirA ? -1 : 1) : strnatcasecmp(rtrim($a, '/'), rtrim($b, '/'));
        });

        return $nodes;
    };
    // Every folder ('' is the root) with its entries, for FolderView.
    $listings = [];
    $walk = function (array $nodes, string $at) use (&$walk, &$listings, $sort) {
        $listings[$at] = $sort($nodes);
        foreach ($nodes as $name => $node) {
            if (is_array($node)) {
                $walk($node, ltrim($at.'/'.rtrim($name, '/'), '/'));
            }
        }
    };
    $walk($nodes, '');
    $icons = collect(array_keys($files))->mapWithKeys(fn ($path) => [$path => \App\Support\FileIcons::url(basename($path))])->all();
@endphp

<div {{ $attributes->class(['ui-files'])->merge($lineCap ? ['data-capped' => '', 'style' => "--ui-files-lines: {$lineCap};"] : []) }}
    x-data="uiFiles({ dirs: @js(array_keys($dirs)), open: @js($open), root: @js($root), icons: @js($icons), lines: @js($lineCap) })"
    @if ($lineCap) x-bind:style="linesStyle" x-on:ui-files-lines.window="followLines($event.detail)" @endif
    x-on:keydown.escape.window="menu.open = false" x-on:click.window="menu.open = false" x-on:scroll.window.capture="menu.open = false">
    <div class="ui-files-grid" @unless ($tree) data-single @endunless>
        @if ($tree)
        {{-- TreePane --}}
        <div class="ui-files-pane">
            <div class="ui-files-band">
                <img src="{{ \App\Support\FileIcons::url($root, true, true) }}" alt="" aria-hidden="true" draggable="false" class="ui-files-icon" />
                <span class="ui-files-band-name" title="{{ $root }}">{{ $root }}</span>
                <span class="ui-files-meta ml-auto">{{ count($files) }} {{ Str::plural('file', count($files)) }}</span>
            </div>
            <div class="ui-files-tree" x-on:contextmenu="menuFor($event)">
                <nav aria-label="Files">
                    @include('components.ui.files.tree', ['nodes' => $sort($nodes), 'parent' => '', 'depth' => 0, 'sort' => $sort])
                </nav>
            </div>
        </div>
        @endif

        <div class="ui-files-main">
            {{-- FileTabs: only with open files, and only with the tree (one file needs no tabs). --}}
            @if ($tree)
            <div class="ui-files-tabs" role="tablist" aria-label="Open files" x-show="tabs.length" x-cloak>
                <template x-for="tab in tabs" :key="tab">
                    <div class="ui-files-tab group" :data-active="tab === active ? '' : null" x-on:contextmenu="openMenu($event, tab)">
                        <button type="button" role="tab" class="ui-files-tab-open" :aria-selected="tab === active" :title="tab" x-on:click="choose(tab)">
                            <img :src="icons[tab]" alt="" aria-hidden="true" draggable="false" class="ui-files-icon" />
                            <span class="ui-files-tab-name" x-text="tab.split('/').pop()"></span>
                        </button>
                        <button type="button" class="ui-files-tab-close" :aria-label="'Close ' + tab.split('/').pop()" x-on:click="close(tab)">
                            <x-reicon name="x" variant="duotone" class="size-3" />
                        </button>
                    </div>
                </template>
            </div>
            @endif

            {{-- FileView of each file; FolderView of each folder. --}}
            <div class="ui-files-body">
                @foreach ($files as $path => $content)
                    @include('components.ui.files.view', ['path' => $path, 'content' => $content, 'inFolder' => false, 'actions' => $fileActions[$path] ?? [], 'label' => $tree ? null : rtrim($root, '/').'/'.$path])
                @endforeach
                @if ($tree)
                    @foreach ($listings as $at => $entries)
                        @include('components.ui.files.folder', ['at' => $at, 'entries' => $entries, 'files' => $files])
                    @endforeach
                @endif
            </div>
        </div>
    </div>

    {{-- The right-click menu (TreePane): Open for a file, Copy path. --}}
    <div class="ui-floating ui-menu-panel" role="menu" x-show="menu.open" x-cloak :style="`left: ${menu.x}px; top: ${menu.y}px`" x-on:click.stop>
        <button type="button" role="menuitem" class="ui-menu-item listbox-option justify-start!" x-show="! isDir(menu.target)" x-on:click="choose(menu.target); menu.open = false">Open</button>
        <button type="button" role="menuitem" class="ui-menu-item listbox-option justify-start!" x-on:click="copyPath(menu.target)">Copy path</button>
    </div>
</div>
