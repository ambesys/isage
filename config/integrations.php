<?php

/*
| Scholarly data providers (docs/INTEGRATION_SPECIFICATION.md). Keys and client
| IDs belong in .env, never here.
*/

return [
    'ror' => [
        'sync_enabled' => (bool) env('ROR_SYNC_ENABLED', true),

        // Always leads to the newest release of the ROR dataset (DOI 10.5281/zenodo.6347574).
        'latest_url' => 'https://zenodo.org/api/records/6347574/versions/latest',

        // A release with a newer major schema version is not imported until the code supports it.
        'schema_major' => 2,

        // The import stops if the number of records falls by more than this share.
        'max_drop_percent' => 5,

        // Unanswered updates on claimed pages: a reminder, then the staff queue.
        'remind_after_days' => 30,
        'escalate_after_days' => 60,

        'max_download_bytes' => 300 * 1024 * 1024,
    ],

    // Names and ISSNs of all journals, one file that Crossref renews every day. Used for suggestions and ISSN checks only.
    'journal_list' => [
        'sync_enabled' => (bool) env('JOURNAL_LIST_SYNC_ENABLED', true),
        'url' => 'https://ftp.crossref.org/titlelist/titleFile.csv',
        'max_drop_percent' => 5,
        'max_download_bytes' => 300 * 1024 * 1024,
    ],

    // Looked up one at a time, when a person asks. per_minute is for the whole
    // site and stays below the provider's own limit.
    'crossref' => ['enabled' => (bool) env('CROSSREF_ENABLED', true), 'url' => 'https://api.crossref.org', 'per_minute' => 60],
    'datacite' => ['enabled' => (bool) env('DATACITE_ENABLED', true), 'url' => 'https://api.datacite.org', 'per_minute' => 60],
    // Free per day: about 1,000 searches without a key and 10,000 with a free one (checked 2026-12-25).
    'openalex' => ['enabled' => (bool) env('OPENALEX_ENABLED', true), 'url' => 'https://api.openalex.org', 'per_minute' => 60, 'per_day' => (int) env('OPENALEX_PER_DAY', 900), 'key' => env('OPENALEX_API_KEY')],
    // Sign-in with Google. The switch is in Admin → Settings.
    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
    ],

    // Members prove their ORCID iD by signing in at ORCID. Off until the platform has
    // ORCID membership (D8). The switch is in Admin → Settings: docs/INTEGRATION_SPECIFICATION.md.
    'orcid' => [
        'environment' => env('ORCID_ENVIRONMENT', 'sandbox'), // sandbox | production
        'client_id' => env('ORCID_CLIENT_ID'),
        'client_secret' => env('ORCID_CLIENT_SECRET'),
        'terms_reviewed_on' => env('ORCID_TERMS_REVIEWED_ON'), // date; needed for production
    ],
    'gleif' => ['enabled' => (bool) env('GLEIF_ENABLED', true), 'url' => 'https://api.gleif.org/api/v1', 'per_minute' => 50],
];
