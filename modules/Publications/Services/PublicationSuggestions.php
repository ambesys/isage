<?php

namespace Modules\Publications\Services;

use Illuminate\Support\Facades\DB;
use Modules\Identity\Models\User;
use Modules\Integrations\Models\LinkedIdentifier;
use Modules\Integrations\Registries\RegistryUnavailable;
use Modules\Integrations\Registries\WorkFinder;
use Modules\Publications\Models\PublicationClaim;

/**
 * Works that carry the ORCID iD the member typed. They are only offered: the
 * member still opens each one and chooses which author they are. Works that
 * merely have a similar name are never offered (integration spec, section 4).
 */
class PublicationSuggestions
{
    public function __construct(private readonly WorkFinder $works) {}

    public function orcid(User $user): ?string
    {
        return LinkedIdentifier::query()->where('user_id', $user->id)->where('type', 'orcid')->whereNotIn('status', LinkedIdentifier::HIDDEN)->value('value');
    }

    /**
     * @return array{works: array<int, array{doi: string, title: string, year: int|null}>, more: bool}
     *
     * @throws RegistryUnavailable
     */
    public function for(User $user, string $orcid, int $page): array
    {
        $found = $this->works->byOrcid($orcid, $page);
        $dois = array_column($found['works'], 'doi');
        $known = PublicationClaim::query()->where('user_id', $user->id)->whereHas('publication', fn ($q) => $q->whereIn('doi', $dois))->with('publication')->get()->pluck('publication.doi')
            ->merge(DB::table('publication_dismissals')->where('user_id', $user->id)->whereIn('doi', $dois)->pluck('doi'))->flip();

        return ['works' => array_values(array_filter($found['works'], fn (array $work) => ! $known->has($work['doi']))), 'more' => $found['total'] > $page * WorkFinder::PAGE];
    }

    public function dismiss(User $user, string $doi): void
    {
        DB::table('publication_dismissals')->insertOrIgnore(['user_id' => $user->id, 'doi' => $doi]);
    }
}
