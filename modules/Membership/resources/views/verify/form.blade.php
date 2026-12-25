@extends('layouts.public', ['title' => 'Verify a membership or certificate', 'description' => 'Check a member, organization or certificate ID issued by '.brand('name').'.', 'robots' => $robots])

@section('content')
    <div class="container-page max-w-2xl py-12">
        <p class="eyebrow">Verification</p>
        <h1 class="mt-1 text-3xl font-semibold">Verify a membership or certificate</h1>
        <p class="mt-3 text-ink-muted">Enter the {{ id_label() }} or certificate ID as printed. Capitals and dashes do not matter. Scanning a certificate's QR code opens the result directly.</p>
        <form method="get" action="{{ route('verify.form') }}" class="card mt-6 space-y-4">
            <div class="space-y-1">
                <label for="id" class="block text-sm font-medium">{{ id_label() }} or certificate ID</label>
                <input id="id" name="id" required maxlength="200" autocomplete="off" autocapitalize="characters" spellcheck="false" aria-describedby="id-help"
                    class="block w-full rounded-md border border-line bg-paper px-3 py-2 font-mono text-sm uppercase">
                <p id="id-help" class="text-xs text-ink-subtle">9 characters for an organization, 12 for a person, 16 for a certificate.</p>
            </div>
            <button class="btn-primary" type="submit">Check</button>
        </form>
        @include('membership::verify._disclaimer')
    </div>
@endsection
