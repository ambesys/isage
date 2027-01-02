<?php

namespace Modules\Profiles\Services;

use Modules\Profiles\Models\IndividualProfile;
use Modules\Profiles\Support\ProfileSections;
use Modules\Profiles\Support\ViewerContext;
use Modules\Shared\Enums\Visibility;

/**
 * The single visibility engine. Public pages, Inertia previews, and (later)
 * the API, search index and sitemaps must all go through this class.
 */
class ProfileVisibility
{
    public function canViewProfile(ViewerContext $viewer, IndividualProfile $profile): bool
    {
        if ($viewer->isOwner) {
            return true;
        }

        $user = $profile->user;
        if ($viewer->isBlocked || $profile->hidden_at !== null || $user->trashed() || ! $user->isActive() || ! $user->hasVerifiedEmail() || $profile->trashed()) {
            return false;
        }

        return $this->allows($profile->visibility, $viewer);
    }

    public function canViewSection(ViewerContext $viewer, IndividualProfile $profile, string $section): bool
    {
        if (! ProfileSections::isShown($section) || ! $this->canViewProfile($viewer, $profile)) {
            return false;
        }

        if ($viewer->isOwner) {
            return true;
        }

        return $this->allows($profile->visibilityFor($section), $viewer);
    }

    /** For an entry with its own setting. The section's setting applies as well, so the stricter one wins. */
    public function canViewEntry(ViewerContext $viewer, Visibility $level): bool
    {
        return $viewer->isOwner || (! $viewer->isBlocked && $this->allows($level, $viewer));
    }

    /**
     * The member's own choice for each section, for Settings → Privacy.
     *
     * @return list<array{key: string, label: string, visibility: string, edit_url: string}>
     */
    public function choices(IndividualProfile $profile): array
    {
        $choices = [];
        foreach (ProfileSections::SECTIONS as $key => $label) {
            if (ProfileSections::isShown($key)) {
                $choices[] = ['key' => $key, 'label' => $label, 'visibility' => $profile->visibilityFor($key)->value, 'edit_url' => ProfileSections::editUrl($key)];
            }
        }

        return $choices;
    }

    private function allows(Visibility $level, ViewerContext $viewer): bool
    {
        return match ($level) {
            Visibility::Public => true,
            Visibility::Members => $viewer->isMember,
            Visibility::Connections => $viewer->isConnection,
            Visibility::Private => false,
        };
    }
}
