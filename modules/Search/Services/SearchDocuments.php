<?php

namespace Modules\Search\Services;

use Illuminate\Support\Facades\DB;
use Modules\Identity\Models\AcademicRole;
use Modules\Integrations\Models\LinkedIdentifier;
use Modules\Integrations\Models\SubjectArea;
use Modules\Integrations\Ror\RorDirectory;
use Modules\Organizations\Models\Organization;
use Modules\Profiles\Models\IndividualProfile;
use Modules\Profiles\Models\OrganizationAffiliation;
use Modules\Profiles\Services\ProfileSubjects;
use Modules\Profiles\Services\ProfileVisibility;
use Modules\Publications\Models\Publication;
use Modules\Search\Contracts\SearchEngine;
use Modules\Search\Support\Audience;
use Modules\Search\Support\ExpertChoices;
use Modules\Search\Support\Regions;

/**
 * Writes the search copy. The text is a fixed list of fields. Contact details,
 * e-mail addresses, links, the biography and iSage IDs are never in it.
 */
class SearchDocuments
{
    private const AUTHORS = 100;

    public function __construct(
        private readonly SearchEngine $engine,
        private readonly SearchVisibility $visibility,
        private readonly ProfileVisibility $profiles,
        private readonly RorDirectory $ror,
    ) {}

    public function refresh(string $type, int $id): void
    {
        $documents = [];
        foreach (Audience::ALL as $audience) {
            $entity = $this->visibility->visible($type, [$id], $audience)->get($id);
            $document = match (true) {
                $entity instanceof IndividualProfile => $this->person($entity, $audience),
                $entity instanceof Organization => $this->organization($entity),
                $entity instanceof Publication => $this->publication($entity),
                default => null,
            };
            if ($document !== null) {
                $documents[$audience] = $document;
            }
        }

        $this->engine->put($type, $id, $documents);
    }

    /** @return array{title: string, body: string, country_code: string|null, facets: array<string, array<int, string>>} */
    private function person(IndividualProfile $profile, string $audience): array
    {
        $can = fn (string $section) => $this->profiles->canViewSection(Audience::viewer($audience), $profile, $section);
        $userId = $profile->user_id;

        $roles = $can('roles') ? $profile->user->academicRoles : collect();
        $subjects = $can('subjects') ? ProfileSubjects::for($userId) : collect();
        $affiliations = $can('affiliations')
            ? OrganizationAffiliation::query()->with('organization')->where('user_id', $userId)->where('is_current', true)->get()
            : collect();
        $workplaces = $affiliations->map(fn (OrganizationAffiliation $a) => $a->organization)->filter(fn (?Organization $o) => $o !== null && $o->isPublic());
        $interests = $can('interests')
            ? DB::table('profile_research_interests')->join('research_interests', 'research_interests.id', '=', 'research_interest_id')->where('user_id', $userId)->pluck('research_interests.name')
            : collect();

        return [
            'title' => $profile->display_name,
            'body' => $this->text([
                $profile->headline, $profile->city, $profile->countryName(),
                ...$roles->pluck('name'),
                ...$affiliations->pluck('position_title'),
                ...$affiliations->pluck('organization_name_text'),
                ...$workplaces->pluck('official_name'),
                ...$workplaces->pluck('short_name'),
                ...$subjects->pluck('name'),
                ...$interests,
            ]),
            'country_code' => $profile->country_code,
            'facets' => [
                'role' => $roles->map(fn (AcademicRole $r) => $r->code)->values()->all(),
                'subject' => $subjects->flatMap(fn (SubjectArea $s) => $this->withParents($s))->unique()->values()->all(),
                'organization' => $workplaces->map(fn (Organization $o) => (string) $o->id)->values()->all(),
                'region' => array_filter([Regions::of($profile->country_code)]),
                // Never in the copy for visitors, so nobody can look for it without signing in.
                'open_to' => $audience === Audience::MEMBERS ? array_values(array_filter(array_keys(ExpertChoices::LABELS), fn (string $p) => $profile->user->preferences->getAttribute($p) === true)) : [],
            ],
        ];
    }

    /** @return array{title: string, body: string, kind: string, country_code: string, facets: array<string, array<int, string>>} */
    private function organization(Organization $organization): array
    {
        // ROR knows the other names: abbreviations, former names and names in other languages.
        $rorId = $organization->rorId()->value('value');
        $names = $rorId !== null ? $this->ror->find($rorId)?->names_search : null;

        $numbers = $organization->identifiers()->whereNotIn('status', LinkedIdentifier::HIDDEN)->pluck('value'); // ISSN, ROR ID and so on

        return [
            'title' => $organization->official_name,
            'body' => $this->text([$organization->short_name, $names, $organization->city, $organization->countryName(), $organization->type->name, ...$organization->departments()->pluck('name'), ...$numbers]),
            'kind' => $organization->type->code,
            'country_code' => $organization->country_code,
            'facets' => ['status' => $organization->verification_status === 'verified' && $organization->isClaimed() ? ['verified'] : []],
        ];
    }

    /** @return array{title: string, body: string, kind: string, year: int|null, facets: array<string, array<int, string>>} */
    private function publication(Publication $publication): array
    {
        $subjects = $publication->subjects()->with('parent.parent.parent')->get();

        return [
            'title' => $publication->title,
            'body' => $this->text([
                $publication->container, $publication->publisher, $publication->doi,
                ...$publication->authors()->limit(self::AUTHORS)->pluck('name'),
                ...$subjects->pluck('name'),
            ]),
            'kind' => $publication->type,
            'year' => $publication->year,
            'facets' => ['has' => array_keys(array_filter(['open_licence' => $publication->license !== null, 'doi' => $publication->doi !== null])), 'subject' => $subjects->flatMap(fn (SubjectArea $s) => $this->withParents($s))->unique()->values()->all()],
        ];
    }

    /**
     * So that a search in a broad field also finds its narrow topics.
     *
     * @return array<int, string>
     */
    private function withParents(SubjectArea $subject): array
    {
        $slugs = [];
        for ($s = $subject; $s !== null && $s->level >= SubjectArea::FIELD; $s = $s->parent) {
            $slugs[] = $s->slug;
        }

        return $slugs;
    }

    /** @param array<int, string|null> $parts */
    private function text(array $parts): string
    {
        return implode(' | ', array_unique(array_filter($parts, fn (?string $p) => $p !== null && $p !== '')));
    }
}
