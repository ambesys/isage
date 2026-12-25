<?php

namespace Modules\Shared\Enums;

/**
 * Who may see a piece of member content (PRD 3.4 "Profile sections").
 */
enum Visibility: string
{
    case Public = 'public';
    case Members = 'members';
    case Connections = 'connections';
    case Private = 'private';

    public function label(): string
    {
        return match ($this) {
            self::Public => 'Public',
            self::Members => 'Members only',
            self::Connections => 'Connections only',
            self::Private => 'Only me',
        };
    }

    /** @return array<int, array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $v) => ['value' => $v->value, 'label' => $v->label()], self::cases());
    }
}
