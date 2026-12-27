<?php

/*
| Retention periods that the public privacy page promises. Change the page
| and docs/SECURITY_PLAN.md in the same pull request as this file.
*/

return [
    // Keyed hashes of IP addresses: audit trail, sign-up and consent records.
    'ip_hash_days' => 90,

    // Records of ID checks on /verify, deleted as a whole.
    'lookup_days' => 90,
];
