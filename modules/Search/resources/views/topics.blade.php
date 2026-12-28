@extends('layouts.public', ['title' => 'Topics', 'description' => 'Subjects that our members work on, with people and publications.', 'canonical' => route('topics.index'), 'robots' => 'noindex,follow', 'tinted' => true])

@section('content')
    <div class="container-page space-y-6 py-8">
        <x-art.beside name="topics"><header>
            <h1 class="text-3xl font-semibold sm:text-4xl">Topics</h1>
            <p class="mt-2 max-w-reading text-ink-muted">Subjects that our members work on. A topic gets a page once enough members or publications belong to it.</p>
        </header></x-art.beside>
        @if ($groups->isEmpty())
            <div class="card py-12 text-center">
                <h2 class="text-xl font-semibold">No topic is large enough yet</h2>
                <p class="mt-2 text-ink-muted">Members can add subjects to their profile. Meanwhile, look through the <x-directory-link to="/publications">publications</x-directory-link>.</p>
            </div>
        @else
            <div class="grid items-start gap-4 md:grid-cols-2 xl:grid-cols-3">
                @foreach ($groups as $group)
                    <section class="card p-5">
                        <x-icon :name="\Modules\Search\Support\SubjectIcon::for($group['field'])" class="mb-3 size-8 text-brand" />
                        <h2 class="text-lg font-semibold"><a href="{{ route('topics.show', $group['field']->slug) }}" class="hover:underline">{{ $group['field']->name }}</a></h2>
                        @if ($group['topics']->isNotEmpty())
                            <ul class="mt-2 text-sm">@foreach ($group['topics'] as $topic)<li><a href="{{ route('topics.show', $topic->slug) }}" class="block py-1 text-brand underline">{{ $topic->name }}</a></li>@endforeach</ul>
                        @endif
                    </section>
                @endforeach
            </div>
        @endif
        <p class="text-center text-sm text-ink-subtle">The list of subjects comes from <a href="https://openalex.org" rel="noopener" class="underline">OpenAlex</a>.</p>
    </div>
@endsection
