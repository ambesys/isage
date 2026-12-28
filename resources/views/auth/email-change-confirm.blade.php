@extends('layouts.auth', ['title' => 'Confirm your new address'])
@section('heading', $works ? 'Confirm your new address' : 'This link no longer works')
@section('form')
    @if ($works)
        <p>You are signed in as <strong class="break-words">{{ $account }}</strong>. From now on, you will sign in with:</p>
        <p class="mt-3 text-lg font-semibold break-words">{{ $change->new_email }}</p>
        <p class="mt-3 text-sm text-ink-muted">If you confirmed an affiliation with an e-mail address at {{ \Illuminate\Support\Str::afterLast($change->old_email, '@') }}, that badge ends if the new address is at another domain.</p>
        @error('email')<p class="mt-3 text-sm text-bad" role="alert">{{ $message }}</p>@enderror
        <form method="POST" action="{{ request()->fullUrl() }}" class="mt-6">
            @csrf
            <button type="submit" class="btn-primary w-full py-2.5">Use this address</button>
        </form>
    @else
        <p class="text-ink-muted">It was used, withdrawn or is more than a day old, or it belongs to another account than the one you are signed in to. Your address did not change.</p>
        <p class="mt-5"><a href="{{ route('app.settings.account') }}" class="btn-secondary">Open Settings → Account</a></p>
    @endif
@endsection
