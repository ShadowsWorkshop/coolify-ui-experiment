{{-- A titled group of rows in a form; sections after the first have a divider. `info`: help text in an info icon next
     to the title, as x-ui.section (instead of a description under it). docs/ui/forms.md#form --}}
@props(['title' => null, 'description' => null, 'info' => null])

<section {{ $attributes->class(['ui-form-section']) }}>
    @if ($title || $description)
        <header class="ui-form-section-head">
            @if ($title)
                <h3 class="ui-form-section-title flex items-center gap-x-2">{{ $title }}@if (filled($info))<x-ui.tooltip :label="'About '.$title" align="start"><x-slot:content>{{ $info }}</x-slot:content></x-ui.tooltip>@endif</h3>
            @endif
            @if ($description)
                <p class="ui-form-section-description">{{ $description }}</p>
            @endif
        </header>
    @endif
    {{ $slot }}
</section>
