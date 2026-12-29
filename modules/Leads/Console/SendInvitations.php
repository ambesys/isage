<?php

namespace Modules\Leads\Console;

use Illuminate\Console\Command;
use Modules\Leads\Services\Invitations;

class SendInvitations extends Command
{
    protected $signature = 'leads:send-invitations {--limit= : Most messages in this run, instead of an even share of the hour}';

    protected $description = 'Send the invitations that staff put in the queue, within the hourly and daily limits';

    public function handle(Invitations $invitations): int
    {
        $result = $invitations->sendDue($this->option('limit') === null ? null : (int) $this->option('limit'));
        $this->info("Sent {$result['sent']}, failed {$result['failed']}.");

        return self::SUCCESS;
    }
}
