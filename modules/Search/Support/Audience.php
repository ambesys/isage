<?php

namespace Modules\Search\Support;

use Modules\Identity\Models\User;
use Modules\Profiles\Support\ViewerContext;

/** Who is searching. Everyone in a group finds the same things: being someone's connection adds nothing. */
final class Audience
{
    public const EVERYONE = 'public';

    public const MEMBERS = 'members';

    public const ALL = [self::EVERYONE, self::MEMBERS];

    public static function of(?User $viewer): string
    {
        return $viewer !== null && $viewer->isActive() && $viewer->hasVerifiedEmail() ? self::MEMBERS : self::EVERYONE;
    }

    /** The same audience in the terms of the visibility engine. */
    public static function viewer(string $audience): ViewerContext
    {
        return ViewerContext::preview($audience === self::MEMBERS ? 'member' : 'public');
    }
}
