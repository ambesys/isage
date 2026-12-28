{{-- Not indexed yet: it also shows members who told search engines to stay away. --}}
@extends('layouts.public', ['title' => $subject->name, 'description' => 'Members and publications in '.$subject->name.'.', 'canonical' => route('topics.show', $subject->slug), 'robots' => 'noindex,follow', 'tinted' => true])

@section('content')
    <div class="container-page space-y-6 py-8">
        <header>
            <nav aria-label="Breadcrumb" class="text-sm text-ink-subtle"><a href="{{ route('topics.index') }}" class="underline">Topics</a>@foreach ($above as $broader) / <a href="{{ route('topics.show', $broader->slug) }}" class="underline">{{ $broader->name }}</a>@endforeach</nav>
            <h1 class="mt-2 flex items-center gap-3 text-3xl font-semibold sm:text-4xl"><x-icon :name="\Modules\Search\Support\SubjectIcon::for($subject)" class="size-9 shrink-0 text-brand" /><span class="min-w-0">{{ $subject->name }}</span></h1>
        </header>

        <x-layout.columns>
            <section aria-labelledby="works">
                <div class="flex flex-wrap items-baseline justify-between gap-2">
                    <h2 id="works" class="text-xl font-semibold">Publications</h2>
                    @if ($works->total() > 0 && page_exists('/publications'))<a href="{{ route('directory.publications', ['subject' => $subject->slug]) }}" class="text-sm text-brand underline">{{ $works->hasMorePages() ? 'See all '.number_format($works->total()) : 'Search these' }}</a>@endif
                </div>
                <div class="mt-4">
                    @if ($publications->isEmpty())
                        <p class="card text-ink-muted">No publications in this subject yet.</p>
                    @else
                        @include('search::_publications', ['cards' => $publications, 'columns' => 'grid-cols-1'])
                    @endif
                </div>
            </section>
            <x-slot:aside>
                <section class="card" aria-labelledby="people">
                    <h2 id="people" class="text-xl font-semibold">People</h2>
                    @if ($people->isEmpty())
                        <p class="mt-2 text-sm text-ink-muted">No members list this subject yet.</p>
                    @else
                        <ul class="mt-3 space-y-3 text-sm">
                            @foreach ($people as $person)
                                <li class="break-words"><a href="{{ $person['url'] }}" class="font-semibold text-brand underline">{{ $person['name'] }}</a>@if ($line = implode(' · ', array_filter([$person['role'], $person['work']])))<br>{{ $line }}@endif</li>
                            @endforeach
                        </ul>
                        <p class="mt-4 text-sm">All {{ number_format($members->total()) }}: <x-directory-link :to="'/researchers?subject='.$subject->slug">researchers</x-directory-link>, <x-directory-link :to="'/educators?subject='.$subject->slug">educators</x-directory-link></p>
                    @endif
                </section>
                @if ($narrower->isNotEmpty())
                    <section class="card">
                        <h2 class="eyebrow">Narrower topics</h2>
                        <ul class="mt-2 text-sm">@foreach ($narrower as $topic)<li><a href="{{ route('topics.show', $topic->slug) }}" class="block py-1 text-brand underline">{{ $topic->name }}</a></li>@endforeach</ul>
                    </section>
                @endif
                <p class="text-xs text-ink-subtle">Members choose their own subjects. OpenAlex works out the subjects of publications.</p>
            </x-slot:aside>
        </x-layout.columns>
    </div>
@endsection
