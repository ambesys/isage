{{-- Not indexed yet: it also lists works of members who told search engines to stay away. --}}
@extends('layouts.public', ['title' => $pageTitle, 'description' => $intro, 'canonical' => $address, 'robots' => 'noindex,follow', 'tinted' => true])

@section('content')
    <div class="container-page space-y-5 py-6">
        <x-art.beside name="papers"><header class="space-y-4">
            <div>
                <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
                <h1 class="text-2xl font-semibold sm:text-3xl">{{ $title }}</h1>
                <x-count :number="$results->total()" noun="publication" :found="$chosen !== []" />
            </div>
                <p class="mt-2 max-w-reading text-ink-muted">{{ $intro }}</p>
            </div>
            @if ($hasTopics && page_exists('/topics'))<a href="{{ route('topics.index') }}" class="btn-secondary">Browse by topic</a>@endif
        </header></x-art.beside>

        <div class="finder">
        @include('partials.directory-filters', ['lists' => 'publications', 'textLabel' => 'Title, author, journal or DOI'])
        <div class="min-w-0 space-y-5">
        @include('partials.directory-empty', ['noun' => 'publication', 'nobody' => 'Nothing matches this search', 'empty' => 'Publications appear here when members add them to a public profile.'])

        @if ($cards->isNotEmpty())
            <h2 class="sr-only">Results</h2>
            @include('search::_publications')
        @endif

        @include('partials.pages')

        <p class="text-center text-sm text-ink-subtle">Details come from Crossref and DataCite, or from the member who added the work. Being listed says nothing about quality.</p>
        </div>
        </div>
    </div>
@endsection
