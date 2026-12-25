<?php

namespace Modules\Identity\Enums;

/**
 * Groups academic roles for directories (/researchers, /educators) and the
 * membership category, which follows the primary role (decision D3).
 */
enum RoleGroup: string
{
    case Researcher = 'researcher';
    case Educator = 'educator';
    case Editorial = 'editorial';
    case Student = 'student';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Researcher => 'Research',
            self::Educator => 'Teaching & academic staff',
            self::Editorial => 'Publishing & peer review',
            self::Student => 'Students',
            self::Other => 'Other',
        };
    }
}
