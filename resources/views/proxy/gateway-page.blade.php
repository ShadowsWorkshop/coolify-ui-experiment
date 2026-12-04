@component('proxy.layout', ['title' => $title])
    <p class="status">{{ $status }}</p>
    <h1>{{ $heading }}</h1>
    <p><span id="host">This site</span> {{ $text }}</p>
@endcomponent
