<?php

namespace Modules\Identity\Google;

use Illuminate\Support\Str;

/** Who signed in at Google. The subject never changes; the address can. */
final readonly class GooglePerson
{
    public function __construct(
        public string $subject,
        public string $email,
        public bool $ownsEmail,
        public string $givenName,
        public string $familyName,
    ) {}

    public static function isGmail(string $email): bool
    {
        return Str::endsWith($email, ['@gmail.com', '@googlemail.com']);
    }

    /** @param array<string, mixed> $claims */
    public static function fromClaims(array $claims): self
    {
        $text = fn (string $key, int $max) => mb_substr(trim(is_string($claims[$key] ?? null) ? $claims[$key] : ''), 0, $max);
        $email = mb_strtolower($text('email', 254));

        return new self(
            subject: $text('sub', 191),
            email: $email,
            // Google can speak for its own addresses and those of its Workspace customers. For any other
            // address it only checked once, maybe years ago, and it may belong to someone else by now.
            ownsEmail: ($claims['email_verified'] ?? false) === true && (self::isGmail($email) || $text('hd', 190) !== ''),
            givenName: $text('given_name', 100),
            familyName: $text('family_name', 100),
        );
    }
}
