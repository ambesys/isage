<?php

namespace Modules\Membership\Services;

use Modules\Membership\Models\MembershipNumberFormat;

/**
 * Versioned membership number formats. The prefix always comes from the DB
 * setting `membership.prefix`; changing it (or the pattern) creates a new
 * format version. Numbers already issued never change.
 */
class NumberFormats
{
    public const SCOPES = ['global_year', 'type_year'];

    public function current(): MembershipNumberFormat
    {
        $format = MembershipNumberFormat::query()->where('is_current', true)->latest('id')->first();
        $prefix = (string) settings('membership.prefix');

        if ($format && $format->prefix === $prefix) {
            return $format;
        }

        return $this->createVersion($prefix, $format->pattern ?? MembershipNumberFormat::DEFAULT_PATTERN, $format->sequence_scope ?? 'global_year');
    }

    public function createVersion(string $prefix, string $pattern, string $scope, ?int $actorUserId = null): MembershipNumberFormat
    {
        MembershipNumberFormat::query()->where('is_current', true)->update(['is_current' => false]);

        return MembershipNumberFormat::query()->create([
            'prefix' => $prefix,
            'pattern' => $pattern,
            'sequence_scope' => $scope,
            'effective_from' => now()->toDateString(),
            'is_current' => true,
            'created_by' => $actorUserId,
        ]);
    }

    public static function format(string $pattern, string $prefix, string $code, int $year, int $sequence): string
    {
        $out = preg_replace_callback('/\{SEQ:(\d)\}/', fn (array $m) => str_pad((string) $sequence, (int) $m[1], '0', STR_PAD_LEFT), $pattern);

        return strtr((string) $out, ['{PREFIX}' => $prefix, '{CODE}' => $code, '{YYYY}' => (string) $year]);
    }

    /** Returns an error message, or null when the pattern is acceptable. */
    public static function validatePattern(string $pattern, string $scope): ?string
    {
        if (! in_array($scope, self::SCOPES, true)) {
            return 'Unknown sequence scope.';
        }

        foreach (['{PREFIX}', '{CODE}', '{YYYY}'] as $token) {
            if (substr_count($pattern, $token) !== 1) {
                return "The pattern must contain {$token} exactly once.";
            }
        }

        if (preg_match_all('/\{SEQ:([4-9])\}/', $pattern) !== 1) {
            return 'The pattern must contain one sequence token, {SEQ:4} to {SEQ:9}.';
        }

        $rest = preg_replace('/\{(PREFIX|CODE|YYYY|SEQ:[4-9])\}/', '', $pattern);
        if (! preg_match('#^[A-Z0-9/-]*$#', (string) $rest)) {
            return 'Only capital letters, digits, "-" and "/" are allowed between tokens.';
        }

        if (strlen(self::format($pattern, 'XXXXXXXX', 'XX', 2026, 999999999)) > 40) {
            return 'The resulting number would be longer than 40 characters.';
        }

        return null;
    }
}
