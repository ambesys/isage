<?php

namespace Modules\Networking\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Modules\Identity\Models\User;
use Modules\Profiles\Models\IndividualProfile;
use Modules\Profiles\Services\ProfileVisibility;
use Modules\Profiles\Support\ViewerContext;

/** A member's own lists of other members. Profiles they may not see any more stay without a name, so they can be removed. */
class MemberRows
{
    private const PER_PAGE = 20;

    public function __construct(private readonly ProfileVisibility $visibility) {}

    /**
     * @param  Builder  $query  selects the other member's user id as `id`, and optionally `reason` and the date as `at`
     * @return LengthAwarePaginator<int, array{id: string, name: string|null, detail: string|null, url: string|null, reason: string|null, date: string|null}>
     */
    public function page(User $user, Builder $query, string $page): LengthAwarePaginator
    {
        $rows = $query->paginate(self::PER_PAGE, pageName: $page)->withQueryString();
        $profiles = IndividualProfile::query()->with('user')->whereIn('user_id', collect($rows->items())->pluck('id'))->get()->keyBy('user_id');

        return $rows->through(function (object $row) use ($profiles, $user): array {
            $profile = $profiles->get($row->id);
            $sees = $profile !== null && $this->visibility->canViewProfile(ViewerContext::for($user, $profile), $profile);

            return [
                'id' => (string) $profile?->user->ulid,
                'name' => $sees ? $profile->display_name : null,
                'detail' => $sees ? $profile->headline : null,
                'url' => $sees ? $profile->publicUrl() : null,
                'reason' => Connections::REASONS[$row->reason ?? ''] ?? null,
                'date' => isset($row->at) ? Carbon::parse($row->at)->toFormattedDateString() : null,
            ];
        });
    }
}
