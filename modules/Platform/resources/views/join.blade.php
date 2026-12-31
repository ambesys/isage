@extends('layouts.public', ['title' => 'Join free', 'description' => 'Join free as an individual researcher or educator, or register your academic organization.'])

@section('content')
    <div class="container-page py-12 sm:py-16">
        <x-art.beside name="join">
        <h1 class="text-4xl font-semibold">Join {{ brand('name') }}</h1>
        <p class="mt-3 max-w-reading text-lg text-ink-muted">Core membership is free, now and in the future.</p>
        </x-art.beside>
        @if (auth()->guest() && is_array(session('personal_invitation')))
            <p class="card mt-6 max-w-reading" role="status"><strong>{{ session('personal_invitation')['name'] }}</strong> invited you to join.</p>
        @endif
        @auth
            <div class="card mt-6 max-w-reading" role="status">
                <p class="font-semibold">You already have an account.</p>
                <p class="mt-1 text-ink-muted">You are signed in as {{ auth()->user()->name }}. To create an account for someone else, sign out first.</p>
                <div class="mt-4 flex flex-wrap gap-3">
                    <a href="{{ url('/app') }}" class="btn-primary">Open my dashboard</a>
                    <form method="POST" action="{{ route('logout') }}">@csrf<button type="submit" class="btn-secondary">Sign out</button></form>
                </div>
            </div>
        @endauth
        @unless (settings('registration.open'))
            <p class="card mt-6 max-w-reading" role="status">Sign-ups are closed at the moment. If you already have an account, you can <a href="{{ route('login') }}" class="font-semibold text-brand underline">sign in</a>.</p>
        @endunless

        <div class="mt-10 grid gap-6 md:grid-cols-2">
            <div class="card flex flex-col">
                <x-art.picture name="desk" class="mb-4 h-32 w-auto self-start" />
                <h2 class="text-2xl font-semibold">Individual</h2>
                <p class="mt-2 text-ink-muted">Researchers, scholars, educators, editors, reviewers, librarians and students.</p>
                <ul class="mt-4 space-y-1 text-sm text-ink-muted">
                    <li>• An academic profile with a public address</li>
                    <li>• Several academic roles on one account</li>
                    <li>• Control over who sees each section of your profile</li>
                    <li>• A permanent {{ id_label() }} and a certificate anyone can check</li>
                </ul>
                <p class="mt-4 text-sm text-ink-muted">No organization? You are welcome. See <a href="{{ url('/independent-scholars') }}" class="font-semibold text-brand underline">how independent scholars can verify</a>.</p>
                @if (settings('registration.open') && auth()->guest())
                    <a href="{{ route('register') }}" class="btn-primary mt-6 self-start px-6 py-3">Join as an individual</a>
                @endif
            </div>
            <div class="card flex flex-col">
                <x-art.picture name="campus" class="mb-4 h-32 w-auto self-start" />
                <h2 class="text-2xl font-semibold">Organization</h2>
                <p class="mt-2 text-ink-muted">Universities, colleges, institutes, laboratories, societies, journals and publishers.</p>
                <ul class="mt-4 space-y-1 text-sm text-ink-muted">
                    <li>• An official organization profile</li>
                    <li>• Several authorised representatives</li>
                    <li>• Departments and affiliated members</li>
                    <li>• Reviewed before publication, to prevent impersonation</li>
                </ul>
                <a href="{{ route('join.organization') }}" class="btn-secondary mt-6 self-start px-6 py-3">Register an organization</a>
            </div>
        </div>
    </div>
@endsection
