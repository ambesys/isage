<?php

namespace Modules\Leads\Services;

use Modules\Identity\Models\User;
use Modules\Leads\Models\Lead;
use Modules\Shared\Contracts\PersonalDataContributor;

class LeadsPersonalData implements PersonalDataContributor
{
    public function __construct(private readonly Suppressions $suppressions) {}

    public function key(): string
    {
        return 'invitation';
    }

    /** What we held about them before they joined. Not whom they referred: that is the other person's data. */
    public function export(int $userId): array
    {
        $lead = Lead::query()->with('import')->where('email', $this->email($userId))->first();

        return $lead === null ? [] : $lead->only(['email', 'name', 'affiliation', 'country_code']) + ['added_at' => $lead->created_at->toIso8601String(), 'came_from' => $lead->import?->label, 'invitations_sent' => $lead->invites_sent, 'last_invited_at' => $lead->last_invited_at?->toIso8601String()];
    }

    public function files(int $userId): array
    {
        return [];
    }

    /** Someone who came from a list and then left must not be invited again from the same list. */
    public function anonymise(int $userId): void
    {
        $leads = Lead::query()->where('email', $this->email($userId))->orWhere('user_id', $userId)->get(['id', 'email']);
        $this->suppressions->add(array_values($leads->pluck('email')->all()));
        Lead::query()->whereKey($leads->modelKeys())->delete();
        Lead::query()->where('referrer_id', $userId)->update(['referrer_id' => null]);
    }

    private function email(int $userId): string
    {
        return mb_strtolower((string) User::query()->whereKey($userId)->value('email'));
    }
}
