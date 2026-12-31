<?php

namespace Modules\Leads\Console;

use Illuminate\Console\Command;
use Modules\Leads\Services\InviteReminders;

class RemindMembersToInvite extends Command
{
    protected $signature = 'leads:remind-members';

    protected $description = 'Tell members once, a few days after they joined, that they can invite colleagues';

    public function handle(InviteReminders $reminders): int
    {
        $this->info("Reminded {$reminders->send()} members.");

        return self::SUCCESS;
    }
}
