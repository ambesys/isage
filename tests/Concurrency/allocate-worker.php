<?php

/*
| Child process for AllocatorConcurrencyTest: issues memberships for a range
| of user IDs using the real IssueMembership action.
| Usage: php allocate-worker.php {firstUserId} {lastUserId} {poolSize}
| With a pool size, IDs are drawn from a small fixed list shared by all
| workers, so collisions between processes are certain.
*/

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Modules\Identity\Models\User;
use Modules\Membership\Actions\IssueMembership;
use Modules\Platform\Services\PublicIdGenerator;
use Modules\Shared\Enums\PublicIdKind;
use Modules\Shared\Support\PublicId;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

Queue::fake();
Notification::fake();

[$first, $last, $pool] = [(int) $argv[1], (int) $argv[2], (int) ($argv[3] ?? 0)];

if ($pool > 0) {
    $app->instance(PublicIdGenerator::class, new class($pool) extends PublicIdGenerator
    {
        public int $draws = 0;

        public function __construct(private readonly int $pool) {}

        public function generate(PublicIdKind $kind): string
        {
            $this->draws++;
            $body = 'AB'.str_pad((string) random_int(1, $this->pool), $kind->length() - 3, '0', STR_PAD_LEFT);

            return $body.PublicId::checkCharacter($body);
        }
    });
}

$issue = $app->make(IssueMembership::class);

try {
    foreach (range($first, $last) as $id) {
        $issue->forUser(User::query()->findOrFail($id));
        usleep(random_int(0, 2000));
    }
} catch (Throwable $e) {
    // Laravel's handler would log this and still exit with 0.
    fwrite(STDERR, $e->getMessage());
    exit(1);
}

echo $pool > 0 ? $app->make(PublicIdGenerator::class)->draws : $last - $first + 1;
