<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Modules\Networking\Services\Connections;
use Symfony\Component\Process\Process;

/* Runs only against MySQL, with committed data and real processes, like AllocatorConcurrencyTest. */

beforeEach(function () {
    if (DB::getDriverName() !== 'mysql') {
        $this->markTestSkipped('Concurrency test needs MySQL.');
    }

    Artisan::call('migrate:fresh', ['--seed' => true, '--force' => true]);
});

it('keeps pairs consistent when both members act at the same moment', function () {
    $connections = app(Connections::class);
    $pairs = [];
    foreach (['ask', 'ask', 'withdraw', 'withdraw', 'block', 'block'] as $i => $second) {
        [$a, $b] = [member(), member()];
        if ($second !== 'ask') {
            $connections->ask($a, profileOf($b), 'met');
        }
        $pairs[] = [$second, $a->id, $b->id];
    }
    $start = (string) (microtime(true) + 5);
    $processes = [];
    foreach ($pairs as [$second, $a, $b]) {
        foreach ([[$second === 'ask' ? 'ask' : 'accept', $b, $a], [$second, $a, $b]] as [$what, $me, $other]) {
            $process = new Process([PHP_BINARY, __DIR__.'/connect-worker.php', $what, (string) $me, (string) $other, $start], base_path(), null, null, 60);
            $process->start();
            $processes[] = $process;
        }
    }
    foreach ($processes as $process) {
        $process->wait();
        expect($process->isSuccessful())->toBeTrue($process->getErrorOutput().$process->getOutput());
    }

    foreach ($pairs as [$second, $a, $b]) {
        $connected = DB::table('connections')->where('user_low_id', $a)->where('user_high_id', $b)->count();
        $requests = DB::table('connection_requests')->where('requester_id', $a)->orWhere('requester_id', $b)->pluck('status')->all();
        match ($second) {
            'ask' => expect([$connected, $requests])->toBe([1, []]),
            'withdraw' => expect([$connected, $requests])->toBeIn([[1, []], [0, ['withdrawn']]]),
            'block' => expect([$connected, $requests])->toBe([0, []]),
        };
    }
});
