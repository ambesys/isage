@extends('layouts.auth', ['title' => 'Secure your account'])
@section('heading', $works ? 'You did not change your address?' : 'This link no longer works')
@section('form')
    @if ($works)
        <p>Somebody who knows your password asked to use another e-mail address for your account. If that was not you:</p>
        <ul class="mt-3 list-disc space-y-1 pl-5 text-sm">
            <li>We stop the change. Your account keeps or gets back your own address.</li>
            <li>We sign out every device and disconnect Google and ORCID sign-in.</li>
            <li>The current password stops working. We send you a link to choose a new one.</li>
        </ul>
        <form method="POST" action="{{ request()->fullUrl() }}" class="mt-6">
            @csrf
            <button type="submit" class="btn-primary w-full py-2.5">This wasn't me. Secure my account</button>
        </form>
        <p class="mt-4 text-sm text-ink-muted">If it was you, close this page. Nothing happens.</p>
    @else
        <p class="text-ink-muted">It was already used, or it is more than 7 days old. If you think somebody else has your account, <a href="{{ route('contact') }}" class="text-brand underline">contact us</a>.</p>
    @endif
@endsection
