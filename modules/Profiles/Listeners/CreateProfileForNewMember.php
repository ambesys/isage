<?php

namespace Modules\Profiles\Listeners;

use Modules\Identity\Events\IndividualRegistered;
use Modules\Platform\Services\Slugs;
use Modules\Profiles\Models\IndividualProfile;

/**
 * Runs synchronously inside the registration transaction.
 */
class CreateProfileForNewMember
{
    public function __construct(private readonly Slugs $slugs) {}

    public function handle(IndividualRegistered $event): void
    {
        $displayName = trim($event->givenName.' '.($event->familyName ?? ''));

        IndividualProfile::query()->create([
            'user_id' => $event->user->id,
            'username' => $this->slugs->unique(
                $displayName,
                fn (string $slug) => IndividualProfile::withTrashed()->where('username', $slug)->exists(),
            ),
            'title' => $event->title,
            'given_name' => $event->givenName,
            'family_name' => $event->familyName,
            'display_name' => $displayName,
            'country_code' => $event->countryCode,
            'visibility' => 'public',
            'setup_pending' => true,
        ]);
    }
}
