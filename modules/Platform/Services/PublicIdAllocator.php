<?php

namespace Modules\Platform\Services;

use Illuminate\Support\Facades\DB;
use Modules\Platform\Models\PublicIdReservation;
use Modules\Shared\Enums\PublicIdKind;
use Modules\Shared\Support\PublicId;
use RuntimeException;

/**
 * Reserves public IDs (D3). Every issued ID stays in `public_ids` forever, so
 * it is never reused, even if the record it belonged to is removed. Must run
 * inside the transaction that saves the ID on its record.
 */
class PublicIdAllocator
{
    private const ATTEMPTS = 20;

    public function __construct(private readonly PublicIdGenerator $generator) {}

    public function allocate(PublicIdKind $kind): string
    {
        if (DB::transactionLevel() === 0) {
            throw new RuntimeException('Public IDs must be allocated inside a database transaction.');
        }

        for ($attempt = 0; $attempt < self::ATTEMPTS; $attempt++) {
            $id = $this->generator->generate($kind);

            // The unique index decides: 0 inserted rows means the ID is taken, so draw again.
            $inserted = PublicIdReservation::query()->insertOrIgnore([
                'value' => $id, 'kind' => $kind->value, 'format_version' => PublicId::FORMAT_VERSION, 'created_at' => now(),
            ]);

            if ($inserted === 1) {
                return $id;
            }
        }

        throw new RuntimeException("Could not allocate a free {$kind->value} ID.");
    }
}
