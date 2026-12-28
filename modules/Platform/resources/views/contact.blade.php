@extends('layouts.public', ['title' => 'Contact', 'description' => 'Contact the team about membership, verification, organization profiles or privacy.', 'tinted' => true])

@section('content')
    <div class="container-page py-8 sm:py-10">
        <x-layout.columns>
        <div class="card sm:p-10"><div class="max-w-form">
            <h1 class="text-4xl font-semibold">Contact</h1>
            <p class="mb-8 mt-3 text-ink-muted">For membership, verification, organization profiles, privacy requests or reports of impersonation.</p>
            <x-flash />
            <form method="POST" action="{{ route('contact.store') }}" class="space-y-5">
                @csrf
                <div class="grid gap-5 sm:grid-cols-2">
                    <x-form.field name="name" label="Your name" required autocomplete="name" :value="auth()->user()?->name" />
                    <x-form.field name="email" label="E-mail for our reply" type="email" required autocomplete="email" />
                </div>
                <div class="space-y-1">
                    <label for="f-category" class="block text-sm font-medium">Topic</label>
                    <select id="f-category" name="category" class="block w-full rounded-md border border-line bg-paper px-3 py-2 text-sm">
                        @foreach ($categories as $key => $label)
                            <option value="{{ $key }}" @selected(old('category', $topic) === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <x-form.field name="subject" label="Subject" required :value="$page ? 'Problem with the page '.$page : null" />
                <x-form.field name="body" label="Message" type="textarea" required />
                <x-form.bot-protection />
                <button type="submit" class="btn-primary px-6">Send message</button>
            </form>
        </div></div>
        <x-slot:aside>
            <x-art.picture name="contact" class="hidden h-auto w-full lg:block" />
            <section class="card">
                <h2 class="eyebrow">Quick answers</h2>
                <ul class="mt-2 text-sm">
                    @foreach (['Check a certificate' => '/verify', 'How membership works' => '/membership', 'How we verify' => '/verification-policy', 'Your data and privacy' => '/privacy'] as $text => $href)
                        <li><a href="{{ url($href) }}" class="block py-1 text-brand underline">{{ $text }}</a></li>
                    @endforeach
                </ul>
            </section>
            <section class="card">
                <h2 class="eyebrow">Reporting impersonation</h2>
                <p class="mt-2 text-sm text-ink-muted">Send the address of the profile and say who it pretends to be. Please do not send identity documents through this form.</p>
            </section>
            <section class="card">
                <h2 class="eyebrow">By e-mail</h2>
                <p class="mt-2 break-words text-sm"><a href="mailto:{{ settings('contact.public_email') }}" class="text-brand underline">{{ settings('contact.public_email') }}</a></p>
            </section>
        </x-slot:aside>
        </x-layout.columns>
    </div>
@endsection
