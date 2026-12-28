<form action="{{ $address }}" method="get" role="search" aria-label="{{ $title }}" class="card grid grid-cols-2 items-end gap-4 {{ [1 => 'lg:grid-cols-[2fr_1fr_auto]', 2 => 'lg:grid-cols-[2fr_repeat(2,1fr)_auto]', 3 => 'lg:grid-cols-[2fr_repeat(3,1fr)_auto]', 4 => 'lg:grid-cols-[2fr_repeat(4,1fr)_auto]', 5 => 'lg:grid-cols-3 xl:grid-cols-[2fr_repeat(5,1fr)_auto]'][count($options)] }}">
    <div class="col-span-2 min-w-0 lg:col-span-1">
        <label for="d-q" class="block text-sm font-medium">{{ $textLabel ?? 'Name or keyword' }}</label>
        <input id="d-q" name="q" type="search" maxlength="200" value="{{ $chosen['q'] ?? '' }}" class="mt-1 block w-full rounded-md border border-line bg-paper px-3 py-2 text-sm">
    </div>
    @foreach ($options as $key => $option)
        <div @class(['min-w-0', 'col-span-2 lg:col-span-1' => $loop->last && $loop->odd])>
            <label for="d-{{ $key }}" class="block text-sm font-medium">{{ $option['label'] }}</label>
            <select id="d-{{ $key }}" name="{{ $key }}" class="mt-1 block w-full rounded-md border border-line bg-paper px-3 py-2 text-sm">
                <option value="">{{ $option['any'] }}</option>
                @foreach ($option['values'] as $value => $label)
                    <option value="{{ $value }}" @selected(($chosen[$key] ?? null) === (string) $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
    @endforeach
    <button type="submit" class="btn-primary col-span-2 lg:col-span-1">Search</button>
</form>

<div class="flex flex-wrap items-baseline justify-between gap-2 text-sm text-ink-muted">
    <p role="status">{{ number_format($results->total()) }} {{ Str::plural($noun, $results->total()) }}{{ $where ?? '' }}{{ ($filtered ?? $chosen) ? ' found' : '' }}</p>
    @if ($chosen)<a href="{{ $address }}" class="text-brand underline">Clear all filters</a>@endif
</div>

@if ($results->isEmpty() && ! ($elsewhere ?? false))
    <div class="card py-12 text-center">
        <h2 class="text-xl font-semibold">{{ $chosen ? $nobody : ($start ?? 'Nothing is listed here yet') }}</h2>
        <p class="mt-2 text-ink-muted">
            @if ($results->currentPage() > 1)
                This page is empty. <a href="{{ $results->url(1) }}" class="text-brand underline">Go to the first page</a>.
            @elseif ($chosen)
                Check the spelling, or use fewer filters.
            @else
                {{ $empty }}
            @endif
        </p>
    </div>
@endif
