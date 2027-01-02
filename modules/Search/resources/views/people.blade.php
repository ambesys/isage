{{-- Never indexed: it also lists members who told search engines to stay away. --}}
@extends('layouts.public', ['title' => $pageTitle, 'description' => $intro, 'canonical' => $address, 'robots' => 'noindex,follow', 'tinted' => true])

@section('content')
    <div class="container-page space-y-5 py-6">
        @include('partials.directory-header', ['art' => request()->is('educators*') ? 'teach' : 'researchers', 'noun' => 'member', 'textLabel' => 'Name, topic or keyword'])

        <div class="finder">
        @include('partials.directory-filters', ['lists' => 'members'])
        <div class="min-w-0 space-y-5">
        @include('partials.directory-empty', ['noun' => 'member', 'nobody' => 'Nobody matches this search', 'empty' => isset($organization) ? 'Members appear here when they add this organization to their profile as a current affiliation.' : 'Members appear here when they choose a matching academic role and a public profile.'])

        @if ($cards->isNotEmpty())
            @include('search::_people')
        @endif

        @include('partials.pages')

        <p class="text-center text-sm text-ink-subtle">
            Listed by name, never by number of publications. Members write their own details; a confirmed detail says so.
            @if ($isMember)You also see members-only profiles, because you are signed in. <a href="{{ url('/app/settings/privacy#h-sections') }}" class="underline">Change whether you are listed</a>.@else Some members can be found only by signed-in members.@endif
        </p>
        </div>
        </div>
    </div>
@endsection
