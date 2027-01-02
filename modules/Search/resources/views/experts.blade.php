@extends('layouts.public', ['title' => 'Find a reviewer or expert', 'canonical' => $address, 'robots' => 'noindex,nofollow', 'tinted' => true])

@section('content')
    <div class="container-page space-y-5 py-6">
        @include('partials.directory-header', ['art' => 'researchers', 'noun' => 'member', 'title' => 'Find a reviewer or expert', 'textLabel' => 'Name, topic or keyword',
            'intro' => 'Members who said that they are open to peer review or expert requests. Only signed-in members see this page.',
            'link' => [url('/app/settings/privacy#h-found'), array_filter(auth()->user()->preferences->only(['open_to_review', 'open_to_expert_requests'])) ? 'Change my listing' : 'List me here']])

        <div class="finder">
        @include('partials.directory-filters', ['lists' => 'members'])
        <div class="min-w-0 space-y-5">
        @include('partials.directory-empty', ['noun' => 'member', 'nobody' => 'Nobody matches this search', 'empty' => 'Members appear here when they choose it under Settings → Privacy.'])

        @if ($cards->isNotEmpty())
            @include('search::_people', ['showOpenTo' => true])
        @endif

        @include('partials.pages')

        <p class="mx-auto max-w-reading text-center text-sm text-ink-subtle">Being listed is the member's own choice. We have not checked their experience as a reviewer. Check for conflicts of interest yourself, and use the contact details or links that they share on their profile.</p>
        </div>
        </div>
    </div>
@endsection
