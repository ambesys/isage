@extends('platform::pages._layout')
@section('body')
<p>Membership is free for eligible individuals and organizations.</p>
<h2>Who can join</h2>
<p>Researchers, research scholars, doctoral and postdoctoral researchers, professors, lecturers, teachers, academic administrators, editors, reviewers, librarians and students, as well as universities, colleges, research institutes, laboratories, academic societies, journals and publishers. One person can hold several roles on a single account.</p>
<h2>What is included</h2>
<ul>
<li>An academic profile with a public address and per-section privacy controls.</li>
<li>A permanent membership number and a digital certificate with a QR code that links to its <a href="{{ url('/verify') }}">verification page</a>.</li>
<li>Listing of affiliations, qualifications, experience, awards and research interests.</li>
<li>Organization profiles managed by authorised representatives.</li>
</ul>
<h2>What membership means and what it does not</h2>
<p><strong>Membership confirms registration with this network. It does not independently certify academic qualifications, professional licensing, institutional accreditation or research quality.</strong> Details on a profile are self-reported unless a specific item is marked as verified. See <a href="{{ url('/verification-policy') }}">how we verify</a>.</p>
<h2>Paid services</h2>
<p>There are no paid membership tiers. Any optional services offered in future will never be required for membership, a profile or verification, and will never buy visibility.</p>
@endsection
