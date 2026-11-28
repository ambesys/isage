@extends('platform::pages._layout')
@section('body')
<p>{{ brand('name') }} is an international network that connects researchers, educators, academic institutions, journals and publishers in one place. It is free to join.</p>
<h2>What we do</h2>
<ul>
<li>Give every eligible academic a free, professional profile that they control.</li>
<li>Issue a permanent membership number and a digital certificate that anyone can check.</li>
<li>Help people and institutions find one another and work together.</li>
<li>Verify specific claims, such as an affiliation, with evidence and say exactly what was checked.</li>
</ul>
<h2>Independence</h2>
<p>The network is an independent organization. It is not part of any publisher, university or commercial group. No organization receives preferential placement, membership status or search ranking. Publishers and journals can take part only as ordinary, separately verified organizations, and all are treated equally.</p>
<h2>Principles</h2>
<ul>
<li>Core membership is free and will remain free.</li>
<li>Membership is not an academic qualification, and verification is never sold.</li>
<li>We do not invent metrics, rankings, impact factors or statistics.</li>
<li>Members control their own data and who sees it.</li>
</ul>
<p>Questions? <a href="{{ route('contact') }}">Contact us</a>.</p>
@endsection
