@extends('platform::pages._layout')
@section('facts')
<li>Free for people and organizations</li>
<li>One account can hold several roles</li>
<li>Your {{ id_label() }} never changes</li>
@endsection
@section('body')
<p>Membership is free for eligible individuals and organizations.</p>
<h2>Who can join</h2>
<p>Researchers, research scholars, doctoral and postdoctoral researchers, professors, lecturers, teachers, academic administrators, editors, reviewers, librarians and students, as well as universities, colleges, research institutes, laboratories, academic societies, journals and publishers. One person can hold several roles on a single account.</p>
<h2>What is included</h2>
<ul>
<li>An academic profile with a public address and per-section privacy controls.</li>
<li>A permanent {{ id_label() }} and a digital certificate with a QR code that links to its <a href="{{ url('/verify') }}">verification page</a>.</li>
<li>Listing of affiliations, qualifications, experience, awards and research interests.</li>
<li>Organization profiles managed by authorised representatives.</li>
</ul>
<h2>Your certificate</h2>
<figure class="grid items-center gap-6 sm:grid-cols-[1.2fr_1fr]">
    <x-art.certificate numbered class="h-auto w-full drop-shadow-md" />
    <figcaption>
        <div role="list" class="space-y-3 text-sm">
            @foreach ([id_label() => 'Permanent. It identifies you and never changes.', 'Category' => 'Your main role when the certificate was issued.', 'Certificate ID' => 'Identifies this one certificate.', 'QR code' => 'Opens the current status of the certificate.'] as $term => $meaning)
                <div role="listitem" class="flex gap-3"><span aria-hidden="true" class="flex size-6 shrink-0 items-center justify-center rounded-full bg-brand text-xs font-semibold text-white">{{ $loop->iteration }}</span><div><p class="font-semibold text-ink">{{ $term }}</p><p>{{ $meaning }}</p></div></div>
            @endforeach
        </div>
    </figcaption>
</figure>
<h2>What membership means and what it does not</h2>
<p><strong>Membership confirms registration with this network. It does not independently certify academic qualifications, professional licensing, institutional accreditation or research quality.</strong> Details on a profile are self-reported unless a specific item is marked as verified. See <a href="{{ url('/verification-policy') }}">how we verify</a>.</p>
<h2>Paid services</h2>
<p>There are no paid membership tiers. Any optional services offered in future will never be required for membership, a profile or verification, and will never buy visibility.</p>
@endsection
