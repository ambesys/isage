@extends('platform::pages._layout')
@section('facts')
<li>Verification is free and never sold</li>
<li>One badge for each item checked</li>
<li>Documents are deleted {{ settings('verification.evidence_retention_days') }} days after the decision</li>
@endsection
@section('body')
<p>Verification is <strong>claim-specific</strong>. We never use a single "verified" badge to suggest that everything on a profile has been checked.</p>
<div role="list" aria-label="How a check works" data-animate class="grid grid-cols-2 gap-6 py-4 sm:grid-cols-4">
    @foreach ([['claim', 'Claim', 'You choose one item on your profile.'], ['evidence', 'Evidence', 'You confirm a work e-mail, ask your institution or upload documents.'], ['review', 'Review', 'We check that evidence against that item only.'], ['badge', 'Badge', 'The item shows what was checked, how and when.']] as [$scene, $heading, $text])
        <div role="listitem" style="--step:{{ $loop->index }}"><x-art.scene :name="$scene" class="h-auto w-full max-w-40" /><p class="mt-2 font-semibold text-ink">{{ $loop->iteration }}. {{ $heading }}</p><p class="text-sm">{{ $text }}</p></div>
    @endforeach
</div>
<h2>What can be verified</h2>
<ul>
<li><strong>Registered.</strong> E-mail confirmed and membership active. This says nothing about academic claims.</li>
<li><strong>Identity linked.</strong> Control of an ORCID iD, proven by signing in to ORCID. Planned, and enabled only once the applicable ORCID terms have been met.</li>
<li><strong>Affiliation confirmed.</strong> Confirmed through a work e-mail address at the institution, by an authorised representative of the institution, or by staff review of evidence.</li>
<li><strong>Credentials reviewed.</strong> A degree or appointment reviewed by staff from documents you provide. Documents are stored privately, seen only by authorised reviewers and deleted after review.</li>
<li><strong>Authorship confirmed.</strong> Staff checked that a member is an author of one publication. A matching name is never enough. Only one member can be confirmed for each author.</li>
<li><strong>Organization verified.</strong> The organization exists, and the person managing its profile is authorised to represent it.</li>
</ul>
<h2>How a badge reads</h2>
<p>Every badge appears next to the exact item it confirms and states the method and date, for example "Email at example.edu confirmed, March 2026". A work e-mail badge confirms the address only, never a role or job title. Anything not marked as verified is self-reported.</p>
<h2>What we never do</h2>
<ul>
<li>Sell verification badges, or let payment influence verification.</li>
<li>Treat one verified item as proof of the rest of a profile.</li>
<li>Label a journal as indexed, accredited or high-impact on the basis of a claim alone.</li>
</ul>
<h2>Your documents</h2>
<p>Documents are encrypted before they are stored, can be opened only by authorised verification staff through short-lived links, and every view is logged. They are deleted {{ settings('verification.evidence_retention_days') }} days after the final decision; you can also withdraw a request and delete them at once. Organization representatives never see your documents. Work e-mail confirmations keep only the domain, not your address, and expire after {{ settings('verification.work_email_valid_months') }} months.</p>
<h2>Checking a membership</h2>
<p>Anyone can check {{ id_label() }}s and certificate IDs on the <a href="{{ url('/verify') }}">verification page</a>. The member's name is shown only if they allow it, or to someone who has the certificate and checks its QR code or certificate ID.</p>
@endsection
