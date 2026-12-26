<?php

namespace Modules\Publications\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Integrations\Models\SubjectArea;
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

    public function subjects(int $userId): array
    {
        $counts = DB::table('publication_subjects')
            ->join('publication_claims', 'publication_claims.publication_id', '=', 'publication_subjects.publication_id')
            ->join('subject_areas', 'subject_areas.id', '=', 'publication_subjects.subject_area_id')
            ->where('publication_claims.user_id', $userId)->whereNotIn('publication_claims.status', PublicationClaim::HIDDEN)->whereNotNull('subject_areas.parent_id')
            ->selectRaw('subject_areas.parent_id, count(distinct publication_claims.publication_id) as total')
            ->groupBy('subject_areas.parent_id')->orderByDesc('total')->orderBy('subject_areas.parent_id')->limit(5)->pluck('total', 'parent_id');
        $subjects = SubjectArea::query()->with('parent.parent')->whereIn('id', $counts->keys())->where('is_active', true)->get()->keyBy('id');

        return $counts->keys()->map(fn (int $id) => $subjects->get($id)?->option())->filter()->values()->all();
    }

    public function citations(int $userId): ?array
    {
        $works = Publication::query()->whereNotNull('citations')->where('role', 'author')
            ->whereHas('claims', fn ($q) => $q->where('user_id', $userId)->where('status', 'confirmed'))->get(['id', 'citations', 'citations_checked_at']);
        $total = (int) $works->sum('citations');
        $asOf = $works->min('citations_checked_at');

        return $total === 0 || ! $asOf instanceof Carbon ? null : ['citations' => $total, 'works' => $works->count(), 'source' => 'OpenAlex', 'as_of' => $asOf];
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
            'meta' => implode(' · ', array_filter([$publication->year, $publication->typeLabel(), ($publication->role === 'editor' ? 'Editor: ' : 'Listed as ').$claim->author->name, $publication->license ? 'Open licence: '.$publication->license : null, $publication->isTyped() ? 'Details typed by the member' : null])),
            'typed' => $publication->isTyped(),
            'page_url' => $publication->publicUrl(),
            'warning' => $publication->is_retracted ? 'Retracted' : null,
            'badges' => $badges,
            'self_reported' => $badges === [],
        ];
    }
}
