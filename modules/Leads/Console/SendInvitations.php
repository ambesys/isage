<?php

namespace Modules\Leads\Console;

use Illuminate\Console\Command;
use Modules\Leads\Services\Invitations;

class SendInvitations extends Command
{
    protected $signature = 'leads:send-invitations {--limit= : Most messages in this run, instead of the setting}';

    protected $description = 'Send the invitations that staff put in the queue, within the daily limit';

    public function handle(Invitations $invitations): int
    {
        $result = $invitations->sendDue((int) ($this->option('limit') ?? settings('invitations.per_run')));
        $this->info("Sent {$result['sent']}, failed {$result['failed']}.");

        return self::SUCCESS;
    }
}
