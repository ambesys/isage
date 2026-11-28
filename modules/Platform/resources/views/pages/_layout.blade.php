@extends('layouts.public', ['title' => $page['title'], 'description' => $page['description']])

@section('content')
    <article class="container-page max-w-3xl py-16">
        <nav aria-label="Breadcrumb" class="text-sm text-ink-subtle"><a href="{{ url('/') }}" class="underline">Home</a> / {{ $page['title'] }}</nav>
        <h1 class="mt-3 text-4xl font-semibold">{{ $page['title'] }}</h1>
        @if (! empty($page['draft']))
            <p role="note" class="mt-6 rounded-md border-l-4 border-warn bg-paper-alt px-4 py-3 text-sm text-warn">
                Draft pending legal review. This text describes how the platform is designed to work and will be finalised before public launch.
            </p>
        @endif
        <div class="prose-page mt-8 space-y-5 leading-relaxed text-ink-muted [&_h2]:mt-10 [&_h2]:text-2xl [&_h2]:font-semibold [&_h2]:text-ink [&_li]:ml-5 [&_li]:list-disc [&_a]:text-brand [&_a]:underline">
            @yield('body')
        </div>
    </article>
@endsection
