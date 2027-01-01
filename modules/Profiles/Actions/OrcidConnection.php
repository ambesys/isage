<?php

namespace Modules\Profiles\Actions;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Identity\Models\User;
use Modules\Identity\Services\SignInWays;
use Modules\Integrations\Models\LinkedIdentifier;
use Modules\Notifications\Notifications\PlatformNotice;
use Modules\Platform\Services\Audit;
use Modules\Profiles\Events\OrcidConnected;
use Modules\Profiles\Events\OrcidDisconnected;
use Modules\Profiles\Models\ProfileLink;

/**
 * An ORCID iD that is proven by signing in at ORCID belongs to one member.
 * Others who typed the same iD are hidden until that ends (PRD 6.5).
 */
class OrcidConnection
{
    public function __construct(private readonly Audit $audit, private readonly SignInWays $ways) {}

    public function provenBy(User $user): ?ProfileLink
    {
        return ProfileLink::query()->where('user_id', $user->id)->where('type', 'orcid')->where('status', 'verified')->where('source', 'oauth')->first();
    }

    public function connect(User $user, string $orcid): void
    {
        try {
            DB::transaction(function () use ($user, $orcid): void {
                User::query()->lockForUpdate()->findOrFail($user->id);
                $holder = LinkedIdentifier::holderOf('orcid', $orcid);
                if ($holder !== null) {
                    $holder->user_id === $user->id || $this->refuse();

                    return; // connected already
                }

                // The proven iD replaces one the member typed.
                $link = ProfileLink::query()->where('user_id', $user->id)->where('type', 'orcid')->first() ?? new ProfileLink(['type' => 'orcid']);
                $link->user_id = $user->id;
                $link->fill(['value' => $orcid])->save();
                $link->forceFill(['status' => 'verified', 'source' => 'oauth', 'verified_at' => now(), 'exclusive_key' => LinkedIdentifier::exclusiveKey('orcid', $orcid)])->save();

                foreach ($this->others($link, $orcid, 'self_reported') as $other) {
                    $other->forceFill(['status' => 'disputed'])->save();
                    $this->tell($other, 'Your ORCID iD is hidden', 'Another member proved that the ORCID iD '.$orcid.' is theirs, so we hid it on your profile. Please check it for typing mistakes. If it is yours, contact us.');
                }

                event(new OrcidConnected($link));
                $this->audit->record('orcid.connected', $user, [], $user->id);
            });
        } catch (UniqueConstraintViolationException) {
            $this->refuse(); // someone else connected it at the same moment
        }
    }

    /** @param bool $keep leave the iD on the profile as self-reported */
    public function disconnect(User $user, bool $keep): void
    {
        DB::transaction(function () use ($user, $keep): void {
            $this->ways->keepOneBesides($user, 'orcid');
            $link = ProfileLink::query()->where('user_id', $user->id)->where('type', 'orcid')->where('status', 'verified')->lockForUpdate()->firstOrFail();
            $keep ? $link->unprove() : $link->delete();
            $this->audit->record('orcid.disconnected', $user, ['kept' => $keep], $user->id);
        });
    }

    /** Called by the model whenever a proven iD stops being one, whatever the reason. */
    public function ended(ProfileLink $link, string $orcid): void
    {
        foreach ($this->others($link, $orcid, 'disputed') as $other) {
            $other->forceFill(['status' => 'self_reported'])->save();
            $this->tell($other, 'Your ORCID iD is visible again', 'The ORCID iD '.$orcid.' is no longer hidden on your profile.');
        }
        event(new OrcidDisconnected($link));
    }

    /** @return Collection<int, ProfileLink> */
    private function others(ProfileLink $link, string $orcid, string $status): Collection
    {
        return ProfileLink::query()->with('user')->whereNotNull('user_id')->where('user_id', '!=', $link->user_id)
            ->where('type', 'orcid')->where('value_hash', hash('sha256', $orcid))->where('status', $status)->get()->toBase();
    }

    private function tell(ProfileLink $link, string $title, string $line): void
    {
        $link->user->notify(new PlatformNotice('verification_update', $title, [$line], 'Open your links', route('app.profile.edit', 'links')));
    }

    private function refuse(): never
    {
        throw ValidationException::withMessages(['orcid' => 'This ORCID iD is already connected to another account here. If you have two accounts, disconnect it there first. If not, contact us.']);
    }
}
