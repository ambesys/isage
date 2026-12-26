<?php

namespace Modules\Publications\Actions;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Notifications\Notifications\PlatformNotice;
use Modules\Publications\Models\Publication;
use Modules\Publications\Models\PublicationClaim;

/**
 * One author of a publication is one person, so at most one member can be
 * confirmed. Others who chose the same name are hidden until that changes.
 * Only a staff decision calls confirm(); a matching name never does (PRD 5.1).
 */
class Authorship
{
    public function confirm(PublicationClaim $claim): void
    {
        DB::transaction(function () use ($claim): void {
            Publication::query()->lockForUpdate()->findOrFail($claim->publication_id);
            if (self::holder($claim->publication_author_id)?->isNot($claim)) {
                throw ValidationException::withMessages(['request' => 'Another member is already confirmed as this author. Revoke that verification first, if it is wrong.']);
            }
            $claim->forceFill(['status' => 'confirmed', 'confirmed_author_id' => $claim->publication_author_id, 'note' => null])->save();

            $others = $this->others($claim->publication_author_id, 'self_reported')->whereKeyNot($claim->id)->get();
            foreach ($others as $other) {
                $other->forceFill(['status' => 'disputed'])->save();
                $this->tell($other, 'A publication on your profile is hidden', [
                    'We confirmed another member as the author "'.$other->author->name.'" of "'.$other->publication->title.'". Only one member can be this author, so the publication is hidden on your profile.',
                    'If this is your work, ask us to check it.',
                ]);
            }
        });
    }

    /** @param bool $hide true when staff revoked it, false when it only expired */
    public function withdraw(PublicationClaim $claim, bool $hide): void
    {
        DB::transaction(function () use ($claim, $hide): void {
            Publication::query()->lockForUpdate()->findOrFail($claim->publication_id);
            $claim->forceFill([
                'status' => $hide ? 'rejected' : 'self_reported', 'confirmed_author_id' => null,
                'note' => $hide ? 'The confirmation of your authorship was revoked.' : null,
            ])->save();
            $this->release($claim->publication_author_id);
        });
    }

    /** Nobody is confirmed as this author any more, so the others show again. */
    public function release(int $authorId): void
    {
        foreach ($this->others($authorId, 'disputed')->get() as $other) {
            $other->forceFill(['status' => 'self_reported'])->save();
            $this->tell($other, 'A publication on your profile is visible again', ['"'.$other->publication->title.'" is no longer hidden on your profile.']);
        }
    }

    public static function holder(int $authorId): ?PublicationClaim
    {
        return PublicationClaim::query()->where('confirmed_author_id', $authorId)->first();
    }

    /** @return Builder<PublicationClaim> */
    private function others(int $authorId, string $status): Builder
    {
        return PublicationClaim::query()->with(['publication', 'author', 'user'])->where('publication_author_id', $authorId)->where('status', $status);
    }

    /** @param array<int, string> $lines */
    private function tell(PublicationClaim $claim, string $title, array $lines): void
    {
        $claim->user->notify(new PlatformNotice('verification_update', $title, $lines, 'Open publications', route('app.publications.index')));
    }
}
