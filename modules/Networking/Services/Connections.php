<?php

namespace Modules\Networking\Services;

use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Identity\Models\User;
use Modules\Identity\Models\UserPreference;
use Modules\Notifications\Notifications\PlatformNotice;
use Modules\Profiles\Contracts\ConnectionChecker;
use Modules\Profiles\Models\IndividualProfile;
use Modules\Profiles\Services\ProfileVisibility;
use Modules\Profiles\Support\ViewerContext;

/**
 * Two members who both agreed to be connected. A request has a reason from a
 * list and never free text, because members can be 16 or 17.
 *
 * The requester is not told about a "no": a declined request keeps looking
 * unanswered to them until it ends, like one nobody answered.
 */
class Connections implements ConnectionChecker
{
    /** A request ends after this time, and the same person can be asked again no sooner. */
    public const WAIT_DAYS = 90;

    /** @var array<string, string> */
    public const REASONS = [
        'colleague' => 'We work or worked together',
        'coauthor' => 'We wrote or edited something together',
        'studies' => 'We know each other from teaching or studying',
        'met' => 'We met at an event',
        'same_field' => 'We work in the same field',
        'collaborate' => 'I would like to work together',
    ];

    /** @var array<int, array<int, true>> for this request, because one page can ask about many members */
    private array $known = [];

    public function __construct(private readonly ProfileVisibility $visibility) {}

    public function connected(int $userA, int $userB): bool
    {
        $this->known[$userA] ??= array_fill_keys(DB::table('connections')->where('user_low_id', $userA)->pluck('user_high_id')
            ->merge(DB::table('connections')->where('user_high_id', $userA)->pluck('user_low_id'))->map(fn ($id) => (int) $id)->all(), true);

        return isset($this->known[$userA][$userB]);
    }

    public function count(int $userId): int
    {
        return DB::table('connections')->where('user_low_id', $userId)->orWhere('user_high_id', $userId)->count();
    }

    /** What the member can do on someone's profile: connected, answer, waiting, closed (takes no requests) or ask. */
    public function state(int $userId, int $otherId): string
    {
        return match (true) {
            $this->connected($userId, $otherId) => 'connected',
            $this->received($userId)->where('requester_id', $otherId)->exists() => 'answer',
            $this->sent($userId)->where('recipient_id', $otherId)->exists() => 'waiting',
            ! $this->accepts($otherId) => 'closed',
            default => 'ask',
        };
    }

    /** Open requests this member still has to answer. */
    public function received(int $userId): Builder
    {
        return $this->running()->where('recipient_id', $userId)->where('status', 'pending');
    }

    /** Requests that look unanswered to the member who sent them. */
    public function sent(int $userId): Builder
    {
        return $this->running()->where('requester_id', $userId)->whereIn('status', ['pending', 'declined']);
    }

    /** Why the member cannot ask right now, in words for that member. */
    public function obstacle(User $requester, IndividualProfile $recipient): ?string
    {
        $own = IndividualProfile::query()->with('user')->where('user_id', $requester->id)->first();
        if ($own === null || ! $this->visibility->canViewProfile(ViewerContext::for($recipient->user, $own), $own)) {
            return $recipient->display_name.' cannot see your profile, so they would not know who is asking. Make your profile visible to members first.';
        }
        $askedAt = $this->running()->where('requester_id', $requester->id)->where('recipient_id', $recipient->user_id)->whereIn('status', ['withdrawn', 'ended'])->value('asked_at');

        return $askedAt === null ? null : 'You can ask '.$recipient->display_name.' again from '.Carbon::parse($askedAt)->addDays(self::WAIT_DAYS)->addDay()->toFormattedDateString().'.';
    }

    /** @return bool true when they are connected now, because the other member had already asked */
    public function ask(User $requester, IndividualProfile $recipient, string $reason): bool
    {
        [$from, $to] = [$requester->id, $recipient->user_id];
        if ($from === $to || ! isset(self::REASONS[$reason])) {
            throw new \InvalidArgumentException('Not a valid connection request.');
        }

        $result = $this->alone($from, $to, function () use ($requester, $recipient, $reason, $from, $to): string {
            if ($this->isConnected($from, $to)) {
                return 'already';
            }
            if (DB::table('blocks')->where(['blocker_id' => $from, 'blocked_id' => $to])->orWhere(fn (Builder $q) => $q->where(['blocker_id' => $to, 'blocked_id' => $from]))->exists()) {
                throw ValidationException::withMessages(['reason' => 'You cannot connect with this member.']);
            }
            // The other member asked before. Both want it, also when this member first said no.
            if ($this->sent($to)->where('recipient_id', $from)->exists()) {
                $this->join($from, $to);

                return 'connected';
            }
            if ($this->sent($from)->where('recipient_id', $to)->exists()) {
                return 'waiting';
            }
            if (! $this->accepts($to)) {
                throw ValidationException::withMessages(['reason' => $recipient->display_name.' does not take connection requests.']);
            }
            if (($obstacle = $this->obstacle($requester, $recipient)) !== null) {
                throw ValidationException::withMessages(['reason' => $obstacle]);
            }
            DB::table('connection_requests')->updateOrInsert(
                ['requester_id' => $from, 'recipient_id' => $to],
                ['ulid' => (string) Str::ulid(), 'reason' => $reason, 'status' => 'pending', 'asked_at' => now(), 'answered_at' => null],
            );

            return 'asked';
        });

        if ($result === 'asked') {
            $name = IndividualProfile::query()->where('user_id', $from)->value('display_name');
            $recipient->user->notify(new PlatformNotice('connection_request', $name.' would like to connect', ['Reason: '.self::REASONS[$reason].'.', 'If you decline, we do not tell them.'], 'Answer the request', route('app.network.connections')));
        } elseif ($result === 'connected') {
            $this->tellAccepted($recipient->user, $requester);
        }

        return $result === 'connected' || $result === 'already';
    }

    /** @return bool false when the request is gone, for example because it was withdrawn */
    public function accept(User $recipient, User $requester): bool
    {
        $joined = $this->alone($recipient->id, $requester->id, function () use ($recipient, $requester): bool {
            if ($this->received($recipient->id)->where('requester_id', $requester->id)->doesntExist()) {
                return false;
            }
            $this->join($recipient->id, $requester->id);

            return true;
        });
        if ($joined) {
            $this->tellAccepted($requester, $recipient);
        }

        return $joined;
    }

    public function decline(int $recipientId, int $requesterId): void
    {
        $this->alone($recipientId, $requesterId, fn () => $this->received($recipientId)->where('requester_id', $requesterId)->update(['status' => 'declined', 'answered_at' => now()]));
    }

    public function withdraw(int $requesterId, int $recipientId): void
    {
        $this->alone($requesterId, $recipientId, fn () => $this->sent($requesterId)->where('recipient_id', $recipientId)->update(['status' => 'withdrawn']));
    }

    /** The other member is not told, and cannot ask again straight away. The one who removed them can. */
    public function remove(int $userId, int $otherId): void
    {
        $this->alone($userId, $otherId, function () use ($userId, $otherId): void {
            if ($this->pair($userId, $otherId)->delete() === 1) {
                DB::table('connection_requests')->insert(['ulid' => (string) Str::ulid(), 'requester_id' => $otherId, 'recipient_id' => $userId, 'status' => 'ended', 'asked_at' => now()]);
            }
        });
    }

    /** After a block: nothing stays between the two. */
    public function separate(int $a, int $b): void
    {
        $this->pair($a, $b)->delete();
        $this->requestsBetween($a, $b)->delete();
        $this->known = [];
    }

    /**
     * One change at a time for these two members, whoever starts it: both asking at
     * the same moment, accepting while the other withdraws, asking during a block.
     *
     * @template T
     *
     * @param  Closure(): T  $change
     * @return T
     */
    public function alone(int $a, int $b, Closure $change): mixed
    {
        try {
            return DB::transaction(function () use ($a, $b, $change) {
                DB::table('users')->whereIn('id', [$a, $b])->orderBy('id')->lockForUpdate()->pluck('id');

                return $change();
            }, 3);
        } finally {
            $this->known = [];
        }
    }

    private function join(int $a, int $b): void
    {
        DB::table('connections')->insertOrIgnore(['user_low_id' => min($a, $b), 'user_high_id' => max($a, $b), 'connected_at' => now()]);
        $this->requestsBetween($a, $b)->delete();
    }

    private function tellAccepted(User $member, User $by): void
    {
        $profile = IndividualProfile::query()->with('user')->where('user_id', $by->id)->first();
        if ($profile !== null && $this->visibility->canViewProfile(ViewerContext::for($member, $profile), $profile)) {
            $member->notify(new PlatformNotice('connection_accepted', 'You and '.$profile->display_name.' are now connected', ['You can both see what the other shows to connections.'], 'See your connections', route('app.network.connections')));
        }
    }

    private function accepts(int $userId): bool
    {
        return (bool) (UserPreference::query()->find($userId)->accepts_connection_requests ?? true);
    }

    private function isConnected(int $a, int $b): bool
    {
        return $this->pair($a, $b)->exists();
    }

    private function pair(int $a, int $b): Builder
    {
        return DB::table('connections')->where('user_low_id', min($a, $b))->where('user_high_id', max($a, $b));
    }

    private function running(): Builder
    {
        return DB::table('connection_requests')->where('asked_at', '>', now()->subDays(self::WAIT_DAYS));
    }

    private function requestsBetween(int $a, int $b): Builder
    {
        return DB::table('connection_requests')->where(fn (Builder $q) => $q->where(['requester_id' => $a, 'recipient_id' => $b])
            ->orWhere(fn (Builder $q) => $q->where(['requester_id' => $b, 'recipient_id' => $a])));
    }
}
