<?php

/* Sends one report as one member: php report-worker.php <reporter id> <profile id> <start at (unix time)> */

use Illuminate\Contracts\Console\Kernel;
use Modules\Identity\Models\User;
use Modules\Moderation\Actions\ReportMember;
use Modules\Profiles\Models\IndividualProfile;
use Modules\Profiles\Support\ViewerContext;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$reporter = User::query()->findOrFail((int) $argv[1]);
$profile = IndividualProfile::query()->findOrFail((int) $argv[2]);
$action = $app->make(ReportMember::class);
usleep(max(0, (int) (((float) $argv[3] - microtime(true)) * 1_000_000)));
$action->handle($reporter, $profile, new ViewerContext(false, true, false), 'spam', 'Sent at the same moment as others.');
