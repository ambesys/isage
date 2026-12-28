@extends('layouts.public', ['title' => 'Citation generator', 'description' => 'Make a reference in APA, MLA or Vancouver style, BibTeX or RIS, from a DOI or typed details. Free and without an account.', 'canonical' => route('tools.citation'), 'tinted' => true, 'jsonLd' => [\Modules\Shared\Support\JsonLd::breadcrumbs(['Home' => url('/'), 'Free tools' => route('tools'), 'Citation generator' => route('tools.citation')])]])

@section('content')
    <div class="container-page py-8 sm:py-10">
        <x-layout.columns>
            <div class="space-y-6">
                <div class="card sm:p-10">
                    <nav aria-label="Breadcrumb" class="text-sm text-ink-subtle"><a href="{{ route('tools') }}" class="underline">Free tools</a> / Citation generator</nav>
                    <h1 class="mt-3 text-3xl font-semibold sm:text-4xl">Citation generator</h1>
                    <form method="POST" action="{{ route('tools.citation') }}" class="mt-6 max-w-form space-y-4">
                        @csrf
                        <x-form.field name="lookup" label="DOI" required :value="$lookup ?? null" help="For example 10.1000/xyz123, or the whole https://doi.org/… address." />
                        <button type="submit" class="btn-primary px-6">Get the citation</button>
                    </form>
                    <p class="mt-5 text-sm text-ink-muted">No DOI? <a href="#details" class="text-brand underline">Type the details</a> instead.</p>
                </div>

                @if (! empty($result))
                    <section class="card space-y-5 sm:p-10" aria-labelledby="result">
                        <h2 id="result" class="text-2xl font-semibold">Your reference</h2>
                        @if (! empty($retracted))
                            <p role="alert" class="rounded-md border-l-4 border-bad bg-paper-alt px-4 py-3 text-sm"><strong>This publication was retracted</strong>, according to {{ $source }}. If you still cite it, say so in the reference.</p>
                        @endif
                        @if (! empty($editors))
                            <p class="rounded-md border-l-4 border-warn bg-paper-alt px-4 py-3 text-sm">{{ $source }} lists editors here, not authors. Mark them as editors in the way your style asks for.</p>
                        @endif
                        @foreach ($result['styles'] as $style => $html)
                            <div>
                                <h3 class="eyebrow">{{ $style }}</h3>
                                <p class="mt-1 max-w-reading select-all break-words">{!! $html !!}</p>
                            </div>
                        @endforeach
                        @foreach ($result['files'] as $format => $text)
                            <div>
                                <h3 class="eyebrow">{{ $format }}</h3>
                                <pre class="mt-1 max-h-72 select-all overflow-auto whitespace-pre-wrap break-words rounded-md border border-line bg-paper-alt p-3 text-xs" tabindex="0" aria-label="{{ $format }}">{{ $text }}</pre>
                            </div>
                        @endforeach
                        <p class="text-sm text-ink-muted">Check it before you use it. Click a reference to select it, then copy.@if (! empty($source)) Details from {{ $source }}.@endif</p>
                    </section>
                @endif

                <section id="details" class="card scroll-mt-24 sm:p-10" aria-labelledby="details-h">
                    <h2 id="details-h" class="text-2xl font-semibold">{{ empty($result) ? 'Type the details' : 'Correct the details' }}</h2>
                    <form method="POST" action="{{ route('tools.citation') }}#result" class="mt-5 max-w-form space-y-5">
                        @csrf
                        <div class="space-y-1">
                            <label for="f-type" class="block text-sm font-medium">Type</label>
                            <select id="f-type" name="type" class="block w-full rounded-md border border-line bg-paper px-3 py-2 text-sm">
                                @foreach (\Modules\Publications\Tools\Citation::TYPES as $key => $label)<option value="{{ $key }}" @selected($values['type'] === $key)>{{ $label }}</option>@endforeach
                            </select>
                        </div>
                        <x-form.field name="title" label="Title" required :value="$values['title']" />
                        <x-form.field name="authors" label="Authors" type="textarea" :value="$values['authors']" help="One on each line, family name first: Example, Ada. Write an organization without a comma." />
                        <x-form.field name="container" label="Journal, book, conference or website" :value="$values['container']" />
                        <div class="grid gap-5 sm:grid-cols-4">
                            <x-form.field name="year" label="Year" :value="$values['year']" />
                            <x-form.field name="volume" label="Volume" :value="$values['volume']" />
                            <x-form.field name="issue" label="Issue" :value="$values['issue']" />
                            <x-form.field name="pages" label="Pages" :value="$values['pages']" />
                        </div>
                        <x-form.field name="publisher" label="Publisher or university" :value="$values['publisher']" />
                        <x-form.field name="doi" label="DOI" :value="$values['doi']" />
                        <div class="grid gap-5 sm:grid-cols-2">
                            <x-form.field name="url" label="Web address, if there is no DOI" type="url" :value="$values['url']" />
                            <x-form.field name="accessed" label="Date you last opened it" type="date" :value="$values['accessed']" />
                        </div>
                        <button type="submit" class="btn-primary px-6">Make the reference</button>
                    </form>
                </section>
            </div>
            <x-slot:aside>
                <section class="card">
                    <h2 class="eyebrow">Check these yourself</h2>
                    <ul class="mt-3 list-disc space-y-1.5 pl-5 text-sm text-ink-muted">
                        <li>Capital letters in the title. APA uses few, MLA uses many. We keep them as they are.</li>
                        <li>Authors' names. Some older records have them in capitals or as initials only.</li>
                        <li>Journal names. Vancouver often uses the short form.</li>
                        <li>Editors, editions and translators. We do not add them.</li>
                        <li>Your journal's or university's own rules come first.</li>
                    </ul>
                </section>
                <section class="card">
                    <h2 class="eyebrow">Privacy</h2>
                    <p class="mt-2 text-sm text-ink-muted">We do not store what you type. A DOI you look up is sent to Crossref or DataCite, without anything about you.</p>
                </section>
            </x-slot:aside>
        </x-layout.columns>
    </div>
@endsection
