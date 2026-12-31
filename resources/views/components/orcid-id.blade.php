@props(['value', 'authenticated' => false, 'badges' => []])
{{-- ORCID's display rules, compact form: the official icon unchanged, then the 16 digits linked to the full address.
     An iD that nobody proved has ORCID's separate outline icon; the owner decided against the word "(unauthenticated)". --}}
<x-link-row :url="'https://orcid.org/'.$value" :title="$value" :label="'View ORCID record - '.$value"
    :image="$authenticated ? 'images/orcid/ORCID-iD_icon-vector.svg' : 'images/orcid/ORCID-iD_icon-unauthenticated.png'"
    meta="ORCID iD" :badges="$badges" />
