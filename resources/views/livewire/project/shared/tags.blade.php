{{-- One root element outside the @if: Livewire takes the first tag as the root, and an @if adds a comment first. --}}
<div @class(['sm:col-span-2 lg:col-span-2' => $field])>
@if ($field)
    {{-- The Tags field of the application General page. --}}
    <x-ui.field label="Tags" for="resource-tags" error-key="names"
        helper="Group resources with team tags, for example production or customer-a. Enter adds a tag; a new name makes a team tag.">
        <x-ui.tag-input id="resource-tags" wire:model.live="names" :value="$names" aria-label="Tags" placeholder="Add a tag"
            :suggest="collect($tags)->map(fn ($tag) => ['value' => $tag->name])->values()->all()"
            :invalid="$errors->has('names') || $errors->has('names.*')" :disabled="! auth()->user()?->can('update', $resource)" />
        @foreach ($errors->get('names.*') as $messages)
            <p class="text-[12px] text-error">{{ $messages[0] }}</p>
        @endforeach
    </x-ui.field>
@else
<div class="flex flex-col gap-6">
    <x-application.settings-section id="tag-assignment-section" title="Tags"
        helper="Organize this resource with reusable team tags. Separate multiple tag names with spaces.">
        @can('update', $resource)
            <form wire:submit="submit"
                class="grid gap-4 md:grid-cols-[minmax(0,1fr)_auto] md:items-end">
                <x-forms.input id="newTags" label="Tag names"
                    helper="Existing tags are assigned automatically. New names create team tags."
                    placeholder="production api customer-a" />
                <x-forms.button type="submit"
                    class="button-highlighted">
                    <x-reicon name="plus" class="size-3.5" />
                    Add tags
                </x-forms.button>
            </form>
        @else
            <x-callout type="danger" title="Insufficient permissions">
                You do not have permission to manage tags for this resource.
            </x-callout>
        @endcan
    </x-application.settings-section>

    <x-application.settings-section id="assigned-tags-section" title="Assigned tags"
        helper="Tags currently attached to this resource." flush>
        @forelse (data_get($this->resource, 'tags', []) as $tag)
            <div wire:key="assigned-tag-{{ $tag->id }}"
                class="flex min-h-12 items-center gap-3 border-b border-neutral-200 px-4 py-2.5 last:border-b-0 dark:border-white/[0.07]">
                <div
                    class="flex size-8 shrink-0 items-center justify-center rounded-lg bg-neutral-100 text-neutral-500 ring-1 ring-neutral-200 dark:bg-white/[0.025] dark:text-fg-dim dark:ring-white/[0.07]">
                    <x-reicon name="tags" class="size-4" />
                </div>
                <span class="min-w-0 flex-1 truncate text-sm font-medium text-black dark:text-fg">
                    {{ $tag->name }}
                </span>
                @can('update', $resource)
                    <x-forms.button isError wire:click="deleteTag('{{ $tag->id }}')" class="h-7!">
                        Remove
                    </x-forms.button>
                @endcan
            </div>
        @empty
            <x-empty size="sm" title="No tags assigned"
                description="Add a tag above or select one from your team's available tags."
                icon-name="tags" />
        @endforelse
    </x-application.settings-section>

    @can('update', $resource)
        @if (count($filteredTags) > 0)
            <x-application.settings-section id="available-tags-section" title="Available tags"
                helper="Assign an existing team tag with one click.">
                <div class="flex flex-wrap gap-2">
                    @foreach ($filteredTags as $tag)
                        <x-forms.button wire:key="available-tag-{{ $tag->id }}"
                            wire:click="addTag('{{ $tag->id }}')">
                            <x-reicon name="plus" class="size-3.5 text-coollabs dark:text-brand-light" />
                            {{ $tag->name }}
                        </x-forms.button>
                    @endforeach
                </div>
            </x-application.settings-section>
        @endif
    @endcan
</div>
@endif
</div>
