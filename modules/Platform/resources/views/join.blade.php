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

        @php($canJoin = settings('registration.open') && auth()->guest())
        <div class="mt-10 grid items-start gap-6 lg:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]">
            <section class="rounded-lg bg-brand p-6 text-white sm:p-8" aria-labelledby="join-individual">
                <h2 id="join-individual" class="text-2xl font-semibold text-white">As an individual</h2>
                <p class="mt-2 text-white/85">Researchers, scholars, educators, editors, reviewers, librarians and students.</p>
                <div class="mt-6 grid items-center gap-6 sm:grid-cols-2">
                    <div>
                        @if ($canJoin)
                            {{-- No form: the name stays in the browser until the visitor registers. --}}
                            <div class="space-y-3">
                                <div><label for="try-given" class="block text-sm font-medium">Given name(s)</label><input id="try-given" name="given_name" maxlength="100" autocomplete="given-name" class="mt-1 block w-full rounded-md border border-line bg-paper px-3 py-2 text-sm text-ink"></div>
                                <div><label for="try-family" class="block text-sm font-medium">Family name</label><input id="try-family" name="family_name" maxlength="100" autocomplete="family-name" class="mt-1 block w-full rounded-md border border-line bg-paper px-3 py-2 text-sm text-ink"></div>
                            </div>
                            <a href="{{ route('register') }}" class="mt-5 block rounded-md bg-white px-6 py-3 text-center font-semibold text-brand hover:bg-paper-alt">Join as an individual</a>
                            <p class="mt-3 text-sm text-white/85">Free. It takes three short steps.</p>
                        @endif
                        <ul class="mt-4 space-y-1 text-sm text-white/85">
                            <li>• An academic profile with a public address</li>
                            <li>• Control over who sees each section</li>
                            <li>• A permanent {{ id_label() }} and a certificate anyone can check</li>
                        </ul>
                    </div>
                    <x-art.certificate :live="$canJoin" class="h-auto w-full drop-shadow-lg" />
                </div>
                <p class="mt-6 text-sm text-white/85">No organization? You are welcome. See <a href="{{ url('/independent-scholars') }}" class="font-semibold text-white underline">how independent scholars can verify</a>.</p>
            </section>
            <section class="card sm:p-8" aria-labelledby="join-organization">
                <x-art.picture name="campus" class="mb-4 h-32 w-auto self-start" />
                <h2 id="join-organization" class="text-2xl font-semibold">As an organization</h2>
                <p class="mt-2 text-ink-muted">Universities, colleges, institutes, laboratories, societies, journals and publishers.</p>
                <ul class="mt-4 space-y-1 text-sm text-ink-muted">
                    <li>• An official organization profile</li>
                    <li>• Several authorised representatives</li>
                    <li>• Departments and affiliated members</li>
                    <li>• Reviewed before publication, to prevent impersonation</li>
                </ul>
                <a href="{{ route('join.organization') }}" class="btn-secondary mt-6 inline-block px-6 py-3">Register an organization</a>
            </section>
        </div>

        <section class="mt-12" aria-labelledby="after-joining">
            <h2 id="after-joining" class="text-2xl font-semibold">What happens after you join</h2>
            <ol class="mt-5 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
                @foreach (['Confirm your e-mail' => 'Open the link we send you.', 'Get your '.id_label() => 'Your certificate is ready at the same time.', 'Complete your profile' => 'Add your work, or import it from ORCID or a résumé.', 'Verify what matters' => 'Optional. Checked items get a check mark.'] as $step => $text)
                    <li class="border-t-2 border-accent pt-3"><p class="text-sm font-semibold text-ink-muted">{{ $loop->iteration }}</p><h3 class="font-semibold">{{ $step }}</h3><p class="mt-1 text-sm text-ink-muted">{{ $text }}</p></li>
                @endforeach
            </ol>
        </section>
    </div>
@endsection
