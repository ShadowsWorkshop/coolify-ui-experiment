<?php

use Illuminate\Support\Facades\Blade;

it('renders section helper copy as visible text under the title', function () {
    $html = Blade::render(<<<'BLADE'
        <x-application.settings-section title="Primary server" helper="The server and network used by this resource.">
            Content
        </x-application.settings-section>
    BLADE);

    expect($html)
        ->toContain('<h3>Primary server</h3>')
        ->toMatch('/<p class="settings-section-description">\s*The server and network used by this resource\.\s*<\/p>/')
        ->not->toContain('More information about Primary server')
        ->not->toContain('underline-offset-4');
});
