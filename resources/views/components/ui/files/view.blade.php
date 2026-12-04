{{-- FileView of x-ui.files: a frame with a header band (icon, name, lines · size, Copy file), then CodeLines: the code
     with a line-number gutter that stays put while the code scrolls sideways, indent guides (one per 2 spaces) and
     syntax colors (yaml, env, caddyfile: App\Support\CodeHighlight). The editable file has a transparent textarea exactly
     over the lines: uiFiles colors its text in the browser (resources/js/ui/code-highlight.js), and wire:ignore keeps
     Livewire from drawing the saved text over what is typed. --}}
@php
    $editModel = $inFolder ? null : (($editModels ?? [])[$path] ?? null);
    $editing = $editModel !== null;
    $code = preg_replace('/\n$/', '', $content);
    $lineCount = count(preg_split('/\r?\n/', $code));
    // The editor shows the last empty line too: the caret can be there.
    $lines = preg_split($editing ? '/\r\n|\r|\n/' : '/\r?\n/', $editing ? $content : $code);
    $language = \App\Support\CodeHighlight::languageFor($path);
    $colored = \App\Support\CodeHighlight::lines($lines, $language);
    // Indent level (2 spaces) per line; a blank line takes the smaller level of its neighbours.
    $own = array_map(fn ($line) => trim($line) === '' ? -1 : intdiv(strlen($line) - strlen(ltrim($line, ' ')), 2), $lines);
    $levels = [];
    $prev = 0;
    foreach ($own as $i => $level) {
        $levels[$i] = $level >= 0 ? ($prev = $level) : $prev;
    }
    $next = 0;
    for ($i = count($own) - 1; $i >= 0; $i--) {
        if ($own[$i] >= 0) {
            $next = $own[$i];
        } else {
            $levels[$i] = min($levels[$i], $next);
        }
    }
@endphp
<div class="ui-files-view" @unless ($inFolder) x-show="active === @js($path)" @if ($path !== $open) x-cloak @endif @endunless data-file="{{ $path }}">
    <div class="ui-files-band">
        <img src="{{ \App\Support\FileIcons::url(basename($path)) }}" alt="" aria-hidden="true" draggable="false" class="ui-files-icon" />
        @if (filled($label ?? null))
            {{-- One file without the tree: the full path (it shortens with an ellipsis when it is too long). --}}
            <span class="ui-files-band-name min-w-0" title="{{ $label }}">{{ $label }}</span>
        @else
            <span class="ui-files-band-name max-w-[50%] shrink-0" title="{{ $path }}">{{ basename($path) }}</span>
        @endif
        <span class="ui-files-meta max-sm:hidden" @if ($editing) wire:ignore x-text="editMeta[@js($path)]" @endif>{{ $lineCount }} {{ Str::plural('line', $lineCount) }} · {{ formatBytes(strlen($content)) }}</span>
        @if (is_string($actions ?? null))
            <x-ui.badge variant="tag" tone="accent" class="ui-files-badge" title="{{ $actions }}" data-file-badge><span class="truncate">{{ $actions }}</span></x-ui.badge>
        @endif
        <span class="ml-auto flex shrink-0 items-center gap-1">
            @if (($lineCap ?? null) && ! $inFolder)
                <label class="ui-files-limit" title="Lines to show at once (5 to 200)">
                    <x-ui.input type="number" :stepper="false" prefix="Lines" class="ui-files-limit-input" :value="$lineCap" min="5" max="200" step="1" inputmode="numeric"
                        aria-label="Lines to show at once (5 to 200)" data-files-lines x-bind:value="lineCap" x-on:input="typeLines($event.target.value)"
                        x-on:change="$event.target.value = commitLines($event.target.value)" x-on:keydown.enter.stop.prevent="$event.target.blur()" />
                </label>
            @endif
            @unless (is_string($actions ?? null))
                @foreach ($actions ?? [] as $action)
                    <x-ui.button variant="ghost" square size="sm" :danger="$action['danger'] ?? false" :label="$action['label']" :tooltip="$action['label']"
                        x-on:click="$dispatch('ui-files-action', { action: {{ \Illuminate\Support\Js::from($action['key']) }}, path: {{ \Illuminate\Support\Js::from($path) }} })" data-file-action="{{ $action['key'] }}">
                        <x-reicon :name="$action['icon']" variant="duotone" class="size-3.5" />
                    </x-ui.button>
                @endforeach
            @endunless
            <x-ui.clipboard :value="$content" :resolve="$editing ? '$wire.'.$editModel : null" label="Copy file" icon-variant="duotone" />
        </span>
    </div>
    <div class="ui-files-scroll" @if ($editing) wire:ignore @endif>
        <pre class="ui-files-code"><span class="ui-files-gutter" aria-hidden="true">@foreach ($lines as $i => $line)<span>{{ $i + 1 }}</span>@endforeach</span>@if ($editing)<span class="ui-files-edit">@endif<code>@foreach ($lines as $i => $line)<span class="ui-files-line">@if ($levels[$i] > 0)<span class="ui-files-guide" style="width: {{ $levels[$i] * 2 }}ch" aria-hidden="true"></span>@endif{!! $line === '' ? '&nbsp;' : $colored[$i] !!}</span>@endforeach</code>@if ($editing)<textarea class="ui-files-input" wire:model="{{ $editModel }}" aria-label="Edit {{ $label ?? $path }}" wrap="off" spellcheck="false" autocomplete="off" autocapitalize="off" autocorrect="off" data-files-editor x-effect="showCode($el, $wire.{{ $editModel }}, {{ \Illuminate\Support\Js::from($language) }}, {{ \Illuminate\Support\Js::from($path) }})" x-on:input="$nextTick(() => revealCaret($el))" x-on:keydown="editorKey($event)" x-on:keyup="revealCaret($el)" x-on:selectionchange.document="document.activeElement === $el && revealCaret($el)" x-on:scroll="$el.scrollTop = 0; $el.scrollLeft = 0"></textarea></span>@endif</pre>
    </div>
</div>
