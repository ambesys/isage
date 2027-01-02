{{-- How many entries a list has, next to its title. "listed": not everybody is on the list, so the number is not the total. --}}
@props(['number', 'noun', 'found' => false, 'listed' => false])
<span role="status" {{ $attributes->merge(['class' => 'inline-block rounded-full border border-line bg-paper px-3 py-1 align-middle font-sans text-sm font-medium text-ink-muted']) }}>{{ number_format($number) }} {{ $listed && ! $found ? 'listed' : Str::plural($noun, $number).($found ? ' found' : '') }}</span>
