@extends('layouts.auth', ['title' => 'Choose a new password'])
@section('heading', 'Choose a new password')
@section('form')
    <form method="POST" action="{{ route('password.update') }}" class="space-y-5">
        @csrf
        <input type="hidden" name="token" value="{{ $request->route('token') }}">
        <x-form.field name="email" label="E-mail" type="email" :value="$request->email" required autocomplete="username" />
        <x-form.field name="password" label="New password" type="password" required autocomplete="new-password" help="At least 10 characters, with letters and numbers." />
        <x-form.field name="password_confirmation" label="Confirm new password" type="password" required autocomplete="new-password" />
        <button type="submit" class="btn-primary w-full py-2.5">Save password</button>
    </form>
@endsection
