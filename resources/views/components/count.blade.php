{{-- How many entries a list has, next to its title. --}}
@props(['number', 'noun', 'found' => false])
<span role="status" {{ $attributes->merge(['class' => 'inline-block rounded-full border border-line bg-paper px-3 py-1 align-middle font-sans text-sm font-medium text-ink-muted']) }}>{{ number_format($number) }} {{ Str::plural($noun, $number) }}{{ $found ? ' found' : '' }}</span>
