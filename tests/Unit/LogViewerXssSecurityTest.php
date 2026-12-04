<?php

describe('Log Viewer XSS Prevention', function () {
    it('uses text nodes for search highlighting instead of injected html', function () {
        $deploymentView = file_get_contents(__DIR__.'/../../resources/views/livewire/project/application/deployment/show.blade.php');

        expect($deploymentView)
            ->toContain('document.createTextNode')
            ->toContain('mark.textContent')
            ->not->toContain('innerHTML')
            ->not->toContain('x-html');
    });

    it('builds log rows with text nodes only', function () {
        $viewerView = file_get_contents(__DIR__.'/../../resources/views/components/ui/logs.blade.php');
        $runtimeView = file_get_contents(__DIR__.'/../../resources/views/livewire/project/shared/get-logs.blade.php');
        $runtimeScript = file_get_contents(__DIR__.'/../../resources/js/runtime-logs.js');
        $formatScript = file_get_contents(__DIR__.'/../../resources/js/log-format.js');

        foreach ([$viewerView, $runtimeView] as $view) {
            expect($view)
                ->not->toContain('innerHTML')
                ->not->toContain('x-html');
        }

        expect($formatScript)
            ->toContain('doc.createTextNode')
            ->toContain('mark.textContent');

        foreach ([$runtimeScript, $formatScript] as $script) {
            expect($script)
                ->not->toContain('innerHTML')
                ->not->toContain('insertAdjacentHTML');
        }
    });
});
