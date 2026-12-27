@extends('platform::pages._layout')
@section('facts')
<li>Free to join</li>
<li>Independent of any publisher or university</li>
<li>Every journal and publisher is treated equally</li>
@endsection
@section('body')
<p>{{ brand('name') }} is an international network that connects researchers, educators, academic institutions, journals and publishers in one place. It is free to join.</p>
@if (filled(brand('formal_name')))<p>The formal name of {{ brand('name') }} is <strong>{{ brand('formal_name') }}</strong>.</p>@endif
<picture>
    <source type="image/avif" srcset="{{ asset('images/about-open-book-640.avif') }} 640w, {{ asset('images/about-open-book-1200.avif') }} 1200w" sizes="(min-width: 48rem) 45rem, 100vw">
    <img src="{{ asset('images/about-open-book-1200.webp') }}" srcset="{{ asset('images/about-open-book-640.webp') }} 640w, {{ asset('images/about-open-book-1200.webp') }} 1200w" sizes="(min-width: 48rem) 45rem, 100vw" width="1200" height="600" alt="An old book lying open in front of bookshelves" class="h-auto w-full rounded-[var(--radius-card)]">
</picture>
<h2>What we do</h2>
<ul>
<li>Give every eligible academic a free, professional profile that they control.</li>
<li>Issue a permanent {{ id_label() }} and a digital certificate that anyone can check.</li>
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
@endsection
