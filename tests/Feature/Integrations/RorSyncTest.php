<?php

use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Modules\Identity\Models\User;
use Modules\Integrations\Contracts\FollowsRor;
use Modules\Integrations\Enums\RorImportStatus;
use Modules\Integrations\Models\RorImport;
use Modules\Integrations\Models\RorRecord;
use Modules\Integrations\Ror\RorSync;
use Modules\Notifications\Notifications\PlatformNotice;
use Modules\Notifications\Services\NotificationPreferences;
use Modules\Organizations\Ror\OrganizationFromRor;

/** @return array<int, array<string, mixed>> */
function rorFixture(): array
{
    return json_decode((string) file_get_contents(base_path('tests/fixtures/ror/records.json')), true, 64, JSON_THROW_ON_ERROR);
}

/** @return array<int, array<string, mixed>> the fixture plus made-up records */
function rorMany(int $extra): array
{
    $records = rorFixture();
    for ($i = 0; $i < $extra; $i++) {
        $records[] = ['id' => sprintf('https://ror.org/0test%s%02d', ['a', 'b', 'c'][intdiv($i, 100)].'a', $i % 100)] + $records[2];
    }

    return $records;
}

/**
 * Fakes Zenodo with one release.
 *
 * @param  array<int, array<string, mixed>>|string  $records  records, or the raw content of the JSON file
 * @param  array<string, mixed>  $file  changes to what Zenodo says about the file
 */
function fakeRorRelease(string $version, array|string $records, array $file = []): void
{
    $path = tempnam(sys_get_temp_dir(), 'ror');
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::OVERWRITE);
    $zip->addFromString("{$version}-ror-data.json", is_string($records) ? $records : json_encode($records, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
    $zip->addFromString("{$version}-ror-data.csv", 'id');
    $zip->close();
    $body = (string) file_get_contents($path);
    unlink($path);

    Http::swap(new Factory);
    Http::preventStrayRequests();
    Http::fake([
        'zenodo.org/api/records/6347574/versions/latest' => Http::response(['metadata' => ['version' => $version], 'files' => [array_replace_recursive([
            'key' => "{$version}-ror-data.zip",
            'size' => strlen($body),
            'checksum' => 'md5:'.md5($body),
            'links' => ['self' => 'https://zenodo.org/api/records/1/files/data.zip/content'],
        ], $file)]]),
        'zenodo.org/api/records/1/files/data.zip/content' => fn () => Http::response($body),
    ]);
}

beforeEach(function () {
    Storage::fake('local');
    Notification::fake();
    $this->admin = staff('super_admin');
});

it('imports the release, reports to staff and removes the download', function () {
    fakeRorRelease('v2.17', rorFixture());

    $this->artisan('ror:sync')->assertSuccessful();

    $import = RorImport::current();
    expect($import->version)->toBe('v2.17')
        ->and($import->schema_version)->toBe('2.1')
        ->and($import->counts)->toMatchArray(['total' => 6, 'active' => 4, 'added' => 6, 'changed' => 0, 'retired' => 0, 'removed' => 0])
        ->and(RorRecord::count())->toBe(6)
        ->and(DB::table('ror_records_staging')->count())->toBe(0)
        ->and(Storage::disk('local')->allFiles('ror'))->toBe([]);

    $source = rorFixture()[2];
    $record = RorRecord::findOrFail($source['id']);
    $display = collect($source['names'])->first(fn ($n) => in_array('ror_display', $n['types'], true))['value'];
    expect($record->name)->toBe($display)
        ->and($record->domains)->toBe($source['domains'])
        ->and($record->country_code)->toBe($source['locations'][0]['geonames_details']['country_code'])
        ->and($record->city)->toBe($source['locations'][0]['geonames_details']['name']);
    foreach ($source['names'] as $name) {
        expect($record->names_search)->toContain($name['value']);
    }

    Notification::assertSentTo($this->admin, PlatformNotice::class, fn ($n) => $n->type() === 'data_import' && str_contains($n->title(), 'v2.17'));
});

it('never creates members, profiles or organizations', function () {
    $tables = ['users', 'individual_profiles', 'organizations', 'memberships', 'public_ids'];
    $before = array_map(fn ($t) => DB::table($t)->count(), $tables);
    fakeRorRelease('v2.17', rorFixture());

    app(RorSync::class)->run();

    expect(RorRecord::count())->toBe(6)->and(array_map(fn ($t) => DB::table($t)->count(), $tables))->toBe($before);
});

it('downloads nothing when the release was already imported, and still reports', function () {
    fakeRorRelease('v2.17', rorFixture());
    app(RorSync::class)->run();
    fakeRorRelease('v2.17', rorFixture());

    expect(app(RorSync::class)->run()->status)->toBe(RorImportStatus::NoChange)->and(RorRecord::count())->toBe(6);
    Http::assertSentCount(1);
    Notification::assertSentTo($this->admin, PlatformNotice::class, fn ($n) => str_contains($n->title(), 'no new release'));
});

it('counts what changed, and changes nothing when the same data comes again', function () {
    fakeRorRelease('v2.17', rorMany(40));
    app(RorSync::class)->run();

    fakeRorRelease('v2.18', rorMany(40));
    expect(app(RorSync::class)->run()->counts)->toMatchArray(['total' => 46, 'added' => 0, 'changed' => 0, 'removed' => 0]);

    $next = rorMany(41);
    $next[2]['status'] = 'inactive';
    unset($next[3]);
    fakeRorRelease('v2.19', array_values($next));
    expect(app(RorSync::class)->run()->counts)->toMatchArray(['total' => 46, 'added' => 1, 'changed' => 1, 'retired' => 1, 'removed' => 1]);
});

it('keeps the live copy and alerts staff when a release is not good', function (Closure $release, RorImportStatus $status, string $reason) {
    fakeRorRelease('v2.17', rorMany(40));
    app(RorSync::class)->run();
    $release();

    $this->artisan('ror:sync')->assertFailed();

    $import = RorImport::query()->latest('id')->first();
    expect($import->status)->toBe($status)
        ->and($import->error)->toContain($reason)
        ->and(RorImport::current()->version)->toBe('v2.17')
        ->and(RorRecord::count())->toBe(46)
        ->and(DB::table('ror_records_staging')->count())->toBe(0)
        ->and(Storage::disk('local')->allFiles('ror'))->toBe([]);
    Notification::assertSentTo($this->admin, PlatformNotice::class, fn ($n) => str_contains($n->lines()[1] ?? '', 'last good copy (v2.17)'));
})->with([
    'wrong checksum' => [fn () => fakeRorRelease('v2.18', rorMany(40), ['checksum' => 'md5:'.str_repeat('0', 32)]), RorImportStatus::Failed, 'checksum'],
    'another host' => [fn () => fakeRorRelease('v2.18', rorMany(40), ['links' => ['self' => 'https://example.org/data.zip']]), RorImportStatus::Failed, 'not on zenodo.org'],
    'JSON that stops early' => [fn () => fakeRorRelease('v2.18', substr(json_encode(rorMany(40)), 0, -200)), RorImportStatus::Failed, 'incomplete'],
    'broken JSON' => [fn () => fakeRorRelease('v2.18', '[{"id": nonsense}]'), RorImportStatus::Failed, 'broken'],
    'not a list' => [fn () => fakeRorRelease('v2.18', '{"items": []}'), RorImportStatus::Failed, 'not one JSON array'],
    'no records' => [fn () => fakeRorRelease('v2.18', []), RorImportStatus::Failed, 'no records'],
    'a record without a name' => [fn () => fakeRorRelease('v2.18', array_map(fn ($r) => ['names' => []] + $r, rorMany(40))), RorImportStatus::Failed, 'no name'],
    'a record without a status' => [fn () => fakeRorRelease('v2.18', array_map(fn ($r) => ['status' => null] + $r, rorMany(40))), RorImportStatus::Failed, 'no known status'],
    'a sharp fall in records' => [fn () => fakeRorRelease('v2.18', rorMany(30)), RorImportStatus::Failed, 'not plausible'],
    'a new major schema' => [fn () => fakeRorRelease('v3.0', array_map(fn ($r) => array_replace_recursive($r, ['admin' => ['last_modified' => ['schema_version' => '3.0']]]), rorMany(40))), RorImportStatus::BlockedSchema, 'schema version 3.0'],
]);

it('reports when Zenodo does not answer', function () {
    Sleep::fake();
    Http::fake(['*' => Http::response('', 503)]);

    expect(app(RorSync::class)->run()->status)->toBe(RorImportStatus::Failed);
    Notification::assertSentTo($this->admin, PlatformNotice::class, fn ($n) => $n->title() === 'ROR sync failed');
});

it('imports a new minor schema version and names it in the summary', function () {
    $records = rorFixture();
    $records[0]['admin']['last_modified']['schema_version'] = '2.2';
    fakeRorRelease('v2.18', $records);

    expect(app(RorSync::class)->run()->schema_version)->toBe('2.2');
    Notification::assertSentTo($this->admin, PlatformNotice::class, fn ($n) => str_contains($n->lines()[0], '2.2'));
});

it('rolls back to the previous copy, once, and does not import the undone release again', function () {
    fakeRorRelease('v2.17', rorMany(40));
    app(RorSync::class)->run();
    fakeRorRelease('v2.18', rorMany(45));
    app(RorSync::class)->run();
    expect(RorRecord::count())->toBe(51);

    $this->artisan('ror:rollback --force')->assertSuccessful();
    expect(RorRecord::count())->toBe(46)->and(RorImport::current()->version)->toBe('v2.17');

    $this->artisan('ror:rollback --force')->assertFailed();
    expect(RorRecord::count())->toBe(46)
        ->and(app(RorSync::class)->run()->status)->toBe(RorImportStatus::NoChange)
        ->and(app(RorSync::class)->run(force: true)->status)->toBe(RorImportStatus::Imported);
});

it('runs one sync at a time', function () {
    Http::preventStrayRequests();
    Cache::lock('ror-sync', 60)->get();

    $this->artisan('ror:sync')->assertFailed();
    expect(RorImport::count())->toBe(0);
});

it('shows the staff notification type to staff only', function () {
    $types = fn (User $u) => array_column(app(NotificationPreferences::class)->forUser($u->id, $u->can('integrations.manage')), 'type');

    expect($types($this->admin))->toContain('data_import')->and($types(User::factory()->create()))->not->toContain('data_import');
});

it('cannot be written outside the sync', function () {
    fakeRorRelease('v2.17', rorFixture());
    app(RorSync::class)->run();

    $record = RorRecord::query()->first();
    expect($record->forceFill(['name' => 'Changed'])->save())->toBeFalse()->and(RorRecord::where('name', 'Changed')->exists())->toBeFalse();
});

it('updates linked organizations and says so in the summary, also when there is no new release', function () {
    fakeRorRelease('v2.17', rorFixture());
    app(RorSync::class)->run();
    $org = app(OrganizationFromRor::class)->handle(rorFixture()[2]['id']);
    $org->update(['ror_values' => ['city' => 'Old'] + $org->ror_values, 'city' => 'Old']);
    fakeRorRelease('v2.17', rorFixture());

    $import = app(RorSync::class)->run();

    expect($import->status)->toBe(RorImportStatus::NoChange)
        ->and($import->counts['organizations_updated'])->toBe(1)
        ->and($org->fresh()->city)->toBe(rorFixture()[2]['locations'][0]['geonames_details']['name']);
    Notification::assertSentTo($this->admin, PlatformNotice::class, fn ($n) => str_contains(implode(' ', $n->lines()), 'Linked organizations: 1 updated'));
});

it('keeps the import when updating the organizations fails, and tells staff', function () {
    app()->bind('broken-follower', fn () => new class implements FollowsRor
    {
        public function follow(): array
        {
            throw new RuntimeException('no');
        }
    });
    app()->tag(['broken-follower'], 'ror-followers');
    fakeRorRelease('v2.17', rorFixture());

    $import = app(RorSync::class)->run();

    expect($import->status)->toBe(RorImportStatus::Imported)->and($import->error)->toContain('next run tries again')->and(RorRecord::count())->toBe(6);
});
