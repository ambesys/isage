<?php

namespace Modules\Organizations\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;
use Modules\Identity\Models\User;
use Modules\Notifications\Notifications\PlatformNotice;
use Modules\Organizations\Models\RorUpdateProposal;
use Modules\Organizations\Ror\FollowRorChanges;
use Modules\Organizations\Ror\RorFields;
use Modules\Platform\Services\Audit;

/**
 * Unanswered ROR updates on claimed pages: one reminder, then the staff queue.
 * It never accepts anything by itself.
 */
class FollowUpRorUpdates extends Command
{
    protected $signature = 'ror:follow-up';

    protected $description = 'Remind representatives of unanswered ROR updates, and pass old ones to staff';

    public function handle(FollowRorChanges $changes, Audit $audit): int
    {
        $remindBefore = now()->subDays((int) config('integrations.ror.remind_after_days'));
        $escalateBefore = now()->subDays((int) config('integrations.ror.escalate_after_days'));
        $reminded = $escalated = 0;

        $waiting = RorUpdateProposal::query()->pending()->where('audience', 'representative')->whereNull('escalated_at')
            ->where('asked_at', '<=', $remindBefore)->whereHas('organization')->with('organization');

        foreach ($waiting->lazyById(100) as $proposal) {
            $current = RorFields::current($proposal->organization);
            if (collect($proposal->changes)->every(fn (array $c, string $field) => $c['to'] === $current[$field])) {
                $proposal->update(['status' => 'superseded']); // they typed the new details in themselves

                continue;
            }

            if ($proposal->asked_at <= $escalateBefore) {
                $proposal->update(['escalated_at' => now()]);
                $audit->record('organization.ror_update_escalated', $proposal->organization, ['proposal' => $proposal->ulid]);
                $escalated++;
            } elseif ($proposal->reminded_at === null) {
                $proposal->update(['reminded_at' => now()]);
                $changes->notifyRepresentatives($proposal->organization, 'Reminder: ROR update for '.$proposal->organization->official_name, 'ROR has new details for this organization, and nobody has decided on them yet. Nothing changes until someone does. If this stays open, our staff will review it.');
                $reminded++;
            }
        }

        if ($escalated > 0) {
            $staff = User::permission('organizations.manage')->get()->merge(User::role('super_admin')->get())->unique('id');
            Notification::send($staff, new PlatformNotice('data_import', 'ROR updates need a staff decision', ["Representatives did not answer {$escalated} ROR update(s) in time. Nothing was changed."], 'Review ROR updates', route('admin.ror-updates.index')));
        }

        $this->info("Reminded: {$reminded}. Passed to staff: {$escalated}.");

        return self::SUCCESS;
    }
}
