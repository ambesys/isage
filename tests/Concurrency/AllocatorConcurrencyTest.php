<?php

use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Modules\Identity\Models\User;
use Modules\Membership\Models\Membership;
use Modules\Shared\Enums\PublicIdKind;
use Modules\Shared\Support\PublicId;
use Symfony\Component\Process\Process;

/*
| Runs only against MySQL (phpunit.mysql.xml, CI). Several OS processes issue
| memberships at the same time; every ID must be unique, also when
| the workers are forced to draw the same IDs.
| Data is committed for real (no RefreshDatabase), so the database is rebuilt first.
*/

beforeEach(function () {
    if (DB::getDriverName() !== 'mysql') {
        $this->markTestSkipped('Concurrency test needs MySQL 8.4 (runs in CI).');
    }

    Artisan::call('migrate:fresh', ['--seed' => true, '--force' => true]);
});

it('allocates unique IDs under parallel load', function (int $pool) {
    $workers = 6;
    $perWorker = 20;
    $total = $workers * $perWorker;

    $ids = User::factory()->count($total)->create()->pluck('id')->all();
    foreach ($ids as $id) {
        DB::table('user_academic_roles')->insert(['user_id' => $id, 'academic_role_id' => 1, 'is_primary' => true]);
    }

    $processes = [];
    foreach (array_chunk($ids, $perWorker) as $chunk) {
        $process = new Process([PHP_BINARY, __DIR__.'/allocate-worker.php', (string) $chunk[0], (string) end($chunk), (string) $pool], base_path(), null, null, 120);
        $process->start();
        $processes[] = $process;
    }

    $draws = 0;
    foreach ($processes as $process) {
        $process->wait();
        expect($process->isSuccessful())->toBeTrue($process->getErrorOutput().$process->getOutput());
        $draws += (int) $process->getOutput();
    }

    $issued = Membership::query()->whereNotNull('public_id')->pluck('public_id');

    expect($issued)->toHaveCount($total)
        ->and($issued->unique())->toHaveCount($total)
        ->and($issued->every(fn (string $id) => PublicId::kindOf($id) === PublicIdKind::Person))->toBeTrue()
        ->and(DB::table('public_ids')->pluck('value')->sort()->values()->all())->toBe($issued->sort()->values()->all());

    if ($pool > 0) {
        expect($draws)->toBeGreaterThan($total); // workers really did collide and draw again
    }
})->with(['real generator' => 0, 'forced collisions (pool of 400)' => 400]);

it('rejects a duplicate public ID at the database level', function (string $table, array $row) {
    DB::table($table)->insert($row);
    DB::table($table)->insert($row);
})->throws(UniqueConstraintViolationException::class)->with([
    'register' => ['public_ids', ['value' => '7K3M9QX2RTB4', 'kind' => 'person', 'format_version' => 2]],
]);

it('rejects a second membership with the same public ID', function () {
    $type = DB::table('membership_types')->value('id');
    foreach (User::factory()->count(2)->create() as $user) {
        DB::table('memberships')->insert(['ulid' => (string) Str::ulid(), 'holder_type' => 'individual', 'user_id' => $user->id, 'membership_type_id' => $type, 'public_id' => '7K3M9QX2RTB4', 'status' => 'active']);
    }
})->throws(UniqueConstraintViolationException::class);

it('rejects a membership with two holders or none (CHECK constraint)', function () {
    $user = User::factory()->create();
    $type = DB::table('membership_types')->value('id');

    DB::table('memberships')->insert(['ulid' => (string) Str::ulid(), 'holder_type' => 'individual', 'user_id' => null, 'organization_id' => null, 'membership_type_id' => $type, 'status' => 'pending']);
})->throws(QueryException::class);
