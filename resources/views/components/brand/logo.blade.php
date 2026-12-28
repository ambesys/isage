@props(['variant' => 'light', 'size' => 'md'])
@php
    // The symbol, with the platform name beside it as normal text.
    $dark = $variant === 'dark'; // on the brand colour
    $darkUrl = $dark ? settings()->assetUrl('logo_dark') : null;
    $plate = $dark && ! $darkUrl ? ' rounded bg-paper p-1' : ''; // a logo made for light pages
@endphp
<span {{ $attributes->merge(['class' => 'inline-flex items-center gap-2 sm:gap-2.5']) }}>
    <img src="{{ $darkUrl ?? settings()->assetUrl('logo_light') }}" alt="" class="{{ $size === 'sm' ? 'h-8' : 'h-9 sm:h-11' }} w-auto max-w-40{{ $plate }}">
    <span class="font-serif {{ $size === 'sm' ? 'text-xl' : 'text-2xl sm:text-3xl' }} font-semibold leading-none {{ $dark ? 'text-white' : 'text-ink' }}">{{ brand('name') }}</span>
</span>
