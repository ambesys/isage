{{-- Not for search engines: the list names members who may have told search engines to stay away. --}}
@extends('layouts.public', ['title' => $pageTitle, 'description' => 'Members looking for co-authors, partners and expertise.', 'canonical' => $address, 'robots' => 'noindex,follow', 'tinted' => true])

@section('content')
    <div class="container-page space-y-5 py-6">
        @include('partials.directory-header', ['art' => 'collaborate', 'noun' => 'request', 'title' => 'Collaboration requests', 'textLabel' => 'Keyword',
            'intro' => 'Members looking for co-authors, partners and expertise.'.(auth()->check() ? '' : ' Signed-in members see more requests.'),
            'link' => [route('app.network.collaborations.create'), 'Post a request']])

        <div class="finder">
        @include('partials.directory-filters', ['lists' => 'members'])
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
