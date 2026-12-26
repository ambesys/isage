@extends('layouts.public', ['jsonLd' => $jsonLd])

@section('content')
    {{-- Hero --}}
    <section class="border-b border-line bg-paper-alt">
        <div class="container-page grid items-center gap-12 py-16 sm:py-20 lg:grid-cols-[3fr_2fr]">
            <div>
            <p class="eyebrow">Free academic membership</p>
            <h1 class="mt-3 max-w-3xl text-4xl font-semibold sm:text-5xl">{{ brand('tagline') }}</h1>
            <p class="mt-5 max-w-2xl text-lg text-ink-muted">{{ brand('description') }}</p>

            @if (page_exists('/search'))
                <form action="{{ url('/search') }}" method="get" role="search" class="mt-8 flex max-w-2xl gap-2">
                    <label for="home-q" class="sr-only">Search researchers, institutions, journals and publications</label>
                    <input id="home-q" name="q" type="search" maxlength="200" placeholder="Search researchers, institutions, journals, publications"
                           class="w-full rounded-md border border-line bg-paper px-4 py-3 text-base">
                    <button type="submit" class="btn-secondary px-5">Search</button>
                </form>
            @endif

            <div class="mt-8 flex flex-wrap gap-3">
                @if (settings('registration.open'))
                    <a href="{{ url('/join') }}" class="btn-primary px-6 py-3 text-base">Join free</a>
                @endif
                <a href="{{ url('/membership') }}" class="btn-secondary px-6 py-3 text-base">How membership works</a>
            </div>
            </div>
            <x-art.certificate class="mx-auto h-auto w-full max-w-lg drop-shadow-md" />
        </div>
    </section>

    {{-- Platform statistics: live counts, shown only above the admin threshold (never invented). --}}
    @if (! empty($stats))
        <section class="border-b border-line" aria-label="Platform statistics">
            <dl class="container-page grid grid-cols-2 gap-6 py-8 sm:grid-cols-3">
                @foreach ($stats as $label => $value)
                    <div>
                        <dt class="eyebrow">{{ $label }}</dt>
                        <dd class="mt-1 font-serif text-3xl font-semibold">{{ number_format($value) }}</dd>
                    </div>
                @endforeach
            </dl>
        </section>
    @endif

    {{-- Who it is for (PRD 2.1 / 2.2) --}}
    <section class="container-page py-16" aria-labelledby="who">
        <h2 id="who" class="text-2xl font-semibold">Who can join</h2>
        <div class="mt-8 grid gap-6 sm:grid-cols-2 lg:grid-cols-4">
            <div class="card">
                <x-icon name="microscope" class="mb-3 size-8 text-brand" />
                <h3 class="text-lg font-semibold">Researchers</h3>
                <p class="mt-2 text-sm text-ink-muted">Research scholars, doctoral and postdoctoral researchers, scientists and independent researchers.</p>
            </div>
            <div class="card">
                <x-icon name="school" class="mb-3 size-8 text-brand" />
                <h3 class="text-lg font-semibold">Educators</h3>
                <p class="mt-2 text-sm text-ink-muted">Professors, lecturers, teachers, faculty, supervisors, mentors and academic librarians.</p>
            </div>
            <div class="card">
                <x-icon name="building-bank" class="mb-3 size-8 text-brand" />
                <h3 class="text-lg font-semibold">Institutions</h3>
                <p class="mt-2 text-sm text-ink-muted">Universities, colleges, schools, research institutes, laboratories and academic societies.</p>
            </div>
            <div class="card">
                <x-icon name="books" class="mb-3 size-8 text-brand" />
                <h3 class="text-lg font-semibold">Journals &amp; publishers</h3>
                <p class="mt-2 text-sm text-ink-muted">Academic journals and publishers, each treated equally, with no preferred or promoted publisher.</p>
            </div>
        </div>
        <p class="mt-6 text-sm text-ink-muted">One account can hold several roles. A professor can also be a supervisor, editor and peer reviewer.</p>
    </section>

    {{-- How membership works (PRD 4.2) --}}
    <section class="border-y border-line bg-paper-alt" aria-labelledby="how">
        <div class="container-page py-16">
            <h2 id="how" class="text-2xl font-semibold">How membership works</h2>
            <ol data-animate class="mt-8 grid gap-6 sm:grid-cols-2 lg:grid-cols-4">
                <li class="card relative" style="--step:0"><x-art.scene name="register" class="mb-4 h-24 w-auto" /><p class="eyebrow">Step 1</p><h3 class="mt-2 font-semibold">Register free</h3><p class="mt-2 text-sm text-ink-muted">Create an account and choose your academic roles.</p></li>
                <li class="card relative" style="--step:1"><span aria-hidden="true" class="grow absolute -left-6 top-16 hidden h-0.5 w-6 bg-brand lg:block"></span><x-art.scene name="email" class="mb-4 h-24 w-auto" /><p class="eyebrow">Step 2</p><h3 class="mt-2 font-semibold">Verify your e-mail</h3><p class="mt-2 text-sm text-ink-muted">Your permanent {{ id_label() }} is issued.</p></li>
                <li class="card relative" style="--step:2"><span aria-hidden="true" class="grow absolute -left-6 top-16 hidden h-0.5 w-6 bg-brand lg:block"></span><x-art.scene name="certificate" class="mb-4 h-24 w-auto" /><p class="eyebrow">Step 3</p><h3 class="mt-2 font-semibold">Get your certificate</h3><p class="mt-2 text-sm text-ink-muted">A digital certificate with a QR code that anyone can check.</p></li>
                <li class="card relative" style="--step:3"><span aria-hidden="true" class="grow absolute -left-6 top-16 hidden h-0.5 w-6 bg-brand lg:block"></span><x-art.scene name="profile" class="mb-4 h-24 w-auto" /><p class="eyebrow">Step 4</p><h3 class="mt-2 font-semibold">Build your profile</h3><p class="mt-2 text-sm text-ink-muted">Add affiliations and publications, and choose who sees each section.</p></li>
            </ol>
        </div>
    </section>

    {{-- Verification & principles --}}
    <section class="container-page grid gap-10 py-16 lg:grid-cols-2">
        <div aria-labelledby="verify">
            <h2 id="verify" class="text-2xl font-semibold">Verification you can check</h2>
            <p class="mt-4 text-ink-muted">Verification is evidence-based and specific to each claim. A badge shows exactly what was confirmed, such as an affiliation or a degree, how it was confirmed and when. One check never implies the rest of a profile is verified, and self-reported details are labelled as such.</p>
            <p class="mt-4 text-sm text-ink-subtle">Membership confirms registration with this network. It does not certify academic qualifications, professional licensing, institutional accreditation or research quality.</p>
            <figure class="card mt-6">
                <figcaption class="eyebrow">Example profile</figcaption>
                <ul class="mt-3 divide-y divide-line text-sm">
                    <li class="flex flex-wrap items-center justify-between gap-2 pb-3">
                        <div><p class="font-semibold">Lecturer, Example University</p><p class="text-ink-muted">Affiliation</p></div>
                        <p class="inline-flex items-center gap-1.5 rounded-full border border-ok px-2.5 py-0.5 text-xs text-ok"><x-icon name="circle-check" class="size-4" />Email at example.edu confirmed, March 2026</p>
                    </li>
                    <li class="flex flex-wrap items-center justify-between gap-2 pt-3">
                        <div><p class="font-semibold">PhD, Example Institute</p><p class="text-ink-muted">Qualification</p></div>
                        <p class="rounded-full border border-line px-2.5 py-0.5 text-xs text-ink-muted">Self-reported</p>
                    </li>
                </ul>
            </figure>
        </div>
        <div aria-labelledby="never">
            <h2 id="never" class="text-2xl font-semibold">What we never do</h2>
            <ul class="mt-4 space-y-2 text-ink-muted">
                <li>• Charge for membership, profiles or verification badges.</li>
                <li>• Sell impact factors, rankings or "indexing" to journals.</li>
                <li>• Show invented statistics, metrics or testimonials.</li>
                <li>• Give paying organizations or any publisher preferential visibility.</li>
                <li>• Publish your e-mail, phone number, messages or verification documents.</li>
            </ul>
        </div>
    </section>

    @if (settings('registration.open'))
    <section class="border-t border-line bg-paper-alt">
        <div class="container-page flex flex-col items-start gap-4 py-10 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="text-xl font-semibold">Join {{ brand('name') }}</h2>
                <p class="mt-1 text-sm text-ink-muted">Free core membership, now and in the future.</p>
            </div>
            <a href="{{ url('/join') }}" class="btn-primary px-6 py-3">Join free</a>
        </div>
    </section>
    @endif
@endsection
