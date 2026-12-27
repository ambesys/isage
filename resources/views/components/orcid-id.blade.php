@props(['value', 'authenticated' => false])
{{-- ORCID's display rules: the official icon unchanged and the full address, or "(unauthenticated)" after an iD that nobody proved. The icon below is only for proven iDs. --}}
<span class="break-words">
    <a href="https://orcid.org/{{ $value }}" rel="nofollow ugc noopener" target="_blank" aria-label="View ORCID record - {{ $value }}" class="text-brand underline">@if ($authenticated)<img src="{{ asset('images/orcid/ORCID-iD_icon-vector.svg') }}" alt="ORCID iD" width="24" height="24" class="mr-1.5 inline-block size-6 align-middle">@endif{{ 'https://orcid.org/'.$value }}</a>
    @unless ($authenticated) (unauthenticated)@endunless
</span>
