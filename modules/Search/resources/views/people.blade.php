{{-- Never indexed: it also lists members who told search engines to stay away. --}}
@extends('layouts.public', ['title' => $pageTitle, 'description' => $intro, 'canonical' => $address, 'robots' => 'noindex,follow', 'tinted' => true])

@section('content')
    <div class="container-page space-y-6 py-8">
        <header>
            @isset($organization)<p class="text-sm"><a href="{{ route('organizations.show', $organization->slug) }}" class="text-brand underline">Back to {{ $organization->official_name }}</a></p>@endisset
            <h1 class="text-3xl font-semibold sm:text-4xl">{{ $title }}</h1>
            <p class="mt-2 max-w-reading text-ink-muted">{{ $intro }}</p>
        </header>

        @include('search::_filters', ['noun' => 'member', 'nobody' => 'Nobody matches this search', 'empty' => isset($organization) ? 'Members appear here when they add this organization to their profile as a current affiliation.' : 'Members appear here when they choose a matching academic role and a public profile.'])

        @if ($cards->isNotEmpty())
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
                            @if ($line = implode(' · ', array_filter(isset($organization) ? [$card['position']] : [$card['role'], $card['work']])))<p class="mt-2">{{ $line }}</p>@endif
                            @if ($card['confirmed'])<p class="text-xs font-semibold text-ok">{{ $card['confirmed'] }}</p>@endif
                            @if ($card['location'])<p class="text-ink-subtle">{{ $card['location'] }}</p>@endif
                            @if ($card['subjects'])<p class="mt-2 text-xs text-ink-muted"><span class="sr-only">Subjects: </span>{{ implode(' · ', $card['subjects']) }}</p>@endif
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif

        @include('search::_pages')

        <p class="text-center text-sm text-ink-subtle">
            Listed by name, never by number of publications. Details are self-reported unless marked as confirmed.
            @if ($isMember)You also see members-only profiles, because you are signed in. <a href="{{ url('/app/settings/privacy') }}" class="underline">Change whether you are listed</a>.@else Some members can be found only by signed-in members.@endif
        </p>
    </div>
@endsection
