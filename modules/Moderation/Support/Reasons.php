<?php

namespace Modules\Moderation\Support;

/** Why a member is reported, and why staff act. */
final class Reasons
{
    public const LABELS = [
        'impersonation' => 'Pretends to be someone else',
        'false_information' => 'False information about degrees, work or publications',
        'harassment' => 'Harassment, threats or hate',
        'unsuitable' => 'Offensive or unsuitable text or photo',
        'privacy' => "Shows someone's private information",
        'spam' => 'Advertising, spam or paid authorship',
        'minor_safety' => 'Safety of someone under 18',
        'other' => 'Something else',
    ];

    /** Staff see these first. */
    public const URGENT = ['harassment', 'privacy', 'minor_safety'];

    /** @return array<int, array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (string $value, string $label) => ['value' => $value, 'label' => $label], array_keys(self::LABELS), self::LABELS);
    }
}
