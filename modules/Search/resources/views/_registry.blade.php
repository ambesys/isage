<section aria-labelledby="registry" class="space-y-4">
    <header>
        <h2 id="registry" class="text-2xl font-semibold">
            @if (! $browse)Not on {{ brand('name') }} yet
            @elseif ($source === 'ROR')Universities and colleges: {{ $browseCountry }}
            @else Journals from A to Z
            @endif
        </h2>
        <p class="mt-1 max-w-reading text-sm text-ink-muted">
            @if ($browse)
                {{ number_format($browse->total()) }} {{ $source === 'ROR' ? Str::plural('name', $browse->total()).'. To see another country, choose it above. Search to find companies, hospitals and other organizations.' : ($browse->total() === 1 ? 'title starts' : 'titles start').' with '.$letter.'.' }}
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
            <li class="card flex min-w-0 gap-4 p-5 text-sm">
                <span aria-hidden="true" class="flex size-16 shrink-0 items-center justify-center rounded-md border border-line bg-paper-alt font-serif text-2xl font-semibold text-brand">{{ mb_strtoupper(mb_substr(preg_replace('/^[^\p{L}\p{N}]+/u', '', $entry['name']) ?: $entry['name'], 0, 1)) }}</span>
                <div class="flex min-w-0 flex-1 flex-col gap-1 break-words">
                    <h3 class="text-lg font-semibold">{{ $entry['name'] }}@if ($entry['short']) <span class="font-normal text-ink-muted">({{ $entry['short'] }})</span>@endif</h3>
                    @if ($entry['kind'])<p>{{ $entry['kind'] }}</p>@endif
                    @if ($entry['details'] !== '')<p class="text-ink-subtle">{{ $entry['details'] }}</p>@endif
                    <p class="text-ink-subtle">@if ($entry['link'])<a href="{{ $entry['link'] }}" rel="nofollow noopener" class="underline">{{ $entry['number'] }}</a>@else{{ $entry['number'] }}@endif</p>
                    @if ($entry['website'])<p><a href="{{ $entry['website'] }}" rel="nofollow noopener" class="text-brand underline">{{ Str::limit(preg_replace('#^www\.#', '', (string) parse_url($entry['website'], PHP_URL_HOST)), 40) }}</a></p>@endif
                    <p class="mt-auto pt-3"><a href="{{ $entry['action'] }}" rel="nofollow" class="btn-secondary">{{ $entry['label'] }}<span class="sr-only">: {{ $entry['name'] }}</span></a></p>
                </div>
            </li>
        @endforeach
    </ul>
    @if ($browse)
        @include('partials.pages', ['results' => $browse])
    @endif
    <p class="text-sm text-ink-muted">
        @if ($source === 'ROR')
            Claiming is for people who may represent the institution. If you work or study there, choose it on your profile under Affiliations instead.
        @else
            Adding a journal is for people who may represent it, such as its editor or publisher. Our staff review every request.
        @endif
    </p>
</section>
