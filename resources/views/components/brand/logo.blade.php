@props(['variant' => 'light', 'size' => 'md'])
@php
    $dark = $variant === 'dark'; // on the brand colour
    $darkUrl = $dark ? settings()->assetUrl('logo_dark') : null;
    $logoUrl = $darkUrl ?? settings()->assetUrl('logo_light');
    $plate = $dark && ! $darkUrl ? ' rounded bg-paper p-1' : ''; // a logo made for light pages
    $name = brand('name');
    $short = (string) brand('short_name');
    // Monogram: first two letters of the short name (placeholder until a logo is uploaded).
    $initials = mb_strtoupper(mb_substr(preg_replace('/[^\p{L}\p{N}]/u', '', $short), 0, 2));
    $box = $size === 'sm' ? 'h-7 w-7 text-xs' : 'h-9 w-9 text-sm';
@endphp
@if ($logoUrl)
    <img src="{{ $logoUrl }}" alt="{{ $name }}" {{ $attributes->merge(['class' => ($size === 'sm' ? 'h-7 w-auto' : 'h-9 w-auto').$plate]) }}>
@else
    <span {{ $attributes->merge(['class' => 'inline-flex items-center gap-2']) }}>
        <span aria-hidden="true" class="{{ $box }} inline-flex items-center justify-center rounded-md font-serif font-bold {{ $dark ? 'bg-paper-alt text-brand' : 'bg-brand text-white' }}">{{ $initials }}</span>
        <span class="font-serif text-lg font-semibold leading-tight {{ $dark ? 'text-white' : 'text-ink' }}">{{ $name }}</span>
    </span>
@endif
