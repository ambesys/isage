<?php

/*
| Linked identifiers (PRD 6.5): references to the same person or organization
| elsewhere. They are secondary; the public ID issued by this platform is the primary one.
|
| A new type is an entry here. It needs no migration, and no code unless it
| needs a new kind of check digit (Modules\Integrations\Support\CheckDigits).
|
|   pattern  accepts what people paste (the bare ID or the page address);
|            the named group "v" is what is stored
|   url      turns the stored value into a link
|   case     "upper" or "lower" when the ID ignores case
|   check    check-digit method
|   single   a person can have only one
|   exclusive  belongs to one person or organization at a time
|
| Links only: nothing is ever fetched or scraped from these sites.
*/

return [
    // The other organization types arrive with the organization half of story 3.
    'organization' => [
        'ror' => ['label' => 'ROR ID', 'exclusive' => true],
    ],

    'person' => [
        'orcid' => [
            'label' => 'ORCID iD',
            'example' => '0000-0002-1825-0097',
            'pattern' => '~^(?:https?://(?:www\.)?orcid\.org/)?(?<v>\d{4}-?\d{4}-?\d{4}-?\d{3}[\dX])/?$~i',
            'case' => 'upper',
            'check' => 'orcid',
            'url' => 'https://orcid.org/{value}',
            'single' => true,
        ],
        'scopus' => [
            'label' => 'Scopus Author ID',
            'example' => '7004212771, or the address of your author page',
            'pattern' => '~^(?:https?://(?:www\.)?scopus\.com/authid/detail\.ur[il]\?(?:.*&)?authorId=)?(?<v>\d{10,11})(?:&.*)?$~i',
            'url' => 'https://www.scopus.com/authid/detail.uri?authorId={value}',
        ],
        'researcherid' => [
            'label' => 'ResearcherID (Web of Science)',
            'example' => 'A-1234-2010',
            'pattern' => '~^(?:https?://(?:www\.)?(?:webofscience\.com/wos/author/(?:record|rid)|researcherid\.com/rid)/)?(?<v>[A-Z]{1,3}-\d{4}-\d{4})/?$~i',
            'case' => 'upper',
            'url' => 'https://www.webofscience.com/wos/author/record/{value}',
        ],
        'google_scholar' => [
            'label' => 'Google Scholar',
            'example' => 'https://scholar.google.com/citations?user=…',
            'pattern' => '~^https?://scholar\.google\.[a-z.]{2,6}/citations\?(?:.*&)?user=(?<v>[\w-]{12})(?:&.*)?$~',
            'url' => 'https://scholar.google.com/citations?user={value}',
        ],
        'researchgate' => [
            'label' => 'ResearchGate',
            'example' => 'https://www.researchgate.net/profile/…',
            'pattern' => '~^https?://(?:www\.)?researchgate\.net/profile/(?<v>[\p{L}\p{N}%._-]+)(?:[/?].*)?$~iu',
            'url' => 'https://www.researchgate.net/profile/{value}',
        ],
        'academia' => [
            'label' => 'Academia.edu',
            'example' => 'https://university.academia.edu/YourName',
            'pattern' => '~^https?://(?<v>(?:[a-z0-9-]+\.)?academia\.edu/[\p{L}\p{N}%._-]+)/?(?:\?.*)?$~iu',
            'url' => 'https://{value}',
        ],
        'vidwan' => [
            'label' => 'Vidwan ID',
            'example' => 'the number in your Vidwan profile address',
            'pattern' => '~^(?:https?://vidwan\.inflibnet\.ac\.in/+profile/)?(?<v>\d{3,9})(?:/.*)?$~i',
            'url' => 'https://vidwan.inflibnet.ac.in/profile/{value}',
            'single' => true,
        ],
        'linkedin' => [
            'label' => 'LinkedIn',
            'example' => 'https://www.linkedin.com/in/…',
            'pattern' => '~^https?://(?:[a-z]{2,3}\.)?linkedin\.com/in/(?<v>[\p{L}\p{N}%._-]+)/?(?:\?.*)?$~iu',
            'url' => 'https://www.linkedin.com/in/{value}',
        ],
        'github' => [
            'label' => 'GitHub',
            'example' => 'your user name, or https://github.com/…',
            'pattern' => '~^(?:https?://(?:www\.)?github\.com/|@)?(?<v>[a-z\d](?:[a-z\d]|-(?=[a-z\d])){0,38})/?$~i',
            'case' => 'lower',
            'url' => 'https://github.com/{value}',
        ],
        'x' => [
            'label' => 'X (Twitter)',
            'example' => '@name, or https://x.com/…',
            'pattern' => '~^(?:https?://(?:www\.|mobile\.)?(?:x|twitter)\.com/|@)?(?<v>\w{1,15})/?(?:\?.*)?$~i',
            'case' => 'lower',
            'url' => 'https://x.com/{value}',
        ],
        'website' => [
            'label' => 'Website',
            'example' => 'https://…',
            'pattern' => '~^(?<v>https?://[^\s<>"\']+)$~i',
            'url' => '{value}',
        ],
    ],
];
