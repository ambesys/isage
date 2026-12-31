@extends('layouts.public', ['jsonLd' => $jsonLd])

@section('content')
    {{-- Hero. The search box stands half on the next section. --}}
    <section class="overflow-hidden bg-brand text-white">
        <div class="container-page relative grid items-center gap-8 pb-28 pt-10 sm:pt-14 lg:grid-cols-[3fr_2fr]">
            <div>
                <p class="eyebrow text-white/80">{{ $text['hero_label'] }}</p>
                <h1 class="mt-3 max-w-3xl text-4xl font-semibold leading-tight text-white sm:text-5xl lg:text-6xl">{{ brand('tagline') }}</h1>
                <p class="mt-4 max-w-2xl text-lg text-white/85">{{ brand('description') }}</p>
                <div class="mt-7 flex flex-wrap gap-3">
                    @if (settings('registration.open'))
                        <a href="{{ url('/join') }}" class="btn-light px-6 py-3 text-base">Join free</a>
                    @endif
                    <a href="{{ url('/membership') }}" class="btn-outline-light px-6 py-3 text-base">How membership works</a>
                </div>
                {{-- Live counts, shown only above the admin threshold (never invented). --}}
                @if (! empty($stats))
                    <dl class="mt-6 flex flex-wrap gap-x-6 gap-y-1 text-sm text-white/85" aria-label="Platform statistics">
                        @foreach ($stats as $label => $value)
                            <div class="flex items-baseline gap-1.5"><dd class="order-first font-serif text-lg font-semibold text-white">{{ number_format($value) }}</dd><dt>{{ $label }}</dt></div>
                        @endforeach
                    </dl>
                @endif
            </div>
            {{-- resources/js/globe.js turns this into a moving globe. Lit countries are real; without the script the drawing stays. --}}
            <div class="group/globe relative mx-auto hidden w-full max-w-md lg:block" @if ($countries) data-globe data-map="{{ asset('images/home/world.json') }}?v=1" data-countries="{{ implode(',', array_keys($countries)) }}" @endif>
                <img src="{{ asset('images/home/globe.svg') }}" alt="" width="500" height="500" class="h-auto w-full group-[.is-ready]/globe:hidden">
                @if ($countries)
                    <div class="hidden group-[.is-ready]/globe:block">
                        <canvas class="aspect-square w-full cursor-grab active:cursor-grabbing" aria-hidden="true"></canvas>
                        <div class="flex items-center justify-center gap-2 text-sm text-white/85">
                            <button type="button" class="flex size-11 items-center justify-center rounded-full hover:bg-white/10" aria-label="Stop the globe">
                                <svg data-when="playing" viewBox="0 0 24 24" class="size-4" fill="currentColor" aria-hidden="true"><path d="M7 5h3v14H7zM14 5h3v14h-3z"/></svg>
                                <svg data-when="stopped" viewBox="0 0 24 24" class="size-4" fill="currentColor" aria-hidden="true"><path d="M8 5l11 7-11 7z"/></svg>
                            </button>
                            <p>Lit in gold: where our members are<span class="sr-only">: {{ implode(', ', $countries) }}</span></p>
                        </div>
                    </div>
                @endif
            </div>
        </div>
    </section>

    @if (page_exists('/search'))
        <div class="container-page relative -mt-16">
            <section class="card grid gap-5 p-5 shadow-lg sm:p-6 lg:grid-cols-[2fr_1fr] lg:gap-8" aria-labelledby="find">
                <form action="{{ url('/search') }}" method="get" role="search">
                    <h2 id="find" class="text-xl font-semibold">Search the network</h2>
                    <fieldset class="mt-3 flex flex-wrap gap-2 text-sm">
                        <legend class="sr-only">What to look for</legend>
                        @foreach (['' => 'All', 'people' => 'People', 'organizations' => 'Institutions & journals', 'publications' => 'Publications'] as $type => $label)
                            <label class="cursor-pointer rounded-full border border-line px-3 py-1.5 hover:border-brand has-checked:border-brand has-checked:bg-brand has-checked:text-white has-focus-visible:outline-3 has-focus-visible:outline-offset-2 has-focus-visible:outline-brand">
                                <input type="radio" name="type" value="{{ $type }}" class="sr-only" @checked($type === '')>{{ $label }}
                            </label>
                        @endforeach
                    </fieldset>
                    <div class="mt-3 flex gap-2">
                        <label for="home-q" class="sr-only">Name, subject or title</label>
                        <input id="home-q" name="q" type="search" maxlength="200" placeholder="Name, subject or title" class="w-full min-w-0 rounded-md border border-line bg-paper px-4 py-2.5 text-base">
                        <button type="submit" class="btn-primary shrink-0 px-5">Search</button>
                    </div>
                </form>
                <form action="{{ route('verify.form') }}" method="get" class="border-line max-lg:border-t max-lg:pt-5 lg:border-l lg:pl-8">
                    <h2 class="text-xl font-semibold"><label for="home-id">Check a member or certificate</label></h2>
                    <p id="home-id-help" class="mt-3 text-sm text-ink-muted">Enter the {{ id_label() }} or the code on the certificate.</p>
                    <div class="mt-3 flex gap-2">
                        <input id="home-id" name="id" required maxlength="200" autocomplete="off" autocapitalize="characters" spellcheck="false" aria-describedby="home-id-help" class="w-full min-w-0 rounded-md border border-line bg-paper px-3 py-2.5 font-mono text-base uppercase">
                        <button type="submit" class="btn-secondary shrink-0">Check</button>
                    </div>
                </form>
            </section>
        </div>
    @endif

    {{-- Who it is for (PRD 2.1 / 2.2) --}}
    <section class="container-page py-12" aria-labelledby="who">
        <h2 id="who" class="text-2xl font-semibold sm:text-3xl">Who can join</h2>
        <div class="mt-6 grid grid-cols-2 gap-x-4 gap-y-6 sm:gap-x-6 lg:grid-cols-4">
            <div>
                <x-art.picture name="researchers" class="mb-3 h-auto w-full" />
                <h3 class="border-t-2 border-accent pt-3 text-lg font-semibold">Researchers</h3>
                <p class="mt-1 text-sm text-ink-muted">{{ $text['researchers'] }}</p>
            </div>
            <div>
                <x-art.picture name="teach" class="mb-3 h-auto w-full" />
                <h3 class="border-t-2 border-accent pt-3 text-lg font-semibold">Educators</h3>
                <p class="mt-1 text-sm text-ink-muted">{{ $text['educators'] }}</p>
            </div>
            <div>
                <x-art.picture name="campus" class="mb-3 h-auto w-full" />
                <h3 class="border-t-2 border-accent pt-3 text-lg font-semibold">Institutions</h3>
                <p class="mt-1 text-sm text-ink-muted">{{ $text['institutions'] }}</p>
            </div>
            <div>
                <x-art.picture name="journals" class="mb-3 h-auto w-full" />
                <h3 class="border-t-2 border-accent pt-3 text-lg font-semibold">Journals &amp; publishers</h3>
                <p class="mt-1 text-sm text-ink-muted">{{ $text['journals'] }}</p>
            </div>
        </div>
        <p class="mt-6 text-sm text-ink-muted">{{ $text['roles_note'] }}</p>
    </section>

    {{-- How membership works (PRD 4.2), each step with a small example --}}
    @php($qr = \Modules\Platform\Support\SampleQr::make(url('/verify')))
    <section class="bg-paper-alt" aria-labelledby="how">
        <div class="container-page py-12">
            <h2 id="how" class="text-2xl font-semibold sm:text-3xl">How membership works</h2>
            <ol data-animate class="mt-6 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ([['Register free', 'Create an account and choose your academic roles.'], ['Verify your e-mail', 'Your permanent '.id_label().' is issued.'], ['Get your certificate', 'A digital certificate with a QR code that anyone can check.'], ['Build your profile', 'Add affiliations and publications, and choose who sees each section.']] as $n => [$step, $about])
                    <li class="flex flex-col" style="--step:{{ $n }}">
                        <div class="flex items-center gap-3" aria-hidden="true">
                            <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-brand font-serif font-semibold text-white">{{ $n + 1 }}</span>
                            <span @class(['h-0.5 w-full', 'grow bg-accent' => ! $loop->last])></span>
                        </div>
                        <h3 class="mt-3 text-lg font-semibold">{{ $step }}</h3>
                        <p class="mt-1 text-sm text-ink-muted">{{ $about }}</p>
                        <div class="card mt-3 flex min-h-28 flex-1 flex-col justify-center gap-2 p-4 text-sm" role="img" aria-label="Example">
                            @switch($n)
                                @case(0)
                                    @foreach (['Researcher' => true, 'Lecturer' => true, 'Peer reviewer' => false] as $role => $on)
                                        <p class="flex items-center gap-2"><span @class(['flex size-4 items-center justify-center rounded border', 'border-secondary bg-secondary text-white' => $on, 'border-ink-subtle' => ! $on])>@if ($on)<x-icon name="check" class="size-3" />@endif</span>{{ $role }}</p>
                                    @endforeach
                                    @break
                                @case(1)
                                    <p class="text-xs text-ink-subtle">{{ id_label() }}</p>
                                    <p class="font-mono text-lg font-semibold text-brand">SAM-PLE-000</p>
                                    <p class="flex items-center gap-1.5 text-xs text-ok"><x-icon name="circle-check" class="size-4" />E-mail confirmed</p>
                                    @break
                                @case(2)
                                    <div class="flex items-center gap-3"><svg viewBox="0 0 {{ $qr['size'] }} {{ $qr['size'] }}" class="size-18 shrink-0" aria-hidden="true"><path d="{{ $qr['path'] }}" fill="var(--color-ink)" shape-rendering="crispEdges"/></svg><p class="text-ink-muted">Scan it to see today's status</p></div>
                                    @break
                                @default
                                    @foreach (['Publications' => ['world', 'Everyone'], 'Education' => ['users', 'Members'], 'Phone' => ['user', 'Only me']] as $section => [$icon, $who])
                                        <p class="flex items-center justify-between gap-2"><span>{{ $section }}</span><span class="flex items-center gap-1 text-xs text-ink-muted"><x-icon :name="$icon" class="size-4" />{{ $who }}</span></p>
                                    @endforeach
                            @endswitch
                        </div>
                    </li>
                @endforeach
            </ol>
        </div>
    </section>

    {{-- The certificate --}}
    <section class="container-page grid items-center gap-8 py-12 lg:grid-cols-2 lg:gap-14" aria-labelledby="verify">
        <x-art.certificate class="mx-auto h-auto w-full max-w-xl drop-shadow-lg" />
        <div>
            <h2 id="verify" class="text-2xl font-semibold sm:text-3xl">Verification you can check</h2>
            <p class="mt-3 text-ink-muted">{{ $text['verification'] }}</p>
            <div class="mt-5 flex flex-wrap gap-3">
                <a href="{{ route('verify.show', 'SAMPLE') }}" class="btn-primary">Try it with a sample certificate</a>
                <a href="{{ url('/verification-policy') }}" class="btn-secondary">How we verify</a>
            </div>
            <p class="mt-5 text-sm text-ink-subtle">Membership confirms registration with this network. It does not certify academic qualifications, professional licensing, institutional accreditation or research quality.</p>
        </div>
    </section>

    {{-- Principles --}}
    <section class="bg-paper-alt" aria-labelledby="never">
        <div class="container-page grid gap-6 py-12 lg:grid-cols-[1fr_2fr] lg:gap-12">
            <h2 id="never" class="text-2xl font-semibold sm:text-3xl">What we never do</h2>
            <ul class="divide-y divide-line border-y border-line">
                @foreach (array_filter(array_map('trim', explode("\n", $text['never']))) as $item)
                    <li class="flex items-start gap-3 py-3 text-lg"><x-icon name="circle-x" class="mt-0.5 size-6 shrink-0 text-bad" />{{ $item }}</li>
                @endforeach
            </ul>
        </div>
    </section>

    @if (settings('registration.open'))
        <section class="container-page py-12" aria-labelledby="join">
            <div class="grid items-center gap-8 rounded-xl bg-brand p-7 text-white sm:p-10 lg:grid-cols-[1fr_1fr_auto]">
                <div>
                    <h2 id="join" class="text-2xl font-semibold text-white sm:text-3xl">Join {{ brand('name') }}</h2>
                    <p class="mt-2 text-white/85">{{ $text['join_text'] }}</p>
                </div>
                <ul class="space-y-2 text-sm">
                    @foreach (['A permanent '.id_label(), 'A certificate that anyone can check', 'A profile page with your own address', 'You choose who sees each section'] as $benefit)
                        <li class="flex items-center gap-2"><x-icon name="circle-check" class="size-5 shrink-0" />{{ $benefit }}</li>
                    @endforeach
                </ul>
                <a href="{{ url('/join') }}" class="btn-light px-6 py-3 text-base">Join free</a>
            </div>
        </section>
    @endif
@endsection
