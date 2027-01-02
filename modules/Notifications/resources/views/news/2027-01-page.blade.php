@extends('layouts.public', ['title' => $title.' 2027', 'description' => 'New Year wishes to our members, and how to add a membership to LinkedIn, share it and invite colleagues.', 'canonical' => route('news.show', '2027-01'), 'robots' => 'noindex,follow', 'tinted' => true])

@section('content')
    <div class="container-page max-w-3xl py-8 sm:py-10">
        <article class="overflow-hidden rounded-card border border-line bg-paper shadow-card">
            <header class="border-b-4 border-accent bg-brand px-6 pt-8 text-center text-white">
                <p class="text-sm font-semibold tracking-widest text-white/85 uppercase">January 2027</p>
                <h1 class="mt-2 text-4xl font-semibold text-white!">{{ $title }}</h1>
                <img src="{{ asset('images/news/2027-01-map.png') }}" alt="World map with the countries that our members show on their public profiles" width="1200" height="520" class="mt-4 w-full">
            </header>
            <div class="divide-y divide-line px-6 sm:px-10">
                <p class="py-7 text-ink-muted">Thank you to everyone who joined {{ brand('name') }} in its first weeks. As we welcome 2027, we wish you a year filled with meaningful discoveries, inspiring collaborations, supportive academic communities, and success in all that you do.</p>
                <section id="linkedin" class="scroll-mt-24 py-7">
                    <h2 class="text-2xl font-semibold">Add your {{ brand('name') }} membership to LinkedIn</h2>
                    <p class="mt-2 text-ink-muted">Make your membership visible on your professional profile. It appears under "Licenses &amp; certifications", with a link where anyone can check your certificate.</p>
                    <ol class="mt-4 list-decimal space-y-1.5 pl-5 marker:font-semibold marker:text-brand">
                        <li>Sign in and open <strong>Membership &amp; certificates</strong>.</li>
                        <li>Choose <strong>Add credential to LinkedIn</strong>. LinkedIn opens in a new window.</li>
                        <li>Check the details and save them on LinkedIn.</li>
                    </ol>
                    <a href="{{ url('/app/membership') }}" data-track="news_membership" class="btn-primary mt-5">Add membership to LinkedIn</a>
                </section>
                <section id="share" class="scroll-mt-24 py-7">
                    <h2 class="text-2xl font-semibold">Tell your network</h2>
                    <p class="mt-2 text-ink-muted">On the same page, <strong>Share a post</strong> gives you a ready text and a picture of your certificate for LinkedIn, Facebook, X or WhatsApp. Change the words as you like. Nothing is posted until you post it yourself.</p>
                    <a href="{{ url('/app/membership') }}" data-track="news_share" class="btn-secondary mt-5">Share your membership</a>
                </section>
                <section id="invite" class="scroll-mt-24 py-7">
                    <h2 class="text-2xl font-semibold">Invite a colleague</h2>
                    <p class="mt-2 text-ink-muted">Academic communities grow when scholars support one another. Every member has an invitation link. Share yours with a researcher, educator or student who would like to join. We never ask you for their e-mail addresses.</p>
                    <a href="{{ url('/app#invite') }}" data-track="news_invite" class="btn-secondary mt-5">Get my invitation link</a>
                </section>
                @guest
                    <section class="py-7">
                        <h2 class="text-2xl font-semibold">Not a member yet?</h2>
                        <a href="{{ url('/join') }}" data-track="news_join" class="btn-primary mt-4">Join free</a>
                    </section>
                @endguest
            </div>
        </article>
    </div>
@endsection
