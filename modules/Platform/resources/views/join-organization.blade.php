@extends('layouts.public', ['title' => 'Register an organization', 'description' => 'How academic organizations, journals and publishers create an official, reviewed profile.', 'tinted' => true])

@section('content')
    <div class="container-page py-8 sm:py-10">
        <x-layout.columns>
            <div class="card sm:p-10"><div class="max-w-reading">
        <h1 class="text-4xl font-semibold">Register an organization</h1>
        <p class="mt-3 text-lg text-ink-muted">Organization profiles are managed by named, authorised people, so that nobody can take control of an organization simply by typing its name.</p>

        <ol class="mt-10 space-y-6">
            <li class="border-t border-line pt-6"><x-icon name="user-plus" class="mb-3 size-8 text-brand" /><p class="eyebrow">Step 1</p><h2 class="mt-1 text-xl font-semibold">Create your personal account</h2><p class="mt-2 text-sm text-ink-muted">Every representative uses their own individual account. Organizations do not share passwords.</p></li>
            <li class="border-t border-line pt-6"><x-icon name="file-text" class="mb-3 size-8 text-brand" /><p class="eyebrow">Step 2</p><h2 class="mt-1 text-xl font-semibold">Submit the organization</h2><p class="mt-2 text-sm text-ink-muted">Give the official name, type, country and website, and your position. A work e-mail address on the organization's domain helps the review.</p></li>
            <li class="border-t border-line pt-6"><x-icon name="clipboard-check" class="mb-3 size-8 text-brand" /><p class="eyebrow">Step 3</p><h2 class="mt-1 text-xl font-semibold">Review</h2><p class="mt-2 text-sm text-ink-muted">Our staff review the request. Until it is approved, the organization profile is not public and you have no control over it. Once approved, you become its owner and can add other representatives.</p></li>
        </ol>

            </div></div>
            <x-slot:aside>
            <x-art.picture name="campus" class="hidden h-auto w-full lg:block" />
                <section class="card">
                    <h2 class="text-xl font-semibold">Start here</h2>
        <div class="mt-4 flex flex-col items-start gap-3">
            @auth
                <a href="{{ route('app.organizations.create') }}" class="btn-primary px-6 py-3">Submit an organization</a>
            @else
                @if (settings('registration.open'))
                    <a href="{{ route('register') }}" class="btn-primary px-6 py-3">Create your personal account</a>
                @endif
                <a href="{{ route('login') }}" class="btn-secondary px-6 py-3">I already have an account</a>
            @endauth
        </div>
                </section>
                <section class="card">
                    <h2 class="eyebrow">Have ready</h2>
                    <ul class="mt-3 list-disc space-y-1.5 pl-5 text-sm text-ink-muted"><li>The official name, type and country</li><li>The website</li><li>Your position there</li><li>A work e-mail address, if you have one</li></ul>
                </section>
            </x-slot:aside>
        </x-layout.columns>
    </div>
@endsection
