<?php

use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Modules\Integrations\Journals\JournalList;
use Modules\Notifications\Notifications\PlatformNotice;
use Modules\Organizations\Models\Organization;
use Modules\Platform\Models\AuditLog;

const TITLE_COLUMNS = 'JournalTitle,JournalID,Publisher,pissn,eissn,additionalIssns,doi,(year1)[volume1]issue1';

/** @param array<int, string> $lines */
function fakeTitleList(array $lines, string $columns = TITLE_COLUMNS, array $headers = []): void
{
    Http::swap(new Factory);
    Http::preventStrayRequests();
    Http::fake(['ftp.crossref.org/titlelist/titleFile.csv' => Http::response(implode("\n", [$columns, ...$lines])."\n", 200, $headers + ['Last-Modified' => 'Sat, 26 Dec 2026 07:35:25 GMT'])]);
}

function titleLines(): array
{
    return [
        "\"\u{200E} Journal of Testing, Theory and Practice\",11,Test Press,20493630,,,,(2020)[1]1",
        'Testing,12,"Press ""A"" &amp; Co",,2434561X,,,',
        'Annals of Software Testing,13,Other Press,,00280836,,,',
        'Same Number Twice,14,Other Press,14764687,14764687,,,',
        'No Number,15,Other Press,,,,,',
        'Wrong Number,16,Other Press,20493631,,,,',
    ];
}

beforeEach(function () {
    Storage::fake('local');
    Notification::fake();
    fakeTitleList(titleLines());
});

it('imports names and valid ISSNs, and nothing else', function () {
    $organizations = Organization::query()->count();
    $this->artisan('journals:sync')->expectsOutputToContain('4 journals (before: 0). Left out without a valid ISSN: 2.')->assertSuccessful();

    expect(DB::table('crossref_journals')->orderBy('id')->get()->map(fn ($r) => array_values((array) $r))->all())->toBe([
        [11, 'Journal of Testing, Theory and Practice', 'Test Press', '2049-3630', null],
        [12, 'Testing', 'Press "A" & Co', null, '2434-561X'],
        [13, 'Annals of Software Testing', 'Other Press', null, '0028-0836'],
        [14, 'Same Number Twice', 'Other Press', null, '1476-4687'],
    ])->and(DB::table('crossref_journals_staging')->count())->toBe(0)
        ->and(Storage::disk('local')->allFiles('journals'))->toBe([])
        ->and(Organization::query()->count())->toBe($organizations)
        ->and(AuditLog::query()->where('action', 'journal_list.imported')->count())->toBe(1);
    Notification::assertNothingSent();
});

it('replaces the list as a whole on the next run', function () {
    $this->artisan('journals:sync')->assertSuccessful();
    fakeTitleList([...array_slice(titleLines(), 1, 3), 'New Journal,20,Test Press,20493630,,,,']);
    $this->artisan('journals:sync')->assertSuccessful();

    expect(DB::table('crossref_journals')->orderBy('id')->pluck('id')->map(intval(...))->all())->toBe([12, 13, 14, 20]);
});

it('keeps the old list and tells staff when something is wrong', function (Closure $fake, string $reason) {
    $staff = staff('super_admin');
    $this->artisan('journals:sync')->assertSuccessful();
    $fake();
    $this->artisan('journals:sync')->expectsOutputToContain($reason)->assertFailed();

    expect(DB::table('crossref_journals')->count())->toBe(4)->and(DB::table('crossref_journals_staging')->count())->toBe(0)
        ->and(Storage::disk('local')->allFiles('journals'))->toBe([]);
    Notification::assertSentTo($staff, PlatformNotice::class, fn ($n) => $n->title() === 'Journal list: update failed');
})->with([
    'other columns' => [fn () => fakeTitleList(titleLines(), 'Title,ID,Publisher,pissn,eissn,additionalIssns,doi,years'), 'other columns'],
    'far fewer journals' => [fn () => fakeTitleList(array_slice(titleLines(), 0, 2)), 'not plausible'],
    'cut off in a line' => [fn () => fakeTitleList([...titleLines(), 'Cut Off,30,Test']), 'Line 8 of the list is broken'],
    'incomplete download' => [fn () => fakeTitleList(titleLines(), headers: ['Content-Length' => '999999']), 'incomplete'],
    'server error' => [function () {
        Http::swap(new Factory);
        Http::fake(['*' => Http::response('', 503)]);
    }, 'did not send the list'],
]);

it('suggests titles by how well they match, without asking anybody', function () {
    $this->artisan('journals:sync')->assertSuccessful();
    commitForSearch();
    Http::swap(new Factory);
    Http::preventStrayRequests();
    $look = fn (string $q) => $this->actingAs(member())->getJson('/app/lookup/journals?q='.urlencode($q))->assertOk();

    expect(array_column($look('testing')->json('results'), 'name'))->toBe(['Testing', 'Annals of Software Testing', 'Journal of Testing, Theory and Practice']);
    $look('Journal of Testing')->assertJsonPath('results.0.issn_print', '2049-3630')->assertJsonCount(1, 'results');
    $look('software test')->assertJsonPath('results.0.name', 'Annals of Software Testing');
    $look('100%')->assertJson(['status' => 'invalid']);
    $look('zz%zz')->assertJson(['status' => 'not_found']);
    $look('2049-36')->assertJson(['status' => 'invalid']);
});

it('answers an ISSN from the list, and asks outside only when it cannot', function () {
    $this->artisan('journals:sync')->assertSuccessful();
    DB::table('crossref_journals')->insert(['id' => 99, 'title' => 'Former Title', 'issn_online' => '0028-0836']);
    Http::swap(new Factory);
    Http::preventStrayRequests();
    Http::fake(['api.crossref.org/journals/0028-0836' => Http::response(['message' => ['title' => 'Current Title']])]);
    $look = fn (string $q) => $this->actingAs(member())->getJson('/app/lookup/journals?q='.$q)->assertOk();

    $look('20493630')->assertJsonPath('results.0.publisher', 'Test Press');
    Http::assertNothingSent();
    $look('0028-0836')->assertJsonPath('results.0.name', 'Current Title');
});

it('says "did not answer" for a title while there is no list', function () {
    expect(app(JournalList::class)->isEmpty())->toBeTrue();
    $this->actingAs(member())->getJson('/app/lookup/journals?q=testing')->assertJson(['status' => 'unavailable', 'results' => []]);
});
