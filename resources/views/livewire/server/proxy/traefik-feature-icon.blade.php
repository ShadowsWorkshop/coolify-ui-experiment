{{-- The mark of a Traefik feature: the logo of the product when there is one (public/svgs), else its icon. A logo that
     is a tile of its own (the resource logos, Hetzner: a background with rounded corners) fills the tile (.is-tile). --}}
@php $ownTile = $logo && (str_starts_with($logo, 'resources/') || $logo === 'hetzner'); @endphp
@if ($logo)
    @if (is_file(public_path('svgs/'.$logo.'-dark.svg')))
        <img src="{{ asset('svgs/'.$logo.'.svg') }}" alt="" @class(['dark:hidden', 'is-tile' => $ownTile]) /><img src="{{ asset('svgs/'.$logo.'-dark.svg') }}" alt="" @class(['hidden dark:block', 'is-tile' => $ownTile]) />
    @else
        <img src="{{ asset('svgs/'.$logo.'.svg') }}" alt="" @class(['is-tile' => $ownTile]) />
    @endif
@else
    <x-reicon :name="$icon" :variant="$variant ?? 'duotone'" />
@endif
