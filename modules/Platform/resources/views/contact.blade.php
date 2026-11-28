@extends('layouts.public', ['title' => 'Contact', 'description' => 'Contact the team about membership, verification, organization profiles or privacy.'])

@section('content')
    <div class="container-page max-w-2xl py-16">
        <h1 class="text-4xl font-semibold">Contact</h1>
        <p class="mt-3 text-ink-muted">For membership, verification, organization profiles, privacy requests or reports of impersonation.</p>
        <div class="card mt-8">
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
                            <option value="{{ $key }}" @selected(old('category') === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <x-form.field name="subject" label="Subject" required />
                <x-form.field name="body" label="Message" type="textarea" required />
                <x-form.bot-protection />
                <button type="submit" class="btn-primary px-6">Send message</button>
            </form>
        </div>
    </div>
@endsection
