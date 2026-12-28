<?php

namespace Modules\Profiles\Services;

use Modules\Profiles\Models\IndividualProfile;

/** Addresses of profile photos for a whole list, in one go. */
class ProfilePhotos
{
    /**
     * @param  array<int, int|null>  $userIds
     * @return array<int, string> by user ID; people without a photo are missing
     */
    public static function urls(array $userIds): array
    {
        $urls = [];
        $profiles = IndividualProfile::query()->with('photo')->whereIn('user_id', array_filter($userIds))->whereNotNull('photo_media_id')->get();
        foreach ($profiles as $profile) {
            if ($profile->photo) {
                $urls[$profile->user_id] = $profile->photo->url();
            }
        }

        return $urls;
    }
}
