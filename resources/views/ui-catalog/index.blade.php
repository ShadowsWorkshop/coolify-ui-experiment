{{-- Component catalog (local only): every <x-ui.*> component in its states. --}}
<x-layout>
    <x-slot:title>UI components</x-slot>
    <div class="flex flex-col gap-6 lg:gap-(--island-gap)">
        @foreach (['foundations', 'forms', 'overlays', 'data'] as $group)
            @include('ui-catalog.'.$group)
        @endforeach
    </div>
</x-layout>
