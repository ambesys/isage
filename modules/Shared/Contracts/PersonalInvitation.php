<?php

namespace Modules\Shared\Contracts;

/** The link a member can send to colleagues. We never ask for the colleagues' addresses. */
interface PersonalInvitation
{
    /** @return array{url: string, joined: int}|null null while nobody can sign up */
    public function for(int $userId): ?array;
}
