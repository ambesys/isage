<?php

namespace Modules\Notifications\Services;

use Illuminate\Support\Facades\DB;
use Modules\Identity\Models\User;
use Modules\Notifications\Models\NotificationPreference;
use Modules\Shared\Contracts\PersonalDataContributor;

class NotificationsPersonalData implements PersonalDataContributor
{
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
    }
}
