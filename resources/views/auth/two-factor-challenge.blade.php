@extends('layouts.auth', ['title' => 'Two-factor authentication'])
@section('heading', 'Two-factor authentication')
@section('intro', 'Enter the 6-digit code from your authenticator app, or one of your recovery codes.')
@section('form')
    @if ($account)
        <div class="mb-6 rounded-md border border-line bg-paper-alt px-4 py-3 text-sm">
            <p class="text-ink-muted">You are signing in as</p>
            <p class="mt-1 break-words font-semibold">{{ $account->name }}</p>
            <p class="break-words">{{ \Modules\Shared\Support\MaskedEmail::of($account->email) }}</p>
            <p class="mt-2"><a href="{{ route('login') }}" class="text-brand underline">Not your account? Start again</a></p>
        </div>
    @endif
    <form method="POST" action="{{ route('two-factor.login') }}" class="space-y-5">
        @csrf
        <x-form.field name="code" label="Authentication code" type="text" autocomplete="one-time-code" />
        <details class="text-sm">
            <summary class="cursor-pointer text-brand underline">Use a recovery code instead</summary>
            <x-form.field class="mt-3" name="recovery_code" label="Recovery code" type="text" autocomplete="off" />
        </details>
        <button type="submit" class="btn-primary w-full py-2.5">Continue</button>
    </form>
@endsection
