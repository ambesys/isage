<?php

namespace Modules\Moderation\Services;

use Modules\Moderation\Models\ContentReport;
use Modules\Moderation\Models\ModerationCase;
use Modules\Moderation\Support\Reasons;
use Modules\Shared\Contracts\PersonalDataContributor;

class ModerationPersonalData implements PersonalDataContributor
{
    public function key(): string
    {
        return 'reports';
    }

    /** Reports about the member are left out: they would show who sent them. */
    public function export(int $userId): array
    {
        return [
            'reports_sent' => ContentReport::query()->where('reporter_id', $userId)->orderBy('id')->get()
                ->map(fn (ContentReport $r) => ['about' => $r->snapshot['name'], 'reason' => Reasons::LABELS[$r->reason], 'details' => $r->details, 'sent_at' => $r->created_at->toIso8601String()])->all(),
            'decisions_about_you' => ModerationCase::query()->with('appeal')->where('user_id', $userId)->where('status', 'closed')->where('outcome', '!=', 'none')->orderBy('id')->get()
                ->map(fn (ModerationCase $c) => [
                    'decision' => ModerationCase::OUTCOMES[(string) $c->outcome], 'reason' => Reasons::LABELS[(string) $c->reason], 'explanation' => $c->member_note,
                    'decided_at' => $c->decided_at?->toIso8601String(), 'taken_back_at' => $c->lifted_at?->toIso8601String(),
                    'appeal' => $c->appeal?->only(['statement', 'status', 'note']),
                ])->all(),
        ];
    }

    public function files(int $userId): array
    {
        return [];
    }

    /** Reports the member sent stay, without their name, so that staff can still protect others. */
    public function anonymise(int $userId): void
    {
        ContentReport::query()->where('reporter_id', $userId)->update(['reporter_id' => null]);
        ModerationCase::query()->where('user_id', $userId)->delete(); // with its reports and appeal
    }
}
