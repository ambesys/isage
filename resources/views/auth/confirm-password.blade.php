@extends('layouts.auth', ['title' => $hasPassword ? 'Confirm your password' : 'Confirm that it is you'])
@section('heading', $hasPassword ? 'Confirm your password' : 'Confirm that it is you')
@section('intro', $hasPassword ? 'For your security, please confirm your password to continue.' : 'For your security, please sign in again the way you normally do.')
@section('form')
    @if ($hasPassword)
        <form method="POST" action="{{ route('password.confirm.store') }}" class="space-y-5">
            @csrf
            <x-form.field name="password" label="Password" type="password" required autocomplete="current-password" />
            <button type="submit" class="btn-primary w-full py-2.5">Confirm</button>
        </form>
    @else
        <div class="space-y-4">
            @if (in_array('google', $ways, true))<x-auth.google-button text="Continue with Google" :href="route('confirm.google')" />@endif
            @if (in_array('orcid', $ways, true))<a href="{{ route('confirm.orcid') }}" rel="nofollow" class="btn-secondary w-full py-2.5">Continue with ORCID</a>@endif
            <p class="text-sm text-ink-muted">{{ $ways === [] ? 'The way you signed up is switched off at the moment.' : 'Does this not work?' }} Sign out, choose “Forgot password” on the sign-in page and set a password with the link we send you.</p>
            <form method="POST" action="{{ route('logout') }}">@csrf<button type="submit" class="text-sm text-brand underline">Sign out</button></form>
        </div>
    @endif
@endsection
