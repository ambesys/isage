@extends('layouts.public', ['title' => 'Supporting membership', 'description' => 'An optional way to support this network, with a discount on publication fees at partner journals. Core membership stays free.', 'robots' => $preview ? 'noindex,nofollow' : null, 'tinted' => true])

@section('content')
    <div class="container-page py-8 sm:py-10">
        <x-layout.columns>
            <div class="card sm:p-8">
                <nav aria-label="Breadcrumb" class="text-sm text-ink-subtle"><a href="{{ url('/') }}" class="underline">Home</a> / Supporting membership</nav>
                @if ($preview)
                    <p role="note" class="mt-4 max-w-reading rounded-md border-l-4 border-warn bg-paper-alt px-4 py-3 text-sm">Preview for staff. Visitors cannot see this page. It opens when it is switched on in the settings and at least one partner journal is listed.</p>
                @endif
                <h1 class="mt-3 text-4xl font-semibold">Supporting membership</h1>
                <p class="mt-3 max-w-reading text-lg text-ink-muted">Help to run {{ brand('name') }}, and pay less when you publish in a partner journal. It is optional.</p>
                <ul class="mt-8 grid gap-4 sm:grid-cols-2">
                    @foreach ($plans as $plan)
                        <li class="rounded-md border border-line p-5">
                            <h2 class="text-xl font-semibold">{{ $plan['name'] }}</h2>
                            <p class="mt-1 text-3xl font-semibold text-brand">US${{ $plan['price'] }}</p>
                            <p class="mt-1 text-sm text-ink-muted">{{ $plan['key'] === 'life' ? 'Paid once. No further payments.' : 'For 12 months. It does not renew by itself.' }}</p>
                        </li>
                    @endforeach
                </ul>
                @unless ($preview)
                    <a href="{{ route('app.supporter') }}" class="btn-primary mt-6">{{ auth()->check() ? 'Become a supporter' : 'Sign in to become a supporter' }}</a>
                @endunless
                <h2 class="mt-10 text-2xl font-semibold">What you get</h2>
                <p class="mt-2 max-w-reading">A personal discount code for the publication fees of our <a href="{{ route('partners') }}" class="text-brand underline">partner journals</a>. The list shows each journal's discount, conditions and last day.</p>
                <h2 class="mt-8 text-2xl font-semibold">What it does not change</h2>
                <p class="mt-2 max-w-reading">Your profile, {{ id_label() }}, certificate and checks are free, with or without support. Supporting gives no check mark, no better place in lists or search, no faster check and no better chance that a journal accepts your work.</p>
                <h2 class="mt-8 text-2xl font-semibold">Refunds and what "life" means</h2>
                <ul class="mt-2 max-w-reading list-disc space-y-1.5 pl-5">
                    <li>You get a full refund if you ask within 14 days of paying and have not used the discount. Your legal rights stay as they are.</li>
                    <li>"Life" means for as long as {{ brand('name') }} runs, at the journals that are partners at the time.</li>
                    <li>Journals can join, change their offer or leave. We cannot promise that a particular journal stays.</li>
                </ul>
                <p class="mt-3 text-sm"><a href="{{ url('/terms') }}#supporting-membership" class="text-brand underline">Read the terms</a></p>
            </div>
            <x-slot:aside>
                <section class="card">
                    <h2 class="text-xl font-semibold">How it works</h2>
                    <ol class="mt-3 list-decimal space-y-1.5 pl-5 text-sm">
                        <li>Sign in and pay with PayPal.</li>
                        <li>Enter the transaction ID from PayPal's e-mail.</li>
                        <li>Our staff check it. Your code then appears on your supporter page.</li>
                        <li>Give the code to the journal when you pay its fee.</li>
                    </ol>
                </section>
                <section class="card">
                    <h2 class="eyebrow">Your data</h2>
                    <p class="mt-2 text-sm">A journal that checks your code learns only whether it is valid, and the discount. We do not see your card or bank details.</p>
                </section>
            </x-slot:aside>
        </x-layout.columns>
    </div>
@endsection
