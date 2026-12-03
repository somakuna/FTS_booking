<?php

return [
    'timezone' => 'Europe/Zagreb',

    /*
     * Blind indexes use CipherSweet's slow hash (Argon2id) by default, which
     * makes brute-forcing names/dates of birth from a DB dump expensive.
     * Tests switch to the fast hash only for speed (phpunit.xml). Changing
     * this on a live system requires `patients:reindex`.
     */
    'fast_blind_index' => (bool) env('BLIND_INDEX_FAST', false),

    /*
     * Holidays/exceptions that ended more than this many years ago are deleted
     * monthly (`model:prune`, routes/console.php). They no longer affect any
     * slot; the last years stay as history. User request 03.12.2026.
     */
    'schedule_exceptions_keep_years' => 2,
];
