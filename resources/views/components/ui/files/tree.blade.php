{{-- One level of the FileTree of x-ui.files: folders first, then files, A–Z. A file's icon lines up under its folder's
     (the empty box is the chevron's place). --}}
<ul class="ui-files-level">
    @foreach ($nodes as $name => $node)
        @php
            $label = rtrim($name, '/');
            $path = ltrim($parent.'/'.$label, '/');
            $indent = ($depth * 12 + 8).'px';
        @endphp
        <li>
            @if (is_array($node))
                <button type="button" class="ui-files-row group" data-path="{{ $path }}" data-dir style="padding-left: {{ $indent }}"
                    :aria-expanded="isOpen(@js($path))" :data-active="selected === @js($path) ? '' : null"
                    x-on:click="toggle(@js($path))" x-on:keydown="key($event, @js($path))">
                    <x-reicon name="chevron-down" class="ui-files-chevron" ::class="isOpen({{ \Illuminate\Support\Js::from($path) }}) ? '' : '-rotate-90'" />
                    <img src="{{ \App\Support\FileIcons::url($label, true) }}" alt="" aria-hidden="true" draggable="false" class="ui-files-icon" x-show="! isOpen(@js($path))" />
                    <img src="{{ \App\Support\FileIcons::url($label, true, true) }}" alt="" aria-hidden="true" draggable="false" class="ui-files-icon" x-show="isOpen(@js($path))" x-cloak />
                    <span class="ui-files-row-name">{{ $label }}</span>
                </button>
                <div x-show="isOpen(@js($path))" x-collapse.duration.180ms x-cloak>
                    @include('components.ui.files.tree', ['nodes' => $sort($node), 'parent' => $path, 'depth' => $depth + 1, 'sort' => $sort])
                </div>
            @else
                <button type="button" class="ui-files-row" data-path="{{ $node }}" style="padding-left: {{ $indent }}"
                    :aria-current="selected === @js($node) ? 'page' : null" :data-active="selected === @js($node) ? '' : null"
                    x-on:click="choose(@js($node))">
                    <span class="ui-files-chevron-space" aria-hidden="true"></span>
                    <img src="{{ \App\Support\FileIcons::url($label) }}" alt="" aria-hidden="true" draggable="false" class="ui-files-icon" />
                    <span class="ui-files-row-name">{{ $label }}</span>
                </button>
            @endif
        </li>
    @endforeach
</ul>
