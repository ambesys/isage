<?php

namespace Modules\Publications\Services;

use Illuminate\Database\Eloquent\Builder;
use Modules\Profiles\Contracts\ClaimBadges;
use Modules\Profiles\Contracts\ProfilePublications;
use Modules\Publications\Models\Publication;
use Modules\Publications\Models\PublicationClaim;

/** The publications of one member, newest first, for the profile and the member area. */
class MemberPublications implements ProfilePublications
{
    public function __construct(private readonly ClaimBadges $badges) {}

    private const ON_PROFILE = 100;

    /** @return Builder<PublicationClaim> */
    public function query(int $userId): Builder
    {
        return PublicationClaim::query()->with(['publication', 'author'])->where('user_id', $userId)
            ->orderByDesc(Publication::query()->select('year')->whereColumn('publications.id', 'publication_claims.publication_id'))->orderByDesc('id');
    }

    public function forProfile(int $userId): array
    {
        $claims = $this->query($userId)->whereNotIn('status', PublicationClaim::HIDDEN)->limit(self::ON_PROFILE)->get();
        $badges = $this->badgesFor($claims->pluck('id')->all());

        return $claims->map(fn (PublicationClaim $claim) => $this->summary($claim, $badges[$claim->id] ?? []))->all();
    }

    public function total(int $userId): int
    {
        return PublicationClaim::query()->where('user_id', $userId)->whereNotIn('status', PublicationClaim::HIDDEN)->count();
    }

    /**
     * @param  array<int, int>  $claimIds
     * @return array<int, array<int, string>>
     */
    public function badgesFor(array $claimIds): array
    {
        return $this->badges->forItems('publications', $claimIds);
    }

    /**
     * @param  array<int, string>  $badges
     * @return array<string, mixed>
     */
    public function summary(PublicationClaim $claim, array $badges = []): array
    {
        $publication = $claim->publication;

        return [
            'title' => $publication->title,
            'subtitle' => $publication->citationPlace(),
            'meta' => implode(' · ', array_filter([$publication->year, $publication->typeLabel(), ($publication->role === 'editor' ? 'Editor: ' : 'Listed as ').$claim->author->name, $publication->license ? 'Open licence: '.$publication->license : null])),
            'page_url' => $publication->publicUrl(),
            'warning' => $publication->is_retracted ? 'Retracted' : null,
            'badges' => $badges,
            'self_reported' => $badges === [],
        ];
    }
}
