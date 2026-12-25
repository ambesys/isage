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
];
