<?php

namespace Modules\Notifications\Services;

use Modules\Notifications\Models\NotificationPreference;
use Modules\Notifications\Support\NotificationTypes;

class NotificationPreferences
{
    /** Whether the user wants this type on this channel ('mail' | 'in_app'). */
    public function wants(int $userId, string $type, string $channel): bool
    {
        $definition = NotificationTypes::get($type);
        if ($definition['required']) {
            return true;
        }

        $row = NotificationPreference::query()->where('user_id', $userId)->where('type', $type)->first();

        return (bool) ($row ? $row->{$channel} : $definition[$channel]);
    }

    /**
     * Staff-only types are listed for staff, not for ordinary members.
     *
     * @return array<int, array{type: string, label: string, group: string, required: bool, mail: bool, in_app: bool}>
     */
    public function forUser(int $userId, bool $staff = false): array
    {
        $rows = NotificationPreference::query()->where('user_id', $userId)->get()->keyBy('type');

        return collect(NotificationTypes::TYPES)->reject(fn (array $d) => ($d['outside'] ?? false) || (! $staff && ($d['staff'] ?? false)))->map(fn (array $d, string $type) => [
            'type' => $type,
            'label' => $d['label'],
            'group' => $d['group'],
            'required' => $d['required'],
            'mail' => $d['required'] || (bool) ($rows[$type]->mail ?? $d['mail']),
            'in_app' => $d['required'] || (bool) ($rows[$type]->in_app ?? $d['in_app']),
        ])->values()->all();
    }

    /** @param array<string, array{mail: bool, in_app: bool}> $choices */
    public function update(int $userId, array $choices): void
    {
        foreach ($choices as $type => $choice) {
            if (! isset(NotificationTypes::TYPES[$type]) || NotificationTypes::TYPES[$type]['required']) {
                continue;
            }

            NotificationPreference::query()->updateOrCreate(
                ['user_id' => $userId, 'type' => $type],
                ['mail' => (bool) $choice['mail'], 'in_app' => (bool) $choice['in_app']],
            );
        }
    }
}
