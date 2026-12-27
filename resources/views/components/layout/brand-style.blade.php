@php
    // Values are validated as #RRGGBB on save (Settings::validate); re-checked here defensively.
    $colours = array_filter(
        ['brand' => brand('primary_color'), 'secondary' => brand('secondary_color'), 'accent' => brand('accent_color')],
        fn ($c) => preg_match('/^#[0-9A-Fa-f]{6}$/', (string) $c),
    );
@endphp
@if ($colours)
<style>:root{@foreach ($colours as $token => $colour)--color-{{ $token }}:{{ $colour }};@endforeach}</style>
@endif
@if ($favicon = settings()->assetUrl('favicon'))
<link rel="icon" href="{{ $favicon }}">
@endif
@if ($touchIcon = settings()->assetUrl('mark'))
<link rel="apple-touch-icon" href="{{ $touchIcon }}">
@endif
