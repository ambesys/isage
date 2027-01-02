{{-- Not indexed yet: it also lists works of members who told search engines to stay away. --}}
@extends('layouts.public', ['title' => $pageTitle, 'description' => $intro, 'canonical' => $address, 'robots' => 'noindex,follow', 'tinted' => true])

@section('content')
    <div class="container-page space-y-5 py-6">
        @include('partials.directory-header', ['art' => 'papers', 'noun' => 'publication', 'textLabel' => 'Title, author, journal or DOI', 'link' => $hasTopics && page_exists('/topics') ? [route('topics.index'), 'Browse by topic'] : null])

        <div class="finder">
        @include('partials.directory-filters', ['lists' => 'publications'])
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
