{{--
    Diff (docs/ui/data.md#diff): the web library's DiffView. A unified patch (git diff) as one frame per file: a header
    band (collapse chevron, file icon, path or old → new, status tag, +N −M, copy path), then its hunks, unified or
    split (the Segmented above). Line numbers on both sides, syntax colors per line (App\Support\CodeHighlight), changed
    words marked in paired lines, long lines wrap. Files over `large-lines` wait for a "Load diff" click. A file
    without hunks says why (binary, mode change, rename, empty, no changes). Parsing: App\Support\DiffPatch.
    <x-ui.diff :patch="$patch" />
--}}
@props([
    'patch' => '',
    // unified | split: the first layout.
    'view' => 'unified',
    // The summary (files, +, −) and the Unified / Split switch above the files.
    'controls' => true,
    // Files with more diff lines wait for "Load diff".
    'largeLines' => 400,
])

@php
    $files = \App\Support\DiffPatch::parse((string) $patch);
    $add = array_sum(array_column($files, 'additions'));
    $del = array_sum(array_column($files, 'deletions'));
    $tones = ['added' => 'success', 'deleted' => 'error', 'renamed' => 'info', 'copied' => 'info', 'modified' => 'neutral'];
    $signs = ['context' => ' ', 'add' => '+', 'del' => '-'];
@endphp

<div {{ $attributes->class(['ui-diff']) }} x-data="{ view: @js($view === 'split' ? 'split' : 'unified') }">
    @if ($controls && $files !== [])
        <div class="ui-diff-controls">
            <span class="ui-diff-summary">{{ count($files) }} {{ count($files) === 1 ? 'file' : 'files' }} changed</span>
            <span class="ui-diff-plus">+{{ $add }}</span>
            <span class="ui-diff-minus">−{{ $del }}</span>
            <x-ui.segmented class="ml-auto" aria-label="Diff layout" x-model="view" :value="$view === 'split' ? 'split' : 'unified'"
                :options="[['value' => 'unified', 'label' => 'Unified'], ['value' => 'split', 'label' => 'Split']]" />
        </div>
    @endif

    @forelse ($files as $file)
        @php
            $lines = \App\Support\DiffPatch::lineCount($file);
            $large = $lines > $largeLines;
            $name = basename($file['path']);
        @endphp
        <section class="ui-diff-file" aria-label="{{ $file['path'] }}" x-data="{ open: true, loaded: false }">
            <div class="ui-diff-head" x-bind:data-open="open ? '' : null" data-open>
                <button type="button" class="ui-diff-toggle" x-bind:aria-expanded="open" aria-expanded="true"
                    x-bind:aria-label="(open ? 'Collapse ' : 'Expand ') + @js($file['path'])" aria-label="Collapse {{ $file['path'] }}"
                    x-on:click="open = ! open">
                    <svg class="ui-diff-chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                        stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 6 6 6-6 6" /></svg>
                </button>
                <img src="{{ \App\Support\FileIcons::url($name) }}" alt="" aria-hidden="true" draggable="false" class="ui-files-icon" />
                <span class="ui-diff-path" title="{{ $file['oldPath'] ? $file['oldPath'].' → '.$file['path'] : $file['path'] }}">@if ($file['oldPath'])<span class="ui-diff-old">{{ $file['oldPath'] }}</span><span class="ui-diff-arrow">→</span>@endif{{ $file['path'] }}</span>
                @if ($file['status'] !== 'modified')
                    <x-ui.badge variant="tag" :tone="$tones[$file['status']]">{{ $file['status'] }}</x-ui.badge>
                @endif
                <span class="ui-diff-stats">
                    <span class="ui-diff-plus">+{{ $file['additions'] }}</span>
                    <span class="ui-diff-minus">−{{ $file['deletions'] }}</span>
                    <x-ui.clipboard :value="$file['path']" label="Copy path" />
                </span>
            </div>

            <div x-show="open">
                @if ($file['hunks'] === [])
                    <p class="ui-diff-note">{{ \App\Support\DiffPatch::note($file) }}</p>
                @else
                    @if ($large)
                        <div class="ui-diff-large" x-show="! loaded">
                            <p class="ui-diff-note-text">Large diff ({{ $lines }} lines) is not shown.</p>
                            <x-ui.button x-on:click="loaded = true">Load diff</x-ui.button>
                        </div>
                        <template x-if="loaded">
                    @endif
                    <div class="ui-diff-code" style="--ui-diff-num: calc({{ \App\Support\DiffPatch::digits($file) }}ch + 1rem)">
                        {{-- Unified: old and new numbers, then the line. --}}
                        <table class="ui-diff-table" x-show="view !== 'split'">
                            <colgroup><col class="ui-diff-numcol" /><col class="ui-diff-numcol" /><col /></colgroup>
                            <tbody>
                                @foreach (\App\Support\DiffPatch::unifiedRows($file) as $row)
                                    @if (isset($row['hunk']))
                                        <tr class="ui-diff-hunk"><td colspan="3">{{ $row['hunk']['header'] }} <span class="ui-diff-section">{{ $row['hunk']['section'] }}</span></td></tr>
                                    @else
                                        <tr>
                                            <td class="ui-diff-num" data-kind="{{ $row['line']['kind'] }}">{{ $row['line']['old'] }}</td>
                                            <td class="ui-diff-num" data-kind="{{ $row['line']['kind'] }}">{{ $row['line']['new'] }}</td>
                                            <td class="ui-diff-line" data-kind="{{ $row['line']['kind'] }}"><span class="ui-diff-sign" aria-hidden="true">{{ $signs[$row['line']['kind']] }}</span>{!! $row['html'] !!}@if ($row['line']['noNewline'])<span class="ui-diff-nonl" title="No newline at end of file">⊘</span>@endif</td>
                                        </tr>
                                    @endif
                                @endforeach
                            </tbody>
                        </table>
                        {{-- Split: removed lines left, added lines right. --}}
                        <table class="ui-diff-table" x-show="view === 'split'" x-cloak>
                            <colgroup><col class="ui-diff-numcol" /><col /><col class="ui-diff-numcol" /><col /></colgroup>
                            <tbody>
                                @foreach (\App\Support\DiffPatch::splitRows($file) as $row)
                                    @if (isset($row['hunk']))
                                        <tr class="ui-diff-hunk"><td colspan="4">{{ $row['hunk']['header'] }} <span class="ui-diff-section">{{ $row['hunk']['section'] }}</span></td></tr>
                                    @else
                                        <tr>
                                            @foreach (['left' => 'old', 'right' => 'new'] as $side => $number)
                                                @if ($row[$side])
                                                    <td class="ui-diff-num" data-kind="{{ $row[$side]['line']['kind'] }}">{{ $row[$side]['line'][$number] }}</td>
                                                    <td class="ui-diff-line" data-kind="{{ $row[$side]['line']['kind'] }}" @if ($side === 'left') data-border @endif><span class="ui-diff-sign" aria-hidden="true">{{ $signs[$row[$side]['line']['kind']] }}</span>{!! $row[$side]['html'] !!}@if ($row[$side]['line']['noNewline'])<span class="ui-diff-nonl" title="No newline at end of file">⊘</span>@endif</td>
                                                @else
                                                    <td colspan="2" class="ui-diff-blank" @if ($side === 'left') data-border @endif></td>
                                                @endif
                                            @endforeach
                                        </tr>
                                    @endif
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @if ($large)
                        </template>
                    @endif
                @endif
            </div>
        </section>
    @empty
        <p class="ui-diff-note">No changes</p>
    @endforelse
</div>
