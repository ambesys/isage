<?php

namespace Modules\Platform\Services;

use Modules\Platform\Models\SupportTicket;
use Modules\Shared\Contracts\PersonalDataContributor;

/** Messages a member sent with the contact form while signed in. */
class PlatformPersonalData implements PersonalDataContributor
{
    public function key(): string
    {
        return 'contact_messages';
    }

    public function export(int $userId): array
    {
        return ['messages' => SupportTicket::query()->where('user_id', $userId)->orderBy('id')->get()
            ->map(fn (SupportTicket $t) => [
                'name' => $t->name, 'email' => $t->email, 'category' => SupportTicket::CATEGORIES[$t->category] ?? $t->category,
                'subject' => $t->subject, 'message' => $t->body, 'status' => $t->status, 'sent_at' => $t->created_at?->toIso8601String(),
            ])->all()];
    }

    public function files(int $userId): array
    {
        return [];
    }

    public function anonymise(int $userId): void
    {
        SupportTicket::query()->where('user_id', $userId)->delete();
    }
}
