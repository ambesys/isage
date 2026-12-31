@extends('layouts.public', ['title' => $text === '' ? 'Search' : 'Search: '.$text, 'description' => 'Search people, organizations and publications.', 'canonical' => route('search'), 'robots' => 'noindex,follow', 'tinted' => true])

@section('content')
    <div class="container-page space-y-6 py-8">
        <x-art.beside name="search"><header>
            <h1 class="text-3xl font-semibold sm:text-4xl">Search</h1>
            <form action="{{ route('search') }}" method="get" role="search" class="mt-4 flex max-w-2xl gap-2">
                <label for="q" class="sr-only">Search people, organizations and publications</label>
                <input id="q" name="q" type="search" maxlength="200" value="{{ $text }}" placeholder="Name, subject, organization, title or DOI" class="w-full min-w-0 rounded-md border border-line bg-paper px-4 py-3 text-base" @if ($text === '') autofocus @endif>
                @if ($only)<input type="hidden" name="type" value="{{ $only }}">@endif
                <button type="submit" class="btn-primary px-5">Search</button>
            </form>
        </header></x-art.beside>

        @if ($id)
            <p class="card p-5">This looks like an {{ id_label() }}. <a href="{{ route('verify.show', $id) }}" rel="nofollow" class="text-brand underline">Check it on the verification page</a>.</p>
        @endif

        @if ($text === '')
            <div class="card p-6">
                <h2 class="text-xl font-semibold">Or browse</h2>
                <ul class="mt-3 grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach (['directory.researchers' => 'Researchers', 'directory.educators' => 'Educators', 'directory.organizations' => 'Organizations', 'directory.journals' => 'Journals', 'directory.publishers' => 'Publishers', 'directory.publications' => 'Publications'] as $route => $label)
                        <li><a href="{{ route($route) }}" class="block py-1 text-brand underline">{{ $label }}</a></li>
                    @endforeach
                </ul>
            </div>
            @if ($fields->isNotEmpty())
                <div class="card p-6">
                    <h2 class="text-xl font-semibold">Browse by subject</h2>
                    <ul class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                        @foreach ($fields as $field)
                            <li><a href="{{ route('topics.show', $field->slug) }}" class="flex h-full items-center gap-3 rounded-md border border-line p-3 font-medium hover:border-brand"><x-icon :name="\Modules\Search\Support\SubjectIcon::for($field)" class="size-6 shrink-0 text-brand" /><span class="min-w-0">{{ $field->name }}</span></a></li>
                        @endforeach
                    </ul>
                    <p class="mt-4 text-sm"><a href="{{ route('topics.index') }}" class="text-brand underline">All topics</a></p>
                </div>
            @endif
        @else
            <nav aria-label="Kinds of results" class="flex flex-wrap gap-2 text-sm">
                @foreach (['' => ['label' => 'All', 'url' => route('search', ['q' => $text]), 'n' => $total]] + array_map(fn ($g) => ['label' => $g['label'], 'url' => $g['url'], 'n' => $g['results']->total()], $groups) as $kind => $tab)
                    <a href="{{ $tab['url'] }}" @class(['rounded-md border px-3 py-2 font-medium', 'border-brand bg-brand text-white' => (string) $only === $kind, 'border-line bg-paper hover:border-brand' => (string) $only !== $kind]) @if ((string) $only === $kind) aria-current="page" @endif>{{ $tab['label'] }} <span class="tabular-nums">({{ number_format($tab['n']) }})</span></a>
                @endforeach
            </nav>

            @if (($only ? $groups[$only]['results']->total() : $total) === 0)
                <div class="card py-12 text-center">
                    <h2 class="text-xl font-semibold">Nothing found for “{{ $text }}”</h2>
                    <p class="mt-2 text-ink-muted">Check the spelling, or use fewer words.@if ($only && $total) <a href="{{ route('search', ['q' => $text]) }}" class="text-brand underline">See the other results</a>.@endif</p>
                </div>
            @endif

            @foreach ($groups as $kind => $group)
                @if ($group['cards']->isNotEmpty())
                    <section aria-labelledby="{{ $kind }}">
                        <div class="mb-4 flex flex-wrap items-baseline justify-between gap-2">
                            <h2 id="{{ $kind }}" class="text-xl font-semibold">{{ $group['label'] }}</h2>
                            @if (! $only && $group['results']->hasMorePages())<a href="{{ $group['url'] }}" class="text-sm text-brand underline">See all {{ number_format($group['results']->total()) }}<span class="sr-only"> {{ Str::lower($group['label']) }}</span></a>@endif
                        </div>
                        @include('search::_'.$kind, ['cards' => $group['cards'], 'heading' => 'h3'])
                    </section>
                @endif
            @endforeach

            @if ($only)
                @if ($groups[$only]['cards']->isEmpty() && $groups[$only]['results']->total() > 0)<p class="card text-center">This page is empty. <a href="{{ $groups[$only]['url'] }}" class="text-brand underline">Go to the first page</a>.</p>@endif
                @include('partials.pages', ['results' => $groups[$only]['results']])
            @endif

            @unless ($isMember)<p class="text-center text-sm text-ink-subtle">Some members can be found only by signed-in members.</p>@endunless
        @endif
    </div>
@endsection
