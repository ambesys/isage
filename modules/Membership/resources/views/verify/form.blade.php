@extends('layouts.public', ['title' => 'Verify a membership', 'description' => 'Check whether a membership number issued by '.brand('name').' is valid.', 'robots' => $robots])

@section('content')
    <div class="container-page max-w-2xl py-12">
        <p class="eyebrow">Membership</p>
        <h1 class="mt-1 text-3xl font-semibold">Verify a membership</h1>
        <p class="mt-3 text-ink-muted">Enter the membership number printed on a certificate. Scanning the certificate's QR code opens the result directly.</p>
        <form method="get" action="{{ route('verify.form') }}" class="card mt-6 space-y-4">
            <div class="space-y-1">
                <label for="number" class="block text-sm font-medium">Membership number</label>
                <input id="number" name="number" required maxlength="60" autocomplete="off" spellcheck="false"
                    placeholder="{{ settings('membership.prefix') }}-RS-{{ date('Y') }}-000123"
                    class="block w-full rounded-md border border-line bg-paper px-3 py-2 font-mono text-sm uppercase">
            </div>
            <button class="btn-primary" type="submit">Check</button>
        </form>
        @include('membership::verify._disclaimer')
    </div>
@endsection
