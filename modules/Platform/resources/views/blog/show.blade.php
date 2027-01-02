@extends('layouts.public', ['title' => $post->title, 'description' => $post->summary, 'canonical' => route('blog.show', $post->slug), 'robots' => $preview ? 'noindex,nofollow' : null, 'tinted' => true, 'jsonLd' => $preview ? [] : [
    ['@type' => 'BlogPosting', 'headline' => $post->title, 'description' => $post->summary, 'url' => route('blog.show', $post->slug), 'datePublished' => $post->published_at?->toIso8601String(), 'dateModified' => $post->updated_at?->toIso8601String(),
        'author' => ['@type' => 'Organization', 'name' => brand('name'), 'url' => url('/')], 'publisher' => ['@type' => 'Organization', 'name' => brand('name'), 'url' => url('/')]],
    \Modules\Shared\Support\JsonLd::breadcrumbs(['Home' => url('/'), 'Blog' => route('blog.index'), $post->title => route('blog.show', $post->slug)]),
]])

@section('content')
    <div class="container-page py-8 sm:py-10">
        <x-layout.columns>
            <article class="card sm:p-10">
                <nav aria-label="Breadcrumb" class="text-sm text-ink-subtle"><a href="{{ url('/') }}" class="underline">Home</a> / <a href="{{ route('blog.index') }}" class="underline">Blog</a> / {{ $post->title }}</nav>
                @if ($preview)<p role="note" class="mt-4 max-w-reading rounded-md border-l-4 border-brand bg-paper-alt px-4 py-3 text-sm">Preview for staff.</p>@endif
                <h1 class="mt-3 max-w-reading text-4xl font-semibold">{{ $post->title }}</h1>
                <p class="mt-3 text-sm text-ink-subtle">
                    <time datetime="{{ $post->happened_on->toDateString() }}">{{ $post->happened_on->isoFormat('D MMMM YYYY') }}</time> · The {{ brand('name') }} team
                    @if ($post->writtenLater())<span class="block">Written on {{ $post->published_at->isoFormat('D MMMM YYYY') }}</span>@endif
                </p>
                <div class="mt-8 max-w-reading space-y-5 leading-relaxed text-ink-muted [&_h2]:mt-10 [&_h2]:text-2xl [&_h2]:font-semibold [&_h2]:text-brand [&_h3]:mt-8 [&_h3]:text-lg [&_h3]:font-semibold [&_h3]:text-ink [&_ul]:space-y-2 [&_li]:ml-5 [&_ul>li]:list-disc [&_ol>li]:list-decimal [&_a]:text-brand [&_a]:underline">
                    {!! $html !!}
                </div>
            </article>
            <x-slot:aside>
                @if ($others->isNotEmpty())
                    <section class="card">
                        <h2 class="eyebrow">More from the blog</h2>
                        <ul class="mt-2 divide-y divide-line">
                            @foreach ($others as $other)
                                <li class="py-3"><a href="{{ route('blog.show', $other->slug) }}" class="font-semibold hover:text-brand hover:underline">{{ $other->title }}</a><span class="block text-sm text-ink-subtle">{{ $other->happened_on->isoFormat('D MMMM YYYY') }}</span></li>
                            @endforeach
                        </ul>
                    </section>
                @endif
                @guest
                    <section class="card"><h2 class="text-lg font-semibold">Join {{ brand('name') }}</h2><p class="mt-1 text-sm text-ink-muted">A free academic profile and a certificate that anyone can check.</p><a href="{{ url('/join') }}" data-track="blog_join" class="btn-primary mt-4">Join free</a></section>
                @endguest
            </x-slot:aside>
        </x-layout.columns>
    </div>
@endsection
