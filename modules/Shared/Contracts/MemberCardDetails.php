<?php

namespace Modules\Shared\Contracts;

/** What the membership card shows besides the membership itself. For the Membership module, which may not use profiles or claims. */
interface MemberCardDetails
{
    public function hasPhoto(int $userId): bool;

    /**
     * For the member's own pages. `visibility` is who can open the address, "private" also when staff hid the profile.
     *
     * @return array{url: string, visibility: string, photo_url: ?string}|null
     */
    public function profile(int $userId): ?array;

    /** The member's profile photo as the bytes of a square JPEG. */
    public function photo(int $userId): ?string;

    /**
     * Current affiliations with a check that is valid today, and what was checked.
     *
     * Checked affiliations come first; `email_only` marks one that only a work e-mail supports.
     *
     * @return list<array{organization: string, checked: string, email_only: bool}>
     */
    public function affiliations(int $userId): array;
}
