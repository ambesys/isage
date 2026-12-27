@extends('layouts.public', ['title' => 'Verify a membership or certificate', 'description' => 'Check a member, an organization or a certificate issued by '.brand('name').'.', 'robots' => $robots, 'tinted' => true])

@section('content')
    <div class="container-page py-8 sm:py-10">
        <x-layout.columns>
        <div class="card sm:p-10">
        <p class="eyebrow">Verification</p>
        <h1 class="mt-1 text-3xl font-semibold">Verify a membership or certificate</h1>
        <p class="mt-3 max-w-reading text-ink-muted">Enter the {{ id_label() }} or verification code as printed. Capitals and dashes do not matter. Scanning a certificate's QR code opens the result directly.</p>
        <form method="get" action="{{ route('verify.form') }}" class="mt-6 max-w-form space-y-4">
            <div class="space-y-1">
                <label for="id" class="block text-sm font-medium">{{ id_label() }} or verification code</label>
                <input id="id" name="id" required maxlength="200" autocomplete="off" autocapitalize="characters" spellcheck="false" aria-describedby="id-help"
                    class="block w-full rounded-md border border-line bg-paper px-3 py-2 font-mono text-sm uppercase">
                <p id="id-help" class="text-xs text-ink-subtle">8 characters for an organization, 9 for a person, 16 for a certificate.</p>
            </div>
            <button class="btn-primary" type="submit">Check</button>
        </form>

        <section class="mt-12" aria-labelledby="how-to-check">
            <h2 id="how-to-check" class="text-xl font-semibold">How to check an ID</h2>
            <ol data-animate class="mt-5 grid gap-6 sm:grid-cols-3">
                <li style="--step:0"><x-art.scene name="find" class="h-24 w-auto" /><h3 class="mt-3 font-semibold">1. Find the ID</h3><p class="mt-1 text-sm text-ink-muted">It is printed on the certificate. A member can also send you their {{ id_label() }}.</p></li>
                <li style="--step:1"><x-art.scene name="scan" class="h-24 w-auto" /><h3 class="mt-3 font-semibold">2. Type or scan it</h3><p class="mt-1 text-sm text-ink-muted">Enter it above, or scan the QR code with your phone's camera.</p></li>
                <li style="--step:2"><x-art.scene name="result" class="h-24 w-auto" /><h3 class="mt-3 font-semibold">3. Read the result</h3><p class="mt-1 text-sm text-ink-muted">You see the current status, not the status on the day it was printed.</p></li>
            </ol>
        </section>
        </div>
        <x-slot:aside>
            <section class="card">
            <h2 class="eyebrow">What the IDs look like</h2>
            <dl class="mt-3 grid gap-3 text-sm">
                @foreach (['Person' => \Modules\Shared\Enums\PublicIdKind::Person, 'Organization' => \Modules\Shared\Enums\PublicIdKind::Organization, 'Certificate' => \Modules\Shared\Enums\PublicIdKind::Credential] as $label => $kind)
                    <div class="rounded-md border border-line px-3 py-2"><dt class="text-ink-muted">{{ $label }}</dt><dd class="font-mono text-xs">{{ implode('-', str_split(str_repeat('X', $kind->length()), $kind->groupSize())) }}</dd></div>
                @endforeach
            </dl>
            </section>
            @include('membership::verify._disclaimer')
        </x-slot:aside>
        </x-layout.columns>
    </div>
@endsection
