@extends('layouts.public', ['title' => 'Partner journals', 'description' => 'Journals and publishers that offer a discount on publication fees, listed by name, with the conditions and last day of each offer.', 'robots' => $offers->isEmpty() ? 'noindex,follow' : null, 'tinted' => true, 'jsonLd' => [\Modules\Shared\Support\JsonLd::breadcrumbs(['Home' => url('/'), 'Partner journals' => route('partners')])]])

@section('content')
    <div class="container-page py-8 sm:py-10">
        <x-layout.columns>
            <div class="card sm:p-8">
                <nav aria-label="Breadcrumb" class="text-sm text-ink-subtle"><a href="{{ url('/') }}" class="underline">Home</a> / Partner journals</nav>
                <h1 class="mt-3 text-4xl font-semibold">Partner journals</h1>
                <p class="mt-3 max-w-reading text-ink-muted">Journals and publishers that agreed to give at least {{ $least }}% off their publication fees.</p>
                <p role="note" class="mt-5 max-w-reading rounded-md border-l-4 border-brand bg-paper-alt px-4 py-3 text-sm">
                    @if ($supporting && $offers->isNotEmpty())
                        The discounts are for members with an optional <a href="{{ url('/supporters') }}" class="text-brand underline">supporting membership</a>. Everything else on {{ brand('name') }} stays free.
                    @else
                        <strong>These discounts cannot be used yet.</strong> They are planned for an optional supporting membership, which is not open. Everything that is free today stays free.
                    @endif
                </p>
                @if ($offers->isEmpty())
                    <p class="mt-8 max-w-reading">There are no partner journals yet. We list the first ones here as soon as they join.</p>
                @else
                    <ul class="mt-8 divide-y divide-line border-y border-line">
                        @foreach ($offers as $offer)
                            <li class="flex flex-wrap items-start gap-x-5 gap-y-2 py-5 sm:flex-nowrap">
                                <p class="w-20 shrink-0 text-2xl font-semibold text-brand">{{ $offer->discount_percent }}%<span class="sr-only"> discount</span></p>
                                <div class="min-w-0 flex-1 break-words">
                                    <h2 class="text-lg font-semibold"><a href="{{ route('organizations.show', $offer->organization->slug) }}" class="hover:underline">{{ $offer->organization->official_name }}</a></h2>
                                    <p class="text-sm text-ink-subtle">{{ $offer->organization->type->name }} · Until {{ $offer->ends_on->isoFormat('D MMMM YYYY') }}</p>
                                    <p class="mt-2 max-w-reading">{{ $offer->applies_to }}</p>
                                    @if ($offer->conditions)
                                        <p class="mt-1 max-w-reading whitespace-pre-line text-sm text-ink-muted"><strong>Conditions:</strong> {{ $offer->conditions }}</p>
                                    @endif
                                    @if ($offer->is_connected)
                                        <p class="mt-2 text-sm text-ink-muted">Connected to the people who run {{ brand('name') }}. <a href="{{ url('/conflict-of-interest') }}" class="text-brand underline">How we deal with this</a></p>
                                    @endif
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
            <x-slot:aside>
                <section class="card">
                    <h2 class="text-xl font-semibold">Become a partner</h2>
                    <p class="mt-1 text-sm text-ink-muted">Free for every journal and publisher.</p>
                    <ol class="mt-3 list-decimal space-y-1.5 pl-5 text-sm">
                        <li>Set up or claim your journal's page.</li>
                        <li>Open "Partner offer" in its workspace.</li>
                        <li>Enter your discount. Our staff check it.</li>
                    </ol>
                    <a href="{{ url('/join/organization') }}" class="btn-primary mt-4">Set up your page</a>
                    @auth
                        <p class="mt-3 text-sm"><a href="{{ url('/app/organizations') }}" class="text-brand underline">Organizations I manage</a></p>
                    @endauth
                </section>
                <section class="card">
                    <h2 class="eyebrow">The same rules for everyone</h2>
                    <ul class="mt-3 list-disc space-y-1.5 pl-5 text-sm">
                        <li>Partners are listed by name. None can pay for a better place.</li>
                        <li>A partner gets no check mark and no advantage in search.</li>
                        <li>Being listed does not mean that we reviewed or recommend the journal.</li>
                        <li>A discount has no effect on peer review or acceptance.</li>
                        <li>We give partners no member data without that member's consent.</li>
                    </ul>
                </section>
            </x-slot:aside>
        </x-layout.columns>
    </div>
@endsection
