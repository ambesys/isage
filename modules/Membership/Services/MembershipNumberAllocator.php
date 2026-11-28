<?php

namespace Modules\Membership\Services;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Modules\Membership\Models\Membership;
use Modules\Membership\Models\MembershipNumberFormat;
use Modules\Membership\Models\MembershipNumberSequence;
use Modules\Membership\Models\MembershipType;
use RuntimeException;

/**
 * Allocates membership numbers (D3): one row-locked sequence per scope key
 * (year, or code + year). Must run inside the issuing transaction so the
 * lock is held until the membership row is saved. Numbers are never
 * decremented or reused; gaps after a rollback are acceptable. The unique
 * index on memberships.membership_number is the final guard.
 */
class MembershipNumberAllocator
{
    public function __construct(private readonly NumberFormats $formats) {}

    /** @return array{number: string, format: MembershipNumberFormat, sequence: int} */
    public function allocate(MembershipType $type, CarbonInterface $at): array
    {
        if (DB::transactionLevel() === 0) {
            throw new RuntimeException('Membership numbers must be allocated inside a database transaction.');
        }

        $format = $this->formats->current();
        $year = (int) $at->format('Y');
        $scopeKey = $format->sequence_scope === 'type_year' ? "{$type->code}-{$year}" : (string) $year;

        MembershipNumberSequence::query()->insertOrIgnore([
            'scope_key' => $scopeKey, 'last_value' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);

        // A number can only already exist if the format or scope changed mid-year; skip forward.
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $sequence = MembershipNumberSequence::query()->where('scope_key', $scopeKey)->lockForUpdate()->firstOrFail();
            $next = $sequence->last_value + 1;
            $sequence->forceFill(['last_value' => $next])->save();

            $number = NumberFormats::format($format->pattern, $format->prefix, $type->code, $year, $next);
            if (! Membership::query()->where('membership_number', $number)->exists()) {
                return ['number' => $number, 'format' => $format, 'sequence' => $next];
            }
        }

        throw new RuntimeException("Could not allocate a free membership number in scope {$scopeKey}.");
    }
}
