<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Modules\Platform\Models\AuditLog;
use Modules\Platform\Services\PublicIdAllocator;
use Modules\Platform\Services\PublicIdGenerator;
use Modules\Shared\Enums\PublicIdKind;
use Modules\Shared\Support\PublicId;

beforeEach(function () {
    $this->list = function (string $text): string {
        $file = tempnam(sys_get_temp_dir(), 'ids');
        file_put_contents($file, $text);

        return $file;
    };
});

it('moves every issued ID to an empty site, where it can never be issued again', function () {
    issuedMember();
    issuedMember();
    $issued = DB::table('public_ids')->orderBy('id')->pluck('value')->all();
    expect(count($issued))->toBeGreaterThanOrEqual(4);     // members and certificates
    foreach (['memberships', 'membership_certificates'] as $table) {
        expect(array_diff(DB::table($table)->pluck('public_id')->all(), $issued))->toBe([]);
    }

    expect(Artisan::call('public-ids:export'))->toBe(0);
    $list = Artisan::output();
    expect(preg_split('/\R/', trim($list)))->toBe($issued);

    // The new site: an empty register, and nobody who has one of these IDs.
    foreach (['memberships' => PublicIdKind::Person, 'membership_certificates' => PublicIdKind::Credential] as $table => $kind) {
        foreach (DB::table($table)->pluck('id') as $row) {
            DB::table($table)->where('id', $row)->update(['public_id' => app(PublicIdGenerator::class)->generate($kind)]);
        }
    }
    DB::table('public_ids')->delete();
    $this->artisan('public-ids:reserve', ['file' => ($this->list)($list)])->expectsOutputToContain(count($issued).' reserved now')->assertSuccessful();
    expect(DB::table('public_ids')->orderBy('id')->pluck('value')->all())->toBe($issued)
        ->and(DB::table('public_ids')->where('kind', 'credential')->count())->toBeGreaterThanOrEqual(2)
        ->and(AuditLog::query()->where('action', 'public_ids.reserved')->count())->toBe(1);

    // Again: nothing changes.
    $this->artisan('public-ids:reserve', ['file' => ($this->list)($list)])->expectsOutputToContain('0 reserved now')->assertSuccessful();
    expect(DB::table('public_ids')->count())->toBe(count($issued));

    // The generator draws a reserved ID first: the next free one is given.
    $taken = DB::table('public_ids')->where('kind', 'person')->value('value');
    $free = app(PublicIdGenerator::class)->generate(PublicIdKind::Person);
    $this->mock(PublicIdGenerator::class)->shouldReceive('generate')->andReturn($taken, $free);
    expect(DB::transaction(fn () => app(PublicIdAllocator::class)->allocate(PublicIdKind::Person)))->toBe($free);
});

it('reserves nothing when one line is wrong or an ID is already in use', function () {
    $good = app(PublicIdGenerator::class)->generate(PublicIdKind::Person);
    foreach (["{$good}\nNOT-AN-ID", '', "{$good}\n\n{$good}"] as $text) {
        $this->artisan('public-ids:reserve', ['file' => ($this->list)($text)])->assertFailed();
    }
    $this->artisan('public-ids:reserve', ['file' => '/does/not/exist'])->assertFailed();
    expect(DB::table('public_ids')->count())->toBe(0);

    issuedMember();
    $before = DB::table('public_ids')->count();
    $used = DB::table('memberships')->value('public_id');
    $this->artisan('public-ids:reserve', ['file' => ($this->list)("{$good}\n{$used}")])->expectsOutputToContain('already issued')->assertFailed();
    expect(DB::table('public_ids')->count())->toBe($before);
});

it('accepts dashes and lower case, and refuses to export an incomplete register', function () {
    $id = app(PublicIdGenerator::class)->generate(PublicIdKind::Credential);
    $this->artisan('public-ids:reserve', ['file' => ($this->list)(strtolower(PublicId::display($id))."\n")])->assertSuccessful();
    expect(DB::table('public_ids')->value('value'))->toBe($id);

    issuedMember();
    DB::table('public_ids')->where('value', DB::table('memberships')->value('public_id'))->delete();
    expect(Artisan::call('public-ids:export'))->toBe(1)->and(trim(Artisan::output()))->not->toContain($id);
});
