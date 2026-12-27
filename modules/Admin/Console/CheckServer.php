<?php

namespace Modules\Admin\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Modules\Admin\Services\ServerHealth;
use Modules\Identity\Models\User;
use Modules\Notifications\Notifications\PlatformNotice;

/** Tells staff about a server problem once a day for as long as it lasts, and again if it comes back. */
class CheckServer extends Command
{
    protected $signature = 'server:check';

    protected $description = 'Check disk space, backups and failed jobs, and tell staff about problems';

    public function handle(ServerHealth $health): int
    {
        $new = [];
        foreach ($health->checks() as $check) {
            $this->line(($check['ok'] ? 'ok    ' : 'PROBLEM  ')."{$check['label']}: {$check['value']}");
            $sent = 'server-alert:'.$check['key'];
            if ($check['ok']) {
                Cache::forget($sent);
            } elseif (Cache::add($sent, true, now()->addDay())) {
                $new[] = $check;
            }
        }

        if ($new) {
            $staff = User::permission('system.health')->get()->merge(User::role('super_admin')->get())->unique('id');
            Notification::send($staff, new PlatformNotice(
                'server_alert',
                count($new) === 1 ? "Server needs attention: {$new[0]['label']}" : 'Server needs attention',
                array_map(fn (array $c) => "{$c['label']}: {$c['value']}. {$c['advice']}", $new),
                'Open the dashboard',
                url('/admin'),
            ));
        }

        return self::SUCCESS;
    }
}
