<?php

/*
| Child process for AllocatorConcurrencyTest: issues memberships for a range
| of user IDs using the real IssueMembership action (SELECT … FOR UPDATE).
| Usage: php allocate-worker.php {firstUserId} {lastUserId}
*/

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Modules\Identity\Models\User;
use Modules\Membership\Actions\IssueMembership;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

Queue::fake();
Notification::fake();

[$first, $last] = [(int) $argv[1], (int) $argv[2]];
$issue = $app->make(IssueMembership::class);

foreach (range($first, $last) as $id) {
    $issue->forUser(User::query()->findOrFail($id));
    usleep(random_int(0, 2000));
}

echo "ok\n";
