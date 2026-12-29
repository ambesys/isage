<?php

namespace Modules\Profiles\Services;

use Illuminate\Support\Facades\DB;
use Modules\Profiles\Models\ResearchInterest;

/** The research interests of a member, in the member's own order. */
class ProfileInterests
{
    public const MAX = 15;

    /** @return array<string, list<mixed>> */
    public static function rules(string $presence = 'present'): array
    {
        return ['interests' => [$presence, 'array', 'max:'.self::MAX], 'interests.*' => ['string', 'min:2', 'max:80']];
    }

    /** @return list<string> */
    public function of(int $userId): array
    {
        return array_values(DB::table('profile_research_interests')
            ->join('research_interests', 'research_interests.id', '=', 'research_interest_id')
            ->where('user_id', $userId)->orderBy('sort_order')->pluck('name')->all());
    }

    /** @param array<string> $names replaces the whole list */
    public function save(int $userId, array $names): void
    {
        DB::transaction(function () use ($names, $userId) {
            $sync = [];
            foreach (array_values(array_unique(array_map('trim', $names))) as $i => $name) {
                $sync[ResearchInterest::findOrCreateByName($name)->id] = ['sort_order' => $i];
            }
            DB::table('profile_research_interests')->where('user_id', $userId)->delete();
            foreach ($sync as $interestId => $pivot) {
                DB::table('profile_research_interests')->insert(['user_id' => $userId, 'research_interest_id' => $interestId] + $pivot);
            }
        });
    }
}
