@extends('layouts.auth', ['title' => 'Sign-ups are closed'])
@section('heading', 'Sign-ups are closed')
@section('intro')
    We are not accepting new accounts at the moment. If you already have an account, you can still sign in.
@endsection
@section('form')
    <a href="{{ route('login') }}" class="btn-primary w-full py-2.5">Sign in</a>
@endsection
