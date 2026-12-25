<?php

use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

require_once __DIR__.'/Helpers.php';

// Storage::fake() folders are named after TEST_TOKEN. Pest's --parallel sets it, but
// separately started processes would share (and wipe) the same folders. Give each
// process its own token, and remove its folders when it ends.
if (empty($_SERVER['TEST_TOKEN'])) {
    $_SERVER['TEST_TOKEN'] = 'pid'.getmypid();

    register_shutdown_function(static function (string $token): void {
        $files = new Filesystem;
        foreach (glob(dirname(__DIR__)."/storage/framework/testing/disks/*_test_{$token}", GLOB_ONLYDIR) ?: [] as $folder) {
            $files->deleteDirectory($folder);
        }
    }, $_SERVER['TEST_TOKEN']);
}

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->beforeEach(fn () => $this->seed()) // essential reference data (roles, types, staff permissions)
    ->in('Feature');

pest()->extend(TestCase::class)->in('Unit', 'Arch');

// MySQL-only; commits real data, so no RefreshDatabase (see tests/Concurrency).
pest()->extend(TestCase::class)->in('Concurrency');
