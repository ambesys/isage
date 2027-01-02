<?php

namespace Modules\Notifications\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Identity\Enums\AccountStatus;
use Modules\Identity\Models\User;
use Modules\Notifications\Notifications\MemberNews;
use Modules\Shared\Support\PublicId;

/** Sends an issue of the news to every active member, staff included, once. */
class News
{
    public function __construct(private readonly NotificationPreferences $preferences) {}

    /** @return list<string> what is missing before news can go out */
    public function missing(): array
    {
        return array_values(array_filter([
            filled(config('mail.mailers.news.host')) && filled(config('mail.mailers.news.username')) && filled(config('mail.mailers.news.password')) ? null : 'A sending service for news, set up on the server (NEWS_MAIL_*).',
            filled(settings('invitations.postal_address')) ? null : 'A postal address, in the settings.',
        ]));
    }

    /** @return array{members: int, countries: int} */
    public function numbers(): array
    {
        $members = $this->members()->select('id');

        return [
            'members' => $this->members()->count(),
            'countries' => DB::table('individual_profiles')->whereIn('user_id', $members)->whereNotNull('country_code')->distinct()->count('country_code'),
        ];
    }

    /** @return Builder<User> */
    public function members(): Builder
    {
        return User::query()->where('status', AccountStatus::Active)->whereNotNull('email_verified_at');
    }

    /** @return Builder<User> */
    public function waiting(string $issue): Builder
    {
        return $this->members()->whereNotIn('id', DB::table('news_deliveries')->where('issue', $issue)->select('user_id'));
    }

    /** The given name; the whole name where that is missing or only an initial. */
    public function firstName(User $user): string
    {
        $given = trim((string) DB::table('individual_profiles')->where('user_id', $user->id)->value('given_name'));

        return preg_match('/\p{L}{2,}/u', $given) === 1 ? $given : (trim($user->name) ?: 'colleague');
    }

    /** The permanent ID as people read it, or null while there is none. */
    public function memberId(User $user): ?string
    {
        $id = DB::table('memberships')->where('user_id', $user->id)->where('status', 'active')->whereNotNull('public_id')->value('public_id');

        return is_string($id) ? PublicId::display($id) : null;
    }

    /** Only to this member, and not counted as delivered. */
    public function test(string $issue, User $user): void
    {
        $user->notifyNow(new MemberNews($issue, $this->numbers()), ['mail']);
    }

    /** @return int how many members it was queued for */
    public function send(string $issue): int
    {
        $numbers = $this->numbers();
        $perDay = max(1, (int) config('mail.mailers.news.per_day', 250));
        $sent = 0;
        foreach ($this->waiting($issue)->orderBy('id')->lazyById(200) as $user) {
            // Marked first: after a crash somebody may miss an issue, but nobody gets it twice.
            if (DB::table('news_deliveries')->insertOrIgnore(['user_id' => $user->id, 'issue' => $issue, 'created_at' => now()]) === 0) {
                continue;
            }
            // Spread out: new senders who write to many people at once look like spam.
            // Those above the daily limit get it on the next days, never by another service.
            $user->notify((new MemberNews($issue, $numbers))->delay(now()->addDays(intdiv($sent, $perDay))->addSeconds(5 * ($sent % $perDay))));
            $sent++;
        }

        return $sent;
    }

    public function stop(User $user): void
    {
        $this->preferences->update($user->id, ['news' => ['mail' => false, 'in_app' => $this->preferences->wants($user->id, 'news', 'in_app')]]);
    }
}
