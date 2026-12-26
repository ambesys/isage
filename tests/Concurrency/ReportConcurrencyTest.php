<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

/* Runs only against MySQL, with committed data and real processes, like AllocatorConcurrencyTest. */

beforeEach(function () {
    if (DB::getDriverName() !== 'mysql') {
        $this->markTestSkipped('Concurrency test needs MySQL.');
    }

    Artisan::call('migrate:fresh', ['--seed' => true, '--force' => true]);
});

it('puts reports sent at the same moment into one case', function () {
    $profile = profileOf(member());
    $reporters = array_map(fn () => member()->id, range(1, 6));
    $start = (string) (microtime(true) + 3);
    $processes = array_map(function (int $id) use ($profile, $start): Process {
        $process = new Process([PHP_BINARY, __DIR__.'/report-worker.php', (string) $id, (string) $profile->id, $start], base_path(), null, null, 60);
        $process->start();

        return $process;
    }, $reporters);
    foreach ($processes as $process) {
        $process->wait();
        expect($process->isSuccessful())->toBeTrue($process->getErrorOutput().$process->getOutput());
    }

    expect(DB::table('moderation_cases')->count())->toBe(1)->and(DB::table('content_reports')->count())->toBe(6);
});
