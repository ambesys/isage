<?php

namespace Modules\Leads\Console;

use Illuminate\Console\Command;
use Modules\Leads\Models\Lead;
use Modules\Leads\Services\MailDomains;

class CheckLeadDomains extends Command
{
    protected $signature = 'leads:check-domains {--limit=200 : Domains per run}';

    protected $description = 'Mark leads whose e-mail domain cannot receive e-mail, and look at those again after a week';

    public function handle(MailDomains $domains): int
    {
        $due = Lead::query()->where('status', 'new')
            ->where(fn ($q) => $q->whereNull('domain_check')->orWhere(fn ($q) => $q->where('domain_check', 'no_mail')->where('domain_checked_at', '<', now()->subWeek())))
            ->distinct()->orderBy('email_domain')->limit((int) $this->option('limit'))->pluck('email_domain');

        foreach ($due as $domain) {
            // Not a change to the lead itself, so its place in the list stays.
            Lead::query()->where('email_domain', $domain)->toBase()->update(['domain_check' => $domains->receivesMail($domain) ? 'ok' : 'no_mail', 'domain_checked_at' => now()]);
        }
        $this->info("Checked {$due->count()} domains.");

        return self::SUCCESS;
    }
}
