@extends('platform::pages._layout')
@section('body')
<ul>
<li><strong>Be accurate.</strong> Describe your roles, affiliations and work truthfully. Mark nothing as verified that has not been verified.</li>
<li><strong>Be respectful.</strong> Disagree about ideas, not people. No harassment, discrimination or personal attacks.</li>
<li><strong>Respect privacy.</strong> Do not share other people's personal data or private messages.</li>
<li><strong>No spam or promotion.</strong> No unsolicited advertising, link schemes or bulk messages.</li>
<li><strong>Research integrity.</strong> Do not offer or solicit authorship for sale, fabricated reviews, or paid "indexing".</li>
<li><strong>Report problems.</strong> Signed-in members can choose "Report this member" on a profile. Everyone else can use the <a href="{{ route('contact') }}">contact form</a>.</li>
</ul>
<h2>What we do about reports</h2>
<p>Our staff read every report. They can take no action, warn the member, hide the profile or suspend the account. We tell the member what we decided and why, but never who reported them. The member can appeal each decision once.</p>
@endsection
