<section aria-labelledby="registry" class="space-y-4">
    <header>
        <h2 id="registry" class="text-2xl font-semibold">Not on {{ brand('name') }} yet</h2>
        <p class="mt-1 max-w-reading text-sm text-ink-muted">
            From {{ $source }}, a public registry. These entries have no page here, and we have not checked them.
            {{ count($listings) >= \Modules\Search\Services\RegistryListings::LIMIT ? 'These are the closest matches. Type more of the name to narrow them down.' : '' }}
        </p>
    </header>
    <ul class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
        @foreach ($listings as $entry)
            <li class="card flex min-w-0 flex-col gap-1 break-words p-5 text-sm">
                <h3 class="text-lg font-semibold">{{ $entry['name'] }}</h3>
                @if ($entry['details'] !== '')<p class="text-ink-subtle">{{ $entry['details'] }}</p>@endif
                <p class="text-ink-subtle">@if ($entry['link'])<a href="{{ $entry['link'] }}" rel="nofollow noopener" class="underline">{{ $entry['number'] }}</a>@else{{ $entry['number'] }}@endif</p>
                <p class="mt-auto pt-3"><a href="{{ $entry['action'] }}" rel="nofollow" class="btn-secondary">{{ $entry['label'] }}<span class="sr-only">: {{ $entry['name'] }}</span></a></p>
            </li>
        @endforeach
    </ul>
    <p class="text-sm text-ink-muted">
        @if ($source === 'ROR')
            Claiming is for people who may represent the institution. If you work or study there, choose it on your profile under Affiliations instead.
        @else
            Adding a journal is for people who may represent it, such as its editor or publisher. Our staff review every request.
        @endif
    </p>
</section>
