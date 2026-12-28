<?php

namespace Modules\Admin\Console;

use Illuminate\Console\Command;
use Modules\Admin\Services\LaunchReadiness;

class CheckLaunch extends Command
{
    protected $signature = 'launch:check';

    protected $description = 'List what is still missing before the public launch; fails while something is';

    public function handle(LaunchReadiness $launch): int
    {
        $missing = 0;
        foreach ($launch->checks() as $check) {
            $missing += $check['ok'] ? 0 : 1;
            $this->line(($check['ok'] ? 'ready    ' : 'MISSING  ').$check['label'].($check['ok'] ? '' : ": {$check['todo']}"));
        }
        $this->newLine();
        $this->line('The owner confirms:');
        foreach (LaunchReadiness::OWNER_CONFIRMS as $item) {
            $this->line("- {$item}");
        }
        $this->newLine();
        foreach ($launch->switches() as $switch) {
            $this->line('Switch on last: '.$switch['label'].' (now '.($switch['on'] ? 'on' : 'off').')');
        }

        foreach (LaunchReadiness::AFTER_LAUNCH as $item) {
            $this->line("Soon after launch: {$item}");
        }

        return $missing === 0 ? self::SUCCESS : self::FAILURE;
    }
}
