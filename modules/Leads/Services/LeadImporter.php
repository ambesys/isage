<?php

namespace Modules\Leads\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\LazyCollection;
use Illuminate\Support\Str;
use Modules\Identity\Models\User;
use Modules\Leads\Models\Lead;
use Modules\Leads\Models\LeadImport;
use Modules\Platform\Services\Audit;
use Modules\Verification\Models\BlockedDomain;
use Symfony\Component\Intl\Countries;

/** Adds leads and leaves out everyone we should not or cannot write to. Sends nothing. */
class LeadImporter
{
    private const CHUNK = 500;

    public function __construct(private readonly Suppressions $suppressions, private readonly Audit $audit) {}

    /** @param iterable<int, array<string, string>> $rows */
    public function import(iterable $rows, string $label, string $method, string $basis, User $staff, ?int $referrerId = null, ?string $reason = null): LeadImport
    {
        $import = LeadImport::query()->create(['label' => $label, 'method' => $method, 'basis' => $basis, 'reason' => $reason, 'counts' => [], 'added_by' => $staff->id]);
        $counts = ['added' => 0];
        $seen = [];

        foreach (LazyCollection::make(fn () => yield from $rows)->chunk(self::CHUNK) as $chunk) {
            $good = [];
            foreach ($chunk as $row) {
                ['email' => $email, 'problem' => $problem] = LeadAddress::check($row['email'] ?? '', isset($row['text']));
                $why = $this->optedOut($row) ?? $problem ?? ($basis === LeadImport::RELATED ? $this->protected($row, $email) : null) ?? (isset($seen[$email]) ? 'repeated' : null);
                if ($why !== null) {
                    $counts[$why] = ($counts[$why] ?? 0) + 1;

                    continue;
                }
                $seen[$email] = true;
                $good[$email] = $row;
            }
            foreach ($this->unusable(array_map('strval', array_keys($good))) as $email => $why) {
                $counts[$why] = ($counts[$why] ?? 0) + 1;
                unset($good[$email]);
            }

            $new = [];
            foreach ($good as $email => $row) {
                $new[] = [
                    'ulid' => (string) Str::ulid(), 'email' => $email, 'email_domain' => Str::after($email, '@'),
                    'name' => $this->clean($row['name'] ?? '', 160), 'affiliation' => $this->clean($row['affiliation'] ?? '', 190), 'country_code' => $this->country($row['country'] ?? ''),
                    'status' => 'new', 'lead_import_id' => $import->id, 'added_by' => $staff->id, 'referrer_id' => $referrerId, 'created_at' => now(), 'updated_at' => now(),
                ];
            }
            $counts['added'] += DB::table('leads')->insertOrIgnore($new);
        }

        $import->update(['counts' => $counts]);
        $this->audit->record('leads.imported', $import, ['label' => $label, 'method' => $method, 'basis' => $basis] + $counts, $staff->id, 'admin');

        return $import;
    }

    /** @param array<string, string> $row */
    private function optedOut(array $row): ?string
    {
        $no = fn (string $v) => in_array(mb_strtolower($v), ['no', '0', 'false', 'n', 'inactive'], true);

        return match (true) {
            isset($row['active']) && ($row['active'] === '' || $no($row['active'])) => 'inactive',
            ! in_array(mb_strtolower($row['unsubscribed'] ?? ''), ['', '0', 'no', 'false', 'null'], true) => 'inactive',
            preg_match('/invalid|bounce|inactive|unsubscribed|complain/i', $row['state'] ?? '') === 1 => 'inactive',
            preg_match(LeadImport::REFUSED_SOURCE, $row['source'] ?? '') === 1 => 'collected',
            default => null,
        };
    }

    /**
     * People who did not ask us are left out when their country or the ending of their address is European.
     *
     * @param  array<string, string>  $row
     */
    private function protected(array $row, string $email): ?string
    {
        $country = $this->country($row['country'] ?? '');
        $ending = mb_strtoupper(Str::afterLast($email, '.'));

        return in_array($country, LeadImport::EUROPE, true) || in_array($ending, [...LeadImport::EUROPE, 'UK', 'EU'], true) ? 'europe' : null;
    }

    /**
     * @param  list<string>  $emails
     * @return array<string, string>
     */
    private function unusable(array $emails): array
    {
        $domains = array_values(array_unique(array_map(fn (string $e) => Str::after($e, '@'), $emails)));
        $throwaway = BlockedDomain::query()->where('kind', 'disposable')->whereIn('domain', $domains)->pluck('domain')->all();
        $known = Lead::query()->whereIn('email', $emails)->pluck('email')->all();
        $members = User::query()->whereIn('email', $emails)->pluck('email')->map(fn (string $e) => mb_strtolower($e))->all();
        $suppressed = $this->suppressions->among($emails);

        $out = [];
        foreach ($emails as $email) {
            $why = match (true) {
                in_array($email, $suppressed, true) => 'do_not_contact',
                in_array($email, $members, true) => 'member',
                in_array($email, $known, true) => 'known',
                in_array(Str::after($email, '@'), $throwaway, true) => 'throwaway',
                default => null,
            };
            if ($why !== null) {
                $out[$email] = $why;
            }
        }

        return $out;
    }

    private function clean(string $value, int $max): ?string
    {
        $value = trim(preg_replace(['/\S+@\S+/', '/[\p{C}\s]+/u'], [' ', ' '], $value) ?? '', " \t,;:|=+-'\"");

        return preg_match('/\p{L}{2,}/u', $value) === 1 ? mb_substr($value, 0, $max) : null;
    }

    private function country(string $code): ?string
    {
        $code = mb_strtoupper(trim($code));

        return match (true) {
            strlen($code) === 2 && Countries::exists($code) => $code,
            strlen($code) === 3 && Countries::alpha3CodeExists($code) => Countries::getAlpha2Code($code),
            default => null,
        };
    }
}
