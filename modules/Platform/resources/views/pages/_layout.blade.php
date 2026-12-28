@extends('layouts.public', ['title' => $page['title'], 'description' => $page['description'], 'robots' => $page['robots'] ?? null, 'tinted' => true, 'jsonLd' => [\Modules\Shared\Support\JsonLd::breadcrumbs(['Home' => url('/'), $page['title'] => url()->current()])]])

@php
    // "On this page" is built from the page's own headings, so the two cannot differ.
    $contents = [];
    $body = preg_replace_callback('#<h2>(.*?)</h2>#s', function (array $m) use (&$contents): string {
        $id = \Illuminate\Support\Str::slug(html_entity_decode(strip_tags($m[1])));
        $contents[$id] = strip_tags($m[1]);

        return '<h2 id="'.$id.'">'.$m[1].'</h2>';
    }, $__env->yieldContent('body'));
@endphp

@section('content')
    <div class="container-page py-8 sm:py-10">
        <x-layout.columns>
            <article class="card sm:p-10">
                <nav aria-label="Breadcrumb" class="text-sm text-ink-subtle"><a href="{{ url('/') }}" class="underline">Home</a> / {{ $page['title'] }}</nav>
                @php($picture = ['membership' => 'membership', 'get-involved' => 'involved', 'independent-scholars' => 'desk'][$page['slug']] ?? null)
                @if ($picture)
                    <x-art.beside :name="$picture"><h1 class="mt-3 text-4xl font-semibold">{{ $page['title'] }}</h1></x-art.beside>
                @else
                    <h1 class="mt-3 text-4xl font-semibold">{{ $page['title'] }}</h1>
                @endif
                @if (! empty($page['preview']))
                    <p role="note" class="mt-6 max-w-reading rounded-md border-l-4 border-brand bg-paper-alt px-4 py-3 text-sm">Preview for staff: {{ $page['preview'] }}.</p>
                @endif
                @if (! empty($page['draft']))
                    <p role="note" class="mt-6 max-w-reading rounded-md border-l-4 border-warn bg-paper-alt px-4 py-3 text-sm text-warn">
                        Draft pending legal review. This text is not final.
                    </p>
                @endif
                <div class="mt-8 max-w-reading space-y-5 leading-relaxed text-ink-muted [&_h2]:mt-10 [&_h2]:text-2xl [&_h2]:font-semibold [&_h2]:text-brand [&_li]:ml-5 [&_li]:list-disc [&_ol>li]:list-decimal [&_h3]:mt-8 [&_h3]:text-lg [&_h3]:font-semibold [&_h3]:text-ink [&_a]:text-brand [&_a]:underline">
                    {!! $body !!}
                </div>
                @if (! empty($page['version']))
                    <p class="mt-10 text-sm text-ink-subtle">Version {{ $page['version'] }}</p>
                @endif
            </article>
            <x-slot:aside>
                @if (count($contents) > 1)
                    <nav aria-labelledby="contents" class="card hidden lg:block">
                        <h2 id="contents" class="eyebrow">On this page</h2>
                        <ul class="mt-2 text-sm">
                            @foreach ($contents as $id => $heading)
                                <li><a href="#{{ $id }}" class="block py-1 hover:text-brand hover:underline">{!! $heading !!}</a></li>
                            @endforeach
                        </ul>
                    </nav>
                @endif
                @hasSection('facts')
                    <section class="card">
                        <h2 class="eyebrow">Key facts</h2>
                        <ul class="mt-3 list-disc space-y-1.5 pl-5 text-sm">@yield('facts')</ul>
                    </section>
                @endif
                @if (in_array($page['slug'], ['membership', 'verification-policy'], true))
                    <section class="card">
                        <h2 class="text-xl font-semibold">Check an ID</h2>
                        <p class="mt-1 text-sm text-ink-muted">Enter an {{ id_label() }} or verification code.</p>
                        <a href="{{ url('/verify') }}" class="btn-primary mt-4">Verify</a>
                    </section>
                @endif
                @if (in_array($page['slug'], ['about', 'membership', 'independent-scholars', 'get-involved'], true) && auth()->guest() && settings('registration.open'))
                    <section class="card">
                        <h2 class="text-xl font-semibold">Join {{ brand('name') }}</h2>
                        <p class="mt-1 text-sm text-ink-muted">Core membership is free.</p>
                        <a href="{{ url('/join') }}" class="btn-primary mt-4">Join free</a>
                    </section>
                @endif
                @unless (in_array($page['slug'], ['membership', 'verification-policy'], true))
                    <section class="card">
                        <h2 class="text-xl font-semibold">Questions?</h2>
                        <p class="mt-1 text-sm text-ink-muted">Ask us, or tell us if something here is wrong.</p>
                        <a href="{{ route('contact') }}" class="btn-secondary mt-4">Contact us</a>
                    </section>
                @endunless
            </x-slot:aside>
        </x-layout.columns>
    </div>
@endsection
