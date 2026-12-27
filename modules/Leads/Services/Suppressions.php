<?php

namespace Modules\Leads\Services;

use Illuminate\Support\Facades\DB;

/** Addresses that must never become a lead again. Kept as keyed hashes. */
class Suppressions
{
    /** @param list<string> $emails */
    public function add(array $emails): void
    {
        $this->addHashes(array_map($this->hash(...), $emails));
    }

    /** @param list<string> $hashes */
    public function addHashes(array $hashes): void
    {
        foreach (array_chunk($hashes, 500) as $chunk) {
            DB::table('lead_suppressions')->insertOrIgnore(array_map(fn (string $h) => ['email_hash' => $h, 'created_at' => now()], $chunk));
        }
    }

    /**
     * @param  list<string>  $emails
     * @return list<string>
     */
    public function among(array $emails): array
    {
        $hashes = array_combine($emails, array_map($this->hash(...), $emails));
        $found = DB::table('lead_suppressions')->whereIn('email_hash', array_values($hashes))->pluck('email_hash')->all();

        return array_map('strval', array_keys(array_intersect($hashes, $found)));
    }

    public function hash(string $email): string
    {
        return hash_hmac('sha256', 'lead|'.mb_strtolower(trim($email)), (string) config('app.key'));
    }
}
