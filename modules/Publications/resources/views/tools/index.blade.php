@extends('layouts.public', ['title' => 'Free tools', 'description' => 'Free tools for researchers, without an account: a citation generator and an h-index calculator.', 'tinted' => true, 'jsonLd' => [\Modules\Shared\Support\JsonLd::breadcrumbs(['Home' => url('/'), 'Free tools' => route('tools')])]])

@section('content')
    <div class="container-page space-y-6 py-8 sm:py-10">
        <x-art.beside name="tools"><header>
            <h1 class="text-3xl font-semibold sm:text-4xl">Free tools</h1>
            <p class="mt-2 max-w-reading text-ink-muted">For everyone, without an account. We do not store what you type.</p>
        </header></x-art.beside>
        <ul class="grid gap-6 md:grid-cols-2">
            @foreach ([
                ['tools.citation', 'Citation generator', 'Enter a DOI or type the details. You get the reference in APA, MLA and Vancouver style, and as BibTeX and RIS.', 'Make a citation'],
                ['tools.h-index', 'h-index calculator', 'Paste the number of citations of each publication. You get the h-index and see how it is worked out.', 'Calculate an h-index'],
            ] as [$route, $name, $text, $action])
                <li class="card flex flex-col items-start">
                    <h2 class="text-xl font-semibold">{{ $name }}</h2>
                    <p class="mb-5 mt-2 text-ink-muted">{{ $text }}</p>
                    <a href="{{ route($route) }}" class="btn-primary mt-auto">{{ $action }}</a>
                </li>
            @endforeach
        </ul>
    </div>
@endsection
