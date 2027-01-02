{{-- The left side of a search page: kinds of lists that belong together, then the filters of the search box above (directory-header). Phones open the filters with a button. --}}
@php($kinds = \Modules\Platform\Services\Navigation::lists($lists))
<div class="min-w-0 space-y-4">
    @if (count($kinds) > 1)
        <nav aria-label="Lists" class="card p-2">
            <ul class="flex gap-1 overflow-x-auto text-sm lg:block lg:space-y-0.5">
                @foreach ($kinds as $href => $label)
                    @php($here = request()->is(ltrim($href, '/')))
                    <li class="shrink-0"><a href="{{ url($href) }}" @class(['block whitespace-nowrap rounded-md px-3 py-1.5', $here ? 'bg-brand font-semibold text-white' : 'hover:bg-paper-alt']) @if ($here) aria-current="page" @endif>{{ $label }}</a></li>
                @endforeach
            </ul>
        </nav>
    @endif
    @if ($options || $chosen)
        <section class="card space-y-3 p-4" aria-label="Filters">
            @php($used = count(array_intersect_key($chosen, $options)))
            <input type="checkbox" id="d-more" class="peer sr-only lg:hidden" @checked($used)>
            <label for="d-more" class="btn-secondary w-full cursor-pointer peer-focus-visible:outline-3 peer-focus-visible:outline-brand lg:hidden">Filters{{ $used ? " ({$used})" : '' }}</label>
            <div class="hidden gap-3 peer-checked:grid sm:grid-cols-2 lg:grid lg:grid-cols-1">
                @foreach ($options as $key => $option)
                    <div class="min-w-0">
                        <label for="d-{{ $key }}" class="block text-sm font-medium">{{ $option['label'] }}</label>
                        <select id="d-{{ $key }}" name="{{ $key }}" form="d-form" class="mt-1 block w-full rounded-md border border-line bg-paper px-3 py-2 text-sm">
                            <option value="">{{ $option['any'] }}</option>
                            @foreach ($option['values'] as $value => $label)
                                <option value="{{ $value }}" @selected(($chosen[$key] ?? null) === (string) $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                @endforeach
                @if ($options)<button type="submit" form="d-form" class="btn-primary w-full sm:col-span-2 lg:col-span-1">Show results</button>@endif
            </div>
            @if ($chosen)<p class="text-center text-sm"><a href="{{ $address }}" class="text-brand underline">Clear all filters</a></p>@endif
        </section>
    @endif
</div>
