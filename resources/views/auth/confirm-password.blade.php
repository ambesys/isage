@extends('layouts.auth', ['title' => 'Confirm your password'])
@section('heading', 'Confirm your password')
@section('intro', 'For your security, please confirm your password to continue.')
@section('form')
    <form method="POST" action="{{ route('password.confirm.store') }}" class="space-y-5">
        @csrf
        <x-form.field name="password" label="Password" type="password" required autocomplete="current-password" />
        <button type="submit" class="btn-primary w-full py-2.5">Confirm</button>
    </form>
@endsection
