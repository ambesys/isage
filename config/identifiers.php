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
|   group    puts a dash after every so many characters
|   prefix   goes in front of the stored value
|   url      turns the stored value into a link
|   case     "upper" or "lower" when the ID ignores case
|   check    check-digit method
|   single   only one per person or organization
|   exclusive  belongs to one holder at a time, after a staff check
|   key      types with the same key share one set of numbers
|   only     kinds of organization that can have it
|
| Links only: nothing is ever fetched or scraped from these sites.
*/

return [
    'organization' => [
        'ror' => [
            'label' => 'ROR ID',
            'example' => 'https://ror.org/042nb2s44',
            'pattern' => '~^(?:https?://(?:www\.)?ror\.org/)?(?<v>0[a-hj-km-np-tv-z0-9]{6}\d{2})/?$~i',
            'case' => 'lower',
            'check' => 'ror',
            'prefix' => 'https://ror.org/',
            'url' => '{value}',
            'single' => true,
            'exclusive' => true,
        ],
        'issn_print' => [
            'label' => 'ISSN (print)',
            'example' => '2049-3630',
            'pattern' => '~^(?:https?://portal\.issn\.org/resource/issn/|issn:?\s*)?(?<v>\d{4}-?\d{3}[\dX])/?$~i',
            'case' => 'upper',
            'check' => 'issn',
            'group' => 4,
            'url' => 'https://portal.issn.org/resource/ISSN/{value}',
            'single' => true,
            'exclusive' => true,
            'key' => 'issn',
            'only' => ['academic_journal'],
        ],
        'issn_online' => [
            'label' => 'ISSN (online)',
            'example' => '2049-3630',
            'pattern' => '~^(?:https?://portal\.issn\.org/resource/issn/|e?issn:?\s*)?(?<v>\d{4}-?\d{3}[\dX])/?$~i',
            'case' => 'upper',
            'check' => 'issn',
            'group' => 4,
            'url' => 'https://portal.issn.org/resource/ISSN/{value}',
            'single' => true,
            'exclusive' => true,
            'key' => 'issn',
            'only' => ['academic_journal'],
        ],
        'isni' => [
            'label' => 'ISNI',
            'example' => '0000 0001 2103 2683',
            'pattern' => '~^(?:https?://(?:www\.)?isni\.org/(?:isni/)?)?(?<v>\d{4} ?\d{4} ?\d{4} ?\d{3}[\dX])/?$~i',
            'case' => 'upper',
            'check' => 'isni',
            'url' => 'https://isni.org/isni/{value}',
            'single' => true,
        ],
        'wikidata' => [
            'label' => 'Wikidata',
            'example' => 'Q49108',
            'pattern' => '~^(?:https?://(?:www\.)?wikidata\.org/(?:wiki|entity)/)?(?<v>Q[1-9]\d{0,11})/?$~i',
            'case' => 'upper',
            'url' => 'https://www.wikidata.org/wiki/{value}',
            'single' => true,
        ],
        'lei' => [
            'label' => 'LEI (Legal Entity Identifier)',
            'example' => 'HWUPKR0MPOU8FGXBT394',
            'pattern' => '~^(?<v>[A-Z0-9]{18}\d{2})$~i',
            'case' => 'upper',
            'check' => 'lei',
            'url' => 'https://search.gleif.org/#/record/{value}',
            'single' => true,
            'exclusive' => true,
        ],
        'crossref_member' => [
            'label' => 'Crossref member ID',
            'example' => '98, or the address of the Crossref participation report',
            'pattern' => '~^(?:https?://(?:www\.)?crossref\.org/members/prep/)?(?<v>[1-9]\d{0,6})/?$~i',
            'url' => 'https://www.crossref.org/members/prep/{value}',
            'single' => true,
        ],
    ],

    'person' => [
        'orcid' => [
            'label' => 'ORCID iD',
            'example' => '0000-0002-1825-0097',
            'pattern' => '~^(?:https?://(?:www\.)?orcid\.org/)?(?<v>\d{4}-?\d{4}-?\d{4}-?\d{3}[\dX])/?$~i',
            'case' => 'upper',
            'check' => 'orcid',
            'group' => 4,
            'url' => 'https://orcid.org/{value}',
            'single' => true,
            'exclusive' => true, // once proven at ORCID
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
        'bluesky' => [
            'label' => 'Bluesky',
            'example' => '@name.bsky.social, or https://bsky.app/profile/…',
            'pattern' => '~^(?:https?://bsky\.app/profile/|@)?(?<v>(?:[a-z\d](?:[a-z\d-]{0,61}[a-z\d])?\.)+[a-z]{2,24})/?$~i',
            'case' => 'lower',
            'url' => 'https://bsky.app/profile/{value}',
        ],
        'youtube' => [
            'label' => 'YouTube',
            'example' => 'https://www.youtube.com/@…',
            'pattern' => '~^(?:https?://(?:www\.|m\.)?youtube\.com/)?@(?<v>[\p{L}\p{N}%._-]{3,90})(?:[/?].*)?$~iu',
            'url' => 'https://www.youtube.com/@{value}',
        ],
        'facebook' => [
            'label' => 'Facebook',
            'example' => 'https://www.facebook.com/…',
            'pattern' => '~^https?://(?:www\.|m\.|web\.)?facebook\.com/(?<v>profile\.php\?id=\d{5,20}|(?!profile\.php)[a-z\d.]{5,50})/?(?:[?&].*)?$~i',
            'url' => 'https://www.facebook.com/{value}',
        ],
        'instagram' => [
            'label' => 'Instagram',
            'example' => '@name, or https://www.instagram.com/…',
            'pattern' => '~^(?:https?://(?:www\.)?instagram\.com/|@)(?<v>[a-z\d_.]{1,30})/?(?:\?.*)?$~i',
            'case' => 'lower',
            'url' => 'https://www.instagram.com/{value}',
        ],
        'website' => [
            'label' => 'Website',
            'example' => 'https://…',
            'pattern' => '~^(?<v>https?://[^\s<>"\']+)$~i',
            'url' => '{value}',
        ],
    ],
];
