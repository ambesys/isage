@extends('layouts.auth', ['title' => 'Stop invitations'])
@section('heading', $done ? 'You will get no more invitations' : 'Stop invitations?')
@section('intro', $done ? 'We deleted your address from our list. We keep only a code made from it, so that it is not added again.' : 'We will delete your address from our list and not invite you again.')
@section('form')
    @if ($done)
        <p><a href="{{ url('/') }}" class="font-semibold text-brand underline">Go to the home page</a></p>
    @else
        <form method="POST" action="{{ $action }}">
            <button type="submit" class="btn-primary px-6 py-2.5">Stop invitations</button>
        </form>
    @endif
@endsection
