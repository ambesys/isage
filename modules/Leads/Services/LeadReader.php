<?php

namespace Modules\Leads\Services;

use Generator;
use Illuminate\Validation\ValidationException;

/** Turns a CSV file or pasted text into rows for LeadImporter. */
class LeadReader
{
    private const COLUMNS = [
        'email' => ['email', 'e-mail', 'email address', 'e-mail address', 'mail'],
        'name' => ['name', 'full name', 'full_name', 'display_name'],
        'affiliation' => ['affiliation', 'institution', 'organization', 'organisation', 'university'],
        'country' => ['country', 'country_code'],
        'active' => ['active', 'is_active', 'subscribed'],
        'unsubscribed' => ['unsubscribed_at', 'unsubscribed', 'bounced_at', 'bounced', 'deleted_at'],
        'state' => ['email_check_status', 'status'],
        'source' => ['source'],
    ];

    /** @return Generator<int, array<string, string>> */
    public function file(string $path): Generator
    {
        $handle = fopen($path, 'r');
        $first = $handle ? (string) fgets($handle) : '';
        $first = preg_replace('/^\xEF\xBB\xBF/', '', $first) ?? '';
        $counts = array_map(fn (string $d) => substr_count($first, $d), [',' => ',', ';' => ';', "\t" => "\t"]);
        arsort($counts);
        $delimiter = (string) array_key_first($counts);
        $header = array_map(fn (?string $h) => mb_strtolower(trim((string) $h)), str_getcsv($first, $delimiter, '"', ''));

        $places = [];
        foreach (self::COLUMNS as $key => $names) {
            $found = array_values(array_intersect($names, $header))[0] ?? null;
            if ($found !== null) {
                $places[$key] = (int) array_search($found, $header, true);
            }
        }
        if (! $handle || ! isset($places['email'])) {
            throw ValidationException::withMessages(['file' => 'The first line must name the columns, and one of them must be "email".']);
        }

        return (function () use ($handle, $delimiter, $places) {
            while (($row = fgetcsv($handle, null, $delimiter, '"', '')) !== false) {
                if ($row !== [null]) {
                    yield array_map(fn (int $i) => mb_scrub(trim((string) ($row[$i] ?? ''))), $places);
                }
            }
            fclose($handle);
        })();
    }

    /** @return Generator<int, array<string, string>> */
    public function text(string $text): Generator
    {
        $text = preg_replace(['/\s*[\[(]\s*at\s*[\])]\s*/i', '/\s*[\[(]\s*dot\s*[\])]\s*/i'], ['@', '.'], $text) ?? $text;
        $address = '[a-z0-9][a-z0-9._%+\'-]*@(?:[a-z0-9-]+\.)+[a-z]{2,}';

        foreach (preg_split('/\R/u', $text) ?: [] as $line) {
            preg_match_all("/{$address}/i", $line, $found, PREG_OFFSET_CAPTURE);
            $from = 0;
            foreach ($found[0] as [$email, $at]) {
                yield ['email' => $email, 'name' => $this->nameBefore(substr($line, $from, $at - $from)), 'text' => '1'];
                $from = $at + strlen($email);
            }
        }
    }

    /** Two to five words that look like a name, directly before the address. */
    private function nameBefore(string $before): string
    {
        $word = "\p{Lu}[\p{L}.'’-]*";

        return preg_match("/({$word}(?:\h+{$word}){1,4})[\h<(,;:|\"-]*$/u", mb_scrub($before), $m) === 1 ? $m[1] : '';
    }
}
