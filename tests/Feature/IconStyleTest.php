<?php

it('renders the outline and the duotone glyph so the icon style can pick one', function () {
    $html = Blade::render('<x-ui.icon name="servers" />');

    expect($html)
        ->toContain('<g class="icon-outline">')
        ->toContain('<g class="icon-duotone" display="none">')
        ->toContain('opacity="0.5"');
});

it('keeps icons at 14px and smaller outline', function () {
    expect(Blade::render('<x-ui.icon name="servers" :size="14" />'))->not->toContain('icon-duotone');
    expect(Blade::render('<x-reicon name="servers" class="size-3.5" />'))->not->toContain('icon-duotone');
});

it('keeps icons with no duotone glyph outline', function () {
    expect(Blade::render('<x-reicon name="chevron-down" />'))
        ->not->toContain('icon-duotone')
        ->toContain('points="5 9 12 16 19 9"');
});

it('renders one style when the variant is fixed', function () {
    $duotone = Blade::render('<x-reicon name="settings" variant="duotone" />');
    $outline = Blade::render('<x-reicon name="settings" variant="outline" />');

    expect($duotone)->toContain('opacity="0.5"')->not->toContain('icon-outline');
    expect($outline)->not->toContain('icon-duotone')->not->toContain('icon-outline');
});

it('has a duotone glyph only for x-reicon names', function () {
    preg_match_all("/^\s*'([a-z0-9-]+)' =>/m", file_get_contents(resource_path('views/components/reicon.blade.php')), $names);

    expect(array_diff(array_keys(require resource_path('icons/duotone.php')), $names[1]))->toBe([]);
});

it('offers the icon style on the appearance page and applies it before paint', function () {
    expect(Blade::render('<x-theme-controls />'))
        ->toContain('<h2>Icons</h2>')
        ->toContain("setIconStyle('outline')")
        ->toContain("setIconStyle('duotone')");

    expect(file_get_contents(resource_path('views/layouts/base.blade.php')))
        ->toContain('root.dataset.iconStyle = window.storedIconStyle();');
});
