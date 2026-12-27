@extends('layouts.auth', ['title' => 'Sign in'])
@section('heading', 'Sign in')
@section('form')
    <form method="POST" action="{{ route('login') }}" class="space-y-5">
        @csrf
        <x-form.field name="email" label="E-mail" type="email" required autocomplete="username" />
        <x-form.field name="password" label="Password" type="password" required autocomplete="current-password" />
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="remember" value="1"> Keep me signed in</label>
        <button type="submit" class="btn-primary w-full py-2.5">Sign in</button>
        <p class="text-center text-sm"><a href="{{ route('password.request') }}" class="text-brand underline">Forgot your password?</a></p>
    </form>
    @if ($google)
        <div class="mt-6 border-t border-line pt-6">
            <x-auth.google-button text="Sign in with Google" />
            <p class="mt-2 text-sm text-ink-muted">Google asks which account to use.@unless (settings('registration.open')) You need an account here already, because new sign-ups are closed at the moment.@endunless</p>
        </div>
    @endif
    @if ($orcid)
        <div class="mt-6 border-t border-line pt-6">
            <a href="{{ route('login.orcid') }}" rel="nofollow" class="btn-secondary w-full py-2.5">Sign in with ORCID</a>
            <p class="mt-2 text-sm text-ink-muted">ORCID asks you to sign in each time, so you can choose which iD to use.
                @if (settings('registration.open'))
                    If your iD has no account here yet, you can create one with it.
                @else
                    Your iD must already be connected to your account, because new sign-ups are closed at the moment.
                @endif</p>
        </div>
    @endif
    <x-auth.new-here class="mt-6 border-t border-line pt-6" />
@endsection
@section('aside')
    @if (settings('registration.open'))
        <section class="card">
            <h2 class="text-xl font-semibold">New here?</h2>
            <p class="mt-2 text-sm text-ink-muted">Membership is free. You get an academic profile, a permanent {{ id_label() }} and a certificate anyone can check.</p>
            <a href="{{ route('join') }}" class="btn-secondary mt-4">Join free</a>
        </section>
    @endif
@endsection
