<?php

namespace Modules\Search\Support;

final class EntityType
{
    /** The entity ID of a person is their user ID. */
    public const PERSON = 'person';

    public const ORGANIZATION = 'organization';

    public const PUBLICATION = 'publication';

    public const ALL = [self::PERSON, self::ORGANIZATION, self::PUBLICATION];
}
