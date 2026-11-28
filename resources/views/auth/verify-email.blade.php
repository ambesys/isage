@extends('layouts.auth', ['title' => 'Verify your e-mail'])
@section('heading', 'Verify your e-mail address')
@section('intro', 'We sent a verification link to your e-mail address. Click it to activate your membership.')
@section('form')
    <p class="text-sm text-ink-muted">Didn't receive it? Check your spam folder, or request a new link.</p>
    <form method="POST" action="{{ route('verification.send') }}" class="mt-5">
        @csrf
        <button type="submit" class="btn-primary w-full py-2.5">Resend verification e-mail</button>
    </form>
    <form method="POST" action="{{ route('logout') }}" class="mt-3">
        @csrf
        <button type="submit" class="btn-secondary w-full">Sign out</button>
    </form>
@endsection
