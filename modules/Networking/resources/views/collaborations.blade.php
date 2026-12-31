{{-- Not for search engines: the list names members who may have told search engines to stay away. --}}
@extends('layouts.public', ['title' => $pageTitle, 'description' => 'Members looking for co-authors, partners and expertise.', 'canonical' => $address, 'robots' => 'noindex,follow', 'tinted' => true])

@section('content')
    <div class="container-page space-y-5 py-6">
        <x-art.beside name="collaborate"><header class="space-y-4">
            <div>
                <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
                <h1 class="text-2xl font-semibold sm:text-3xl">Collaboration requests</h1>
                <x-count :number="$results->total()" noun="request" :found="$chosen !== []" />
            </div>
                <p class="mt-2 max-w-reading text-ink-muted">Members looking for co-authors, partners and expertise.{{ auth()->check() ? '' : ' Signed-in members see more requests.' }}</p>
            </div>
            <a href="{{ route('app.network.collaborations.create') }}" class="btn-primary">Post a request</a>
        </header></x-art.beside>

        <div class="finder">
        @include('partials.directory-filters', ['lists' => 'members', 'title' => 'Collaboration requests', 'textLabel' => 'Keyword'])
        <div class="min-w-0 space-y-5">
        @include('partials.directory-empty', ['noun' => 'request', 'nobody' => 'No request matches this search', 'empty' => 'Be the first to say what you are looking for.'])

        @if ($results->isNotEmpty())
            <h2 class="sr-only">Results</h2>
            <ul class="grid gap-4 xl:grid-cols-2">
                @foreach ($results as $post)
                    <li class="card min-w-0 break-words">
                        <p class="eyebrow">{{ \Modules\Networking\Models\CollaborationRequest::TYPES[$post->type] }}</p>
                        <h3 class="mt-1 text-lg font-semibold"><a href="{{ $post->url() }}" class="text-brand underline">{{ $post->title }}</a></h3>
                        <p class="mt-2 line-clamp-3 text-sm text-ink-muted">{{ $post->description }}</p>
                        <p class="mt-3 text-sm">{{ $post->profile->display_name }}</p>
                        <p class="text-xs text-ink-subtle">{{ implode(' · ', array_filter([$post->subjects->first()?->name, $post->place(), $post->deadline ? 'Until '.$post->deadline->toFormattedDateString() : null])) }}</p>
                    </li>
                @endforeach
            </ul>
        @endif

        @include('partials.pages')
        <p class="text-center text-sm text-ink-subtle">Members write these requests themselves. Being listed does not mean that we checked or support a project.</p>
        </div>
        </div>
    </div>
@endsection
