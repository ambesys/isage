<?php

namespace Modules\Notifications\Services;

use Illuminate\Support\Facades\DB;
use Modules\Identity\Models\User;
use Modules\Notifications\Models\NotificationPreference;
use Modules\Shared\Contracts\PersonalDataContributor;

class NotificationsPersonalData implements PersonalDataContributor
{
    /** Notices that can name another member. */
    private const NAMING = ['new_follower', 'connection_request', 'connection_accepted', 'organization_update'];

    public function key(): string
    {
        return 'notifications';
    }

    public function export(int $userId): array
    {
        return [
            'preferences' => NotificationPreference::query()->where('user_id', $userId)->get(['type', 'mail', 'in_app'])->toArray(),
            'notifications' => DB::table('notifications')
                ->where('notifiable_type', (new User)->getMorphClass())->where('notifiable_id', $userId)
                ->orderBy('created_at')->get(['data', 'read_at', 'created_at'])
                ->map(fn ($n) => ['data' => json_decode($n->data, true), 'read_at' => $n->read_at, 'created_at' => $n->created_at])
                ->all(),
        ];
    }

    public function files(int $userId): array
    {
        return [];
    }

    public function anonymise(int $userId): void
    {
        DB::table('notifications')->where('notifiable_type', (new User)->getMorphClass())->where('notifiable_id', $userId)->delete();
        NotificationPreference::query()->where('user_id', $userId)->delete();

        // Notices to other members that name this one.
        $names = array_filter(array_unique([User::query()->whereKey($userId)->value('name'), DB::table('individual_profiles')->where('user_id', $userId)->value('display_name')]));
        foreach ($names as $name) {
            DB::table('notifications')->whereIn('data->type', self::NAMING)->select(['id', 'data'])->lazyById(500)
                ->filter(function (object $n) use ($name): bool {
                    $data = json_decode($n->data, true);

                    return in_array($data['title'], [$name.' follows you', $name.' would like to connect', 'You and '.$name.' are now connected'], true)
                        || str_starts_with((string) $data['body'], $name.' accepted an invitation');
                })->each(fn (object $n) => DB::table('notifications')->where('id', $n->id)->delete());
        }
    }
}
