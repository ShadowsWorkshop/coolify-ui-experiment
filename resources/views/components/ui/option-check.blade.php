{{--
    The checkbox of a multi-select option (x-ui.select multiple, filters, column menus), at the right end of the row.
    It shows checked when its option has aria-selected="true" or aria-checked="true"; one-choice lists use a check mark.
    <button class="listbox-option" role="option" aria-selected="true">Label <x-ui.option-check /></button>
--}}
<span {{ $attributes->class(['ui-option-check']) }} aria-hidden="true">
    <svg viewBox="0 0 12 12" fill="none">
        <path d="m2.25 6.15 2.35 2.3 5.15-5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" />
    </svg>
</span>
