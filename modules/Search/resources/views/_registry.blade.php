<section aria-labelledby="registry" class="space-y-4">
    <header>
        <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
        <h2 id="registry" class="text-2xl font-semibold">
            @if (! $browse)Not on {{ brand('name') }} yet
            @elseif ($source === 'ROR')Universities and colleges: {{ $browseCountry }}
            @else Journals from A to Z
            @endif
        </h2>
        @if ($browse)<x-count :number="$browse->total()" :noun="$source === 'ROR' ? 'name' : 'title'" />@endif
        </div>
        <p class="mt-1 max-w-reading text-sm text-ink-muted">
            @if ($browse)
                {{ $source === 'ROR' ? 'To see another country, choose it above. Search to find companies, hospitals and other organizations.' : 'Titles that start with '.$letter.'.' }}
            @endif
            From {{ $source }}, a public registry. These entries have no page here yet, and we have not checked them.
            {{ ! $browse && count($listings) >= \Modules\Search\Services\RegistryListings::LIMIT ? 'These are the closest matches. Type more of the name to narrow them down.' : '' }}
        </p>
        @if ($browse && $source === 'Crossref')
            <nav aria-label="First letter" class="mt-3">
                <ul class="flex flex-wrap gap-1 text-sm">
                    @foreach (range('A', 'Z') as $l)
                        <li><a href="{{ $address }}?letter={{ $l }}" rel="nofollow" @class(['flex size-9 items-center justify-center rounded-md border', $l === $letter ? 'border-brand bg-brand text-white' : 'border-line bg-paper hover:border-brand']) @if ($l === $letter) aria-current="true" @endif>{{ $l }}</a></li>
                    @endforeach
                </ul>
            </nav>
        @endif
    </header>
    <ul class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
        @foreach ($listings as $entry)
            @php($place = $browse && $browseCountry ? Str::chopEnd($entry['details'], ', '.$browseCountry) : $entry['details'])
            <li class="card flex min-w-0 flex-col gap-3 p-4 text-sm">
                <div class="flex min-w-0 items-start gap-3">
                    <span aria-hidden="true" class="flex size-11 shrink-0 items-center justify-center rounded-md border border-line bg-paper-alt font-serif text-lg font-semibold text-brand">{{ mb_strtoupper(mb_substr(preg_replace('/^[^\p{L}\p{N}]+/u', '', $entry['name']) ?: $entry['name'], 0, 1)) }}</span>
                    <div class="min-w-0 flex-1 break-words">
                        <h3 class="text-base font-semibold leading-snug">{{ $entry['name'] }}</h3>
                        {{-- Every entry of the list by country is in education, so that goes without saying. --}}
                        <p class="mt-0.5 text-ink-muted">{{ implode(' · ', array_filter([$entry['short'], $browse ? null : $entry['kind'], $place])) }}</p>
                    </div>
                </div>
                <div class="mt-auto flex flex-wrap items-end justify-between gap-x-4 gap-y-2 border-t border-line pt-3">
                    <div class="min-w-0 break-words">
                        @if ($entry['website'])<p><a href="{{ $entry['website'] }}" rel="nofollow noopener" class="text-brand underline">{{ Str::limit(preg_replace('#^www\.#', '', (string) parse_url($entry['website'], PHP_URL_HOST)), 40) }}</a></p>@endif
                        <p class="text-xs text-ink-subtle">@if ($entry['link'])<a href="{{ $entry['link'] }}" rel="nofollow noopener" class="underline">{{ $entry['number'] }}</a>@else{{ $entry['number'] }}@endif</p>
                    </div>
                    <a href="{{ $entry['action'] }}" rel="nofollow" class="py-1 font-semibold text-brand hover:underline">{{ $source === 'ROR' ? 'I work or study here' : 'Add' }}<span class="sr-only">: {{ $entry['name'] }}</span> <span aria-hidden="true">→</span></a>
                </div>
            </li>
        @endforeach
    </ul>
    @if ($browse)
        @include('partials.pages', ['results' => $browse])
    @endif
    <p class="text-sm text-ink-muted">
        @if ($source === 'ROR')
            "I work or study here" adds the organization to your profile. No approval is needed. Official representatives can <a href="{{ route('app.organizations.claim') }}" rel="nofollow" class="underline">ask to manage a page</a>.
        @else
            Adding a journal is for people who may represent it, such as its editor or publisher. Our staff review every request.
        @endif
    </p>
</section>
