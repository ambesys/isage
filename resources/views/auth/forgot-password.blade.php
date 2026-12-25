@extends('layouts.auth', ['title' => 'Reset your password'])
@section('heading', 'Reset your password')
@section('intro', 'Enter your account e-mail. If an account exists, we will send a reset link.')
@section('form')
    <form method="POST" action="{{ route('password.email') }}" class="space-y-5">
        @csrf
        <x-form.field name="email" label="E-mail" type="email" required autocomplete="username" />
        <button type="submit" class="btn-primary w-full py-2.5">Send reset link</button>
    </form>
@endsection
