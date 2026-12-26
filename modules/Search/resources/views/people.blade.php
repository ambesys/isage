{{-- Never indexed: it also lists members who told search engines to stay away. --}}
@extends('layouts.public', ['title' => $pageTitle, 'description' => $intro, 'canonical' => $address, 'robots' => 'noindex,follow', 'tinted' => true])

@section('content')
    <div class="container-page space-y-6 py-8">
        <header>
            <h1 class="text-3xl font-semibold sm:text-4xl">{{ $title }}</h1>
            <p class="mt-2 max-w-reading text-ink-muted">{{ $intro }}</p>
        </header>

        <form action="{{ $address }}" method="get" role="search" aria-label="{{ $title }}" class="card grid grid-cols-2 items-end gap-4 lg:grid-cols-[2fr_repeat(4,1fr)_auto]">
            <div class="col-span-2 min-w-0 lg:col-span-1">
                <label for="d-q" class="block text-sm font-medium">Name or keyword</label>
                <input id="d-q" name="q" type="search" maxlength="200" value="{{ $chosen['q'] ?? '' }}" class="mt-1 block w-full rounded-md border border-line bg-paper px-3 py-2 text-sm">
            </div>
            @foreach ($options as $key => $option)
                <div class="min-w-0">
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
            <p role="status">{{ number_format($people->total()) }} {{ Str::plural('member', $people->total()) }}{{ $chosen ? ' found' : '' }}</p>
            @if ($chosen)<a href="{{ $address }}" class="text-brand underline">Clear all filters</a>@endif
        </div>

        @if ($cards->isEmpty())
            <div class="card py-12 text-center">
                <h2 class="text-xl font-semibold">{{ $chosen ? 'Nobody matches this search' : 'Nobody is listed here yet' }}</h2>
                <p class="mt-2 text-ink-muted">
                    @if ($people->currentPage() > 1)
                        This page is empty. <a href="{{ $people->url(1) }}" class="text-brand underline">Go to the first page</a>.
                    @elseif ($chosen)
                        Check the spelling, or use fewer filters.
                    @else
                        Members appear here when they choose a matching academic role and a public profile.
                    @endif
                </p>
            </div>
        @else
            <ul class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                @foreach ($cards as $card)
                    <li class="card relative flex min-w-0 gap-4 p-5 hover:border-brand">
                        @if ($card['photo'])
                            <img src="{{ $card['photo'] }}" alt="" width="64" height="64" loading="lazy" class="size-16 shrink-0 rounded-full border border-line object-cover">
                        @else
                            <span aria-hidden="true" class="flex size-16 shrink-0 items-center justify-center rounded-full bg-brand font-serif text-xl font-semibold text-white">{{ $card['initials'] }}</span>
                        @endif
                        <div class="min-w-0 flex-1 break-words text-sm">
                            <h2 class="text-lg font-semibold"><a href="{{ $card['url'] }}" class="after:absolute after:inset-0 hover:underline">{{ $card['name'] }}</a></h2>
                            @if ($card['headline'])<p class="line-clamp-2 text-ink-muted">{{ $card['headline'] }}</p>@endif
                            @if ($line = implode(' · ', array_filter([$card['role'], $card['work']])))<p class="mt-2">{{ $line }}</p>@endif
                            @if ($card['location'])<p class="text-ink-subtle">{{ $card['location'] }}</p>@endif
                            @if ($card['subjects'])<p class="mt-2 text-xs text-ink-muted"><span class="sr-only">Subjects: </span>{{ implode(' · ', $card['subjects']) }}</p>@endif
                            @if ($card['confirmed'])<p class="mt-2 text-xs font-semibold text-ok">{{ $card['confirmed'] }}</p>@endif
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif

        @if ($people->hasPages() && $cards->isNotEmpty())
            <nav aria-label="Pages" class="flex items-center justify-center gap-4 text-sm">
                @if ($people->previousPageUrl())<a href="{{ $people->previousPageUrl() }}" rel="prev" class="btn-secondary">Previous</a>@endif
                <span>Page {{ $people->currentPage() }} of {{ number_format($people->lastPage()) }}</span>
                @if ($people->hasMorePages())<a href="{{ $people->nextPageUrl() }}" rel="next" class="btn-secondary">Next</a>@endif
            </nav>
        @endif

        <p class="text-center text-sm text-ink-subtle">
            Listed by name, never by number of publications. Details are self-reported unless marked as confirmed.
            @if ($isMember)You also see members-only profiles, because you are signed in. <a href="{{ url('/app/settings/privacy') }}" class="underline">Change whether you are listed</a>.@else Some members can be found only by signed-in members.@endif
        </p>
    </div>
@endsection
