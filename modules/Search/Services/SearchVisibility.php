<?php

namespace Modules\Search\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Modules\Membership\Enums\MembershipStatus;
use Modules\Membership\Models\Membership;
use Modules\Organizations\Models\Organization;
use Modules\Profiles\Models\IndividualProfile;
use Modules\Profiles\Services\ProfileVisibility;
use Modules\Publications\Models\Publication;
use Modules\Publications\Services\PublicationMembers;
use Modules\Search\Support\Audience;
use Modules\Search\Support\EntityType;

/**
 * The one rule for what search and directories may show. It is applied when
 * the search copy is written and again when results are shown, so an outdated
 * copy cannot reveal anything.
 */
class SearchVisibility
{
    public function __construct(
        private readonly ProfileVisibility $profiles,
        private readonly PublicationMembers $publications,
    ) {}

    /**
     * @param  array<int, int>  $ids
     * @return Collection<int, covariant Model> by entity ID, only what this audience may find
     */
    public function visible(string $type, array $ids, string $audience): Collection
    {
        return match ($type) {
            EntityType::PERSON => $this->people($ids, $audience),
            EntityType::ORGANIZATION => Organization::query()->with('type')->public()->whereKey($ids)->get()->keyBy('id')->toBase(),
            EntityType::PUBLICATION => $this->publicationsShown($ids, $audience),
            default => throw new \InvalidArgumentException("Unknown type [{$type}]."),
        };
    }

    /**
     * Active members who let this audience see their profile and did not opt
     * out of the directories.
     *
     * @param  array<int, int>  $userIds
     * @return Collection<int, IndividualProfile>
     */
    private function people(array $userIds, string $audience): Collection
    {
        $active = Membership::query()->whereIn('user_id', $userIds)->where('status', MembershipStatus::Active)->pluck('user_id')->flip();

        return IndividualProfile::query()->with(['user.preferences', 'user.academicRoles', 'sectionVisibility'])->whereIn('user_id', $active->keys())->get()
            ->filter(fn (IndividualProfile $p) => $p->user->preferences->show_in_directories && $this->profiles->canViewProfile(Audience::viewer($audience), $p))
            ->keyBy('user_id')->toBase();
    }

    /**
     * Publications listed by at least one member whose list this audience may see.
     *
     * @param  array<int, int>  $ids
     * @return Collection<int, Publication>
     */
    private function publicationsShown(array $ids, string $audience): Collection
    {
        $publications = Publication::query()->whereKey($ids)->get()->keyBy('id')->toBase();

        return $publications->intersectByKeys($this->publications->visibleInEach($publications, Audience::viewer($audience)));
    }
}
