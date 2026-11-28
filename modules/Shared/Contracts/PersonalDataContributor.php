<?php

namespace Modules\Shared\Contracts;

/**
 * Implemented by every module that stores personal data about a member.
 * Implementations are tagged `personal-data` in the container. The Identity
 * module calls them to build a data export (GDPR access) and to anonymise an
 * account when a deletion request completes. Each module only touches its own tables.
 */
interface PersonalDataContributor
{
    /** Short key used as the folder/file name inside the export ZIP. */
    public function key(): string;

    /**
     * The member's own data, as plain arrays (JSON-serialisable).
     *
     * @return array<string, mixed>
     */
    public function export(int $userId): array;

    /**
     * Files to include in the export: path inside the ZIP => [disk, path].
     *
     * @return array<string, array{0: string, 1: string}>
     */
    public function files(int $userId): array;

    /** Remove or anonymise this module's personal data for the user. Runs inside a transaction. */
    public function anonymise(int $userId): void;
}
