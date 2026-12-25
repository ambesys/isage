<?php

use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Modules\Identity\Models\User;
use Modules\Membership\Models\Membership;
use Symfony\Component\Process\Process;

/*
| Runs only against MySQL (phpunit.mysql.xml, CI). Several OS processes issue
| memberships at the same time; every number must be unique and the yearly
| sequence must end exactly at the number of issued memberships.
| Data is committed for real (no RefreshDatabase), so the database is rebuilt first.
*/

beforeEach(function () {
    if (DB::getDriverName() !== 'mysql') {
        $this->markTestSkipped('Concurrency test needs MySQL 8.4 (runs in CI).');
    }

    Artisan::call('migrate:fresh', ['--seed' => true, '--force' => true]);
});

it('allocates unique, gap-free numbers under parallel load', function () {
    $workers = 6;
    $perWorker = 20;

    $ids = User::factory()->count($workers * $perWorker)->create()->pluck('id')->all();
    foreach ($ids as $id) {
        DB::table('user_academic_roles')->insert(['user_id' => $id, 'academic_role_id' => 1, 'is_primary' => true]);
    }

    $processes = [];
    foreach (array_chunk($ids, $perWorker) as $chunk) {
        $process = new Process([PHP_BINARY, __DIR__.'/allocate-worker.php', (string) $chunk[0], (string) end($chunk)], base_path(), null, null, 120);
        $process->start();
        $processes[] = $process;
    }

    foreach ($processes as $process) {
        $process->wait();
        expect($process->isSuccessful())->toBeTrue($process->getErrorOutput());
    }

    $numbers = Membership::query()->whereNotNull('membership_number')->pluck('sequence_value')->sort()->values()->all();

    expect(count($numbers))->toBe($workers * $perWorker)
        ->and(count(array_unique($numbers)))->toBe($workers * $perWorker)
        ->and($numbers)->toBe(range(1, $workers * $perWorker))
        ->and((int) DB::table('membership_number_sequences')->where('scope_key', now()->format('Y'))->value('last_value'))->toBe($workers * $perWorker);
});

it('rejects a duplicate membership number at the database level', function () {
    $a = User::factory()->create();
    $b = User::factory()->create();
    $type = DB::table('membership_types')->value('id');

    DB::table('memberships')->insert(['ulid' => (string) Str::ulid(), 'holder_type' => 'individual', 'user_id' => $a->id, 'membership_type_id' => $type, 'membership_number' => 'DUP-1', 'status' => 'active']);
    DB::table('memberships')->insert(['ulid' => (string) Str::ulid(), 'holder_type' => 'individual', 'user_id' => $b->id, 'membership_type_id' => $type, 'membership_number' => 'DUP-1', 'status' => 'active']);
})->throws(UniqueConstraintViolationException::class);

it('rejects a membership with two holders or none (CHECK constraint)', function () {
    $user = User::factory()->create();
    $type = DB::table('membership_types')->value('id');

    DB::table('memberships')->insert(['ulid' => (string) Str::ulid(), 'holder_type' => 'individual', 'user_id' => null, 'organization_id' => null, 'membership_type_id' => $type, 'status' => 'pending']);
})->throws(QueryException::class);
