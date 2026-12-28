<?php

namespace Modules\Platform\Services;

use Modules\Shared\Enums\PublicIdKind;
use Modules\Shared\Support\PublicId;

/**
 * Draws random, well-formed IDs that contain no offensive word and no
 * character that is easily misread. Uniqueness is
 * the allocator's job. The word list applies to new IDs only.
 */
class PublicIdGenerator
{
    /** Digits and letters people read as another letter. */
    private const LOOKALIKES = [
        'A' => 'A4', 'B' => 'B8', 'E' => 'E3', 'G' => 'G69', 'I' => '1', 'L' => '1', 'O' => '0Q',
        'S' => 'S5', 'T' => 'T7', 'U' => 'V', 'Z' => 'Z2',
    ];

    private const BLOCKED = [
        'ANAL', 'ANUS', 'ARSE', 'ASS', 'BITCH', 'BOOB', 'CHINK', 'CHOOT', 'CHUT', 'COCK', 'COON', 'CRAP', 'CUM', 'CUNT', 'DAMN',
        'DICK', 'DIE', 'DYKE', 'FAG', 'FUCK', 'FUK', 'GAND', 'GOOK', 'HEIL', 'HELL', 'HOMO', 'ISIS', 'JIZZ', 'KIKE', 'KILL',
        'KKK', 'LUND', 'MERDE', 'MIERDA', 'NAZI', 'NIGGA', 'NIGGER', 'PAKI', 'PEDO', 'PENIS', 'PISS', 'POOP', 'PORN', 'PUTA',
        'PUTO', 'RAPE', 'RAND', 'SCUM', 'SEX', 'SHIT', 'SLUT', 'SPIC', 'TIT', 'TURD', 'TWAT', 'VAGINA', 'WANK', 'WHORE',
    ];

    public function generate(PublicIdKind $kind): string
    {
        do {
            $id = $this->candidate($kind);
        } while (! PublicId::wellFormed($kind, $id) || ! self::clear($id) || self::offensive($id));

        return $id;
    }

    /** The check character can be any of the 32, so the whole ID is tested. */
    private static function clear(string $id): bool
    {
        return strspn($id, PublicId::CLEAR) === strlen($id);
    }

    public static function offensive(string $id): bool
    {
        static $pattern = null;
        $pattern ??= '/'.implode('|', array_map(
            fn (string $word) => implode('', array_map(fn (string $c) => '['.(self::LOOKALIKES[$c] ?? $c).']', str_split($word))),
            self::BLOCKED,
        )).'/';

        return preg_match($pattern, $id) === 1;
    }

    private function candidate(PublicIdKind $kind): string
    {
        $body = '';
        for ($i = 1; $i < $kind->length(); $i++) {
            $body .= PublicId::CLEAR[random_int(0, strlen(PublicId::CLEAR) - 1)];
        }

        return $body.PublicId::checkCharacter($body);
    }
}
