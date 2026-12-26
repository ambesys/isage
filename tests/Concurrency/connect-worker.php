<?php

/* php connect-worker.php <ask|accept|withdraw|block> <member id> <other id> <start at (unix time)> */

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Validation\ValidationException;
use Modules\Identity\Models\User;
use Modules\Networking\Services\Blocks;
use Modules\Networking\Services\Connections;
use Modules\Profiles\Models\IndividualProfile;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

[, $what, $me, $other, $start] = $argv;
$user = User::query()->findOrFail((int) $me);
$profile = IndividualProfile::query()->with('user')->where('user_id', (int) $other)->firstOrFail();
$connections = $app->make(Connections::class);
usleep(max(0, (int) (((float) $start - microtime(true)) * 1_000_000)));
try {
    match ($what) {
        'ask' => $connections->ask($user, $profile, 'same_field'),
        'accept' => $connections->accept($user, $profile->user),
        'withdraw' => $connections->withdraw($user->id, $profile->user_id),
        'block' => $app->make(Blocks::class)->block($user->id, $profile->user_id),
    };
} catch (ValidationException) {
    // A refusal is a fine outcome here.
}
