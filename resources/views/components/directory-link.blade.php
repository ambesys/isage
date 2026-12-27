@props(['to'])
{{-- A link to a list, or only its text while staff keep that list closed. --}}
@if (page_exists($to))<a href="{{ url($to) }}" {{ $attributes->merge(['class' => 'text-brand underline']) }}>{{ $slot }}</a>@else{{ $slot }}@endif
