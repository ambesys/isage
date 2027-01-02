<?php

namespace Modules\Notifications\Console;

use Illuminate\Console\Command;
use Modules\Identity\Models\User;
use Modules\Notifications\Services\News;
use Modules\Notifications\Support\NewsIssues;

class SendNews extends Command
{
    protected $signature = 'news:send {issue : for example 2027-01} {--test= : send only to the member with this e-mail address} {--all : send to every member who has not had it}';

    protected $description = 'Send one issue of the news to members. Without --test or --all it only says what would happen';

    public function handle(News $news): int
    {
        $issue = (string) $this->argument('issue');
        if (! isset(NewsIssues::ALL[$issue])) {
            $this->error('There is no such issue.');

            return self::FAILURE;
        }
        $numbers = $news->numbers();
        $this->info("{$numbers['members']} members, {$numbers['countries']} countries. {$news->waiting($issue)->count()} have not had this issue.");

        if (($missing = $news->missing()) !== []) {
            $this->error('News cannot be sent yet. Missing: '.implode(' ', $missing));

            return self::FAILURE;
        }
        if ($address = $this->option('test')) {
            $user = User::query()->where('email', $address)->first();
            if ($user === null) {
                $this->error('No member has this address.');

                return self::FAILURE;
            }
            $news->test($issue, $user);
            $this->info('Test sent.');
        } elseif ($this->option('all')) {
            $this->info("Queued for {$news->send($issue)} members.");
        }

        return self::SUCCESS;
    }
}
