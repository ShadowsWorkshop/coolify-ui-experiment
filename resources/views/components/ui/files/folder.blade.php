{{-- FolderView of x-ui.files: the folder's files in the shared table (a click opens one), then its README. --}}
@php
    $readme = collect($entries)->first(fn ($node, $name) => ! is_array($node) && preg_match('/^readme(\.md|\.txt)?$/i', $name));
@endphp
<div class="ui-files-folder" x-show="folder === @js($at)" x-cloak data-folder="{{ $at }}">
    <x-ui.table label="{{ $at === '' ? 'Files' : $at }}" columns="minmax(12rem,1fr) 7rem 7rem">
        <x-slot:head>
            <x-ui.table.th>Name</x-ui.table.th>
            <x-ui.table.th>Lines</x-ui.table.th>
            <x-ui.table.th>Size</x-ui.table.th>
        </x-slot:head>
        @foreach ($entries as $name => $node)
            @php
                $label = rtrim($name, '/');
                $path = ltrim($at.'/'.$label, '/');
                $isDir = is_array($node);
                $content = $isDir ? null : ($files[$node] ?? '');
            @endphp
            <x-ui.table.row wire:key="ui-files-{{ md5($path) }}" x-on:contextmenu="openMenu($event, {{ \Illuminate\Support\Js::from($path) }})">
                <x-ui.table.cell class="flex min-w-0 items-center gap-2">
                    <img src="{{ \App\Support\FileIcons::url($label, $isDir) }}" alt="" aria-hidden="true" draggable="false" class="ui-files-icon" />
                    <button type="button" class="truncate text-left text-[13px] text-neutral-950 hover:underline dark:text-fg" x-on:click="{{ $isDir ? 'toggle' : 'choose' }}(@js($path))">{{ $label }}</button>
                </x-ui.table.cell>
                <x-ui.table.cell label="Lines" class="text-[12px] text-neutral-500 tabular-nums dark:text-fg-dim">{{ $isDir ? '—' : count(preg_split('/\r?\n/', preg_replace('/\n$/', '', $content))) }}</x-ui.table.cell>
                <x-ui.table.cell label="Size" class="text-[12px] text-neutral-500 tabular-nums dark:text-fg-dim">{{ $isDir ? '—' : formatBytes(strlen($content)) }}</x-ui.table.cell>
            </x-ui.table.row>
        @endforeach
    </x-ui.table>
    @if ($readme)
        <div class="mt-3">@include('components.ui.files.view', ['path' => $readme, 'content' => $files[$readme], 'inFolder' => true])</div>
    @endif
</div>
