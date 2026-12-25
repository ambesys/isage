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
@endsection
@section('after')
    @if (settings('registration.open'))
    <p class="mt-6 text-center text-sm text-ink-muted">New here? <a href="{{ route('join') }}" class="font-semibold text-brand underline">Join free</a></p>
    @endif
@endsection
