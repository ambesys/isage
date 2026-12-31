@extends('layouts.public', ['title' => 'Find a reviewer or expert', 'canonical' => $address, 'robots' => 'noindex,nofollow', 'tinted' => true])

@section('content')
    <div class="container-page space-y-5 py-6">
        <x-art.beside name="researchers"><header class="space-y-4">
            <div>
                <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
                <h1 class="text-2xl font-semibold sm:text-3xl">Find a reviewer or expert</h1>
                <x-count :number="$results->total()" noun="member" :found="$chosen !== []" />
            </div>
                <p class="mt-2 max-w-reading text-ink-muted">Members who said that they are open to peer review or expert requests. Only signed-in members see this page.</p>
            </div>
            <a href="{{ url('/app/profile/visibility#h-found') }}" class="btn-secondary">{{ array_filter(auth()->user()->preferences->only(['open_to_review', 'open_to_expert_requests'])) ? 'Change my listing' : 'List me here' }}</a>
        </header></x-art.beside>

        <div class="finder">
        @include('partials.directory-filters', ['lists' => 'members', 'title' => 'Reviewers and experts', 'textLabel' => 'Name, topic or keyword'])
        <div class="min-w-0 space-y-5">
        @include('partials.directory-empty', ['noun' => 'member', 'nobody' => 'Nobody matches this search', 'empty' => 'Members appear here when they choose it under Edit profile → Visibility.'])

        @if ($cards->isNotEmpty())
            @include('search::_people', ['showOpenTo' => true])
        @endif

        @include('partials.pages')

        <p class="mx-auto max-w-reading text-center text-sm text-ink-subtle">Being listed is the member's own choice. We have not checked their experience as a reviewer. Check for conflicts of interest yourself, and use the contact details or links that they share on their profile.</p>
        </div>
        </div>
    </div>
@endsection
