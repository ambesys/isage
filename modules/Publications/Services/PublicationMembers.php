<?php

namespace Modules\Publications\Services;

use Illuminate\Support\Collection;
use Modules\Identity\Models\User;
use Modules\Profiles\Models\IndividualProfile;
use Modules\Profiles\Services\ProfileVisibility;
use Modules\Profiles\Support\ViewerContext;
use Modules\Publications\Models\Publication;
use Modules\Publications\Models\PublicationClaim;

/** Which members a viewer may see on a publication page. */
class PublicationMembers
{
    public function __construct(private readonly ProfileVisibility $visibility) {}

    /** @return Collection<int, PublicationClaim> with the profile loaded as `profile` */
    public function visibleTo(Publication $publication, ?User $viewer): Collection
    {
        return $this->visible($publication, fn (IndividualProfile $p) => ViewerContext::for($viewer, $p));
    }

    /** @return Collection<int, PublicationClaim> for a kind of viewer instead of one person */
    public function visibleAs(Publication $publication, ViewerContext $viewer): Collection
    {
        return $this->visible($publication, fn () => $viewer);
    }

    /**
     * @param  \Closure(IndividualProfile): ViewerContext  $viewer
     * @return Collection<int, PublicationClaim>
     */
    private function visible(Publication $publication, \Closure $viewer): Collection
    {
        $claims = $publication->claims()->with('author')->whereNotIn('status', PublicationClaim::HIDDEN)->get();
        $profiles = IndividualProfile::query()->with('user.preferences')->whereIn('user_id', $claims->pluck('user_id'))->get()
            ->filter(fn (IndividualProfile $p) => $this->visibility->canViewSection($viewer($p), $p, 'publications'))->keyBy('user_id');

        return $claims->filter(fn (PublicationClaim $c) => $profiles->has($c->user_id))
            ->each(fn (PublicationClaim $c) => $c->setRelation('profile', $profiles[$c->user_id]))->values()->toBase();
    }

    /** Search engines need a confirmed author, and everyone named here must allow them. */
    public function indexable(Publication $publication): bool
    {
        $public = $this->visibleTo($publication, null);

        return $public->contains(fn (PublicationClaim $c) => $c->status === 'confirmed')
            && $public->every(fn (PublicationClaim $c) => $c->profile->user->preferences->indexing_opt_in && ! $c->profile->user->is_demo);
    }
}
