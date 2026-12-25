@php
    // Values are validated as #RRGGBB on save (Settings::validate); re-checked here defensively.
    $primary = brand('primary_color');
    $accent = brand('accent_color');
    $safe = fn ($c) => preg_match('/^#[0-9A-Fa-f]{6}$/', (string) $c) ? $c : null;
@endphp
@if ($safe($primary) || $safe($accent))
<style>:root{@if($safe($primary))--color-brand:{{ $primary }};@endif @if($safe($accent))--color-accent:{{ $accent }};@endif}</style>
@endif
@if ($favicon = settings()->assetUrl('favicon'))
<link rel="icon" href="{{ $favicon }}">
@endif
