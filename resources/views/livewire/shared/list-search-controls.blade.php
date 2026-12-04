<div class="mb-4 flex items-center justify-end gap-2">
    <x-table.search pill :placeholder="$placeholder" x-model.debounce.150ms="search" />
    <x-canvas-view-toggle />
</div>
