<?php

namespace Modules\Platform\Enums;

enum SettingType: string
{
    case String = 'string';
    case Text = 'text';
    case Bool = 'bool';
    case Int = 'int';
    case Email = 'email';
    case Url = 'url';
    case Color = 'color';
    case Date = 'date';

    /** Convert a raw DB string into the typed PHP value. */
    public function cast(?string $raw): mixed
    {
        if ($raw === null) {
            return null;
        }

        return match ($this) {
            self::Bool => filter_var($raw, FILTER_VALIDATE_BOOL),
            self::Int => (int) $raw,
            default => $raw,
        };
    }

    /** Convert a typed PHP value into the DB string representation. */
    public function serialize(mixed $value): string
    {
        return match ($this) {
            self::Bool => $value ? '1' : '0',
            self::Int => (string) (int) $value,
            self::Color => strtoupper((string) $value),
            default => trim((string) $value),
        };
    }
}
