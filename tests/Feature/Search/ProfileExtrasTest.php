<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Modules\Identity\Models\User;
use Modules\Integrations\Models\SubjectArea;
use Modules\Profiles\Models\OrganizationAffiliation;
use Modules\Profiles\Models\ProfileSectionVisibility;
use Modules\Profiles\Services\ProfilesPersonalData;
use Modules\Publications\Models\Publication;
use Modules\Publications\Models\PublicationClaim;
use Modules\Shared\Enums\Visibility;

beforeEach(function () {
    Http::preventStrayRequests();
    $this->withHeader('User-Agent', 'Mozilla/5.0 (Macintosh) Safari/605');
    $this->person = function (string $name, bool $searchEngines = true): User {
        $user = issuedMember([], ['display_name' => $name, 'given_name' => $name, 'family_name' => null, 'visibility' => 'public']);
        $user->preferences->update(['indexing_opt_in' => $searchEngines]);

        return $user->fresh();
    };
    $this->section = fn (User $user, string $section, string $level) => ProfileSectionVisibility::set(profileOf($user)->id, $section, Visibility::from($level));
    $this->work = function (string $doi, array $authors, string $status = 'confirmed', array $data = []): Publication {
        $work = Publication::query()->create($data + ['slug' => 'work', 'doi' => $doi, 'source' => 'Crossref', 'type' => 'journal_article', 'title' => "Work {$doi}", 'role' => 'author', 'synced_at' => now()]);
        foreach ($authors as $i => $user) {
            $author = $work->authors()->create(['position' => $i, 'name' => $user->name]);
            $claim = PublicationClaim::query()->create(['publication_id' => $work->id, 'publication_author_id' => $author->id, 'user_id' => $user->id]);
            $claim->forceFill(['status' => $status])->save();
        }

        return $work;
    };
    $this->at = function (User $user, int $organization): void {
        $work = new OrganizationAffiliation(['position_title' => 'Fellow', 'organization_id' => $organization, 'is_current' => true]);
        $work->user_id = $user->id;
        $work->save();
        $this->section->__invoke($user, 'affiliations', 'public');
    };
    $this->open = function (User $whose, ?User $viewer = null): TestResponse {
        $viewer ? $this->actingAs($viewer) : auth()->logout();

        return $this->get(profileOf($whose)->publicUrl())->assertOk();
    };
    $this->related = fn (User $whose, ?User $viewer = null) => collect(($this->open)($whose, $viewer)->viewData('related'))->pluck('reason', 'name')->reject(fn (string $reason) => $reason === 'Professor')->all(); // same role: has its own test
});

it('shows confirmed co-authors, then the same subject, then the same organization', function () {
    [$ada, $ben, $cem, $dia] = array_map($this->person, ['Ada', 'Ben', 'Cem', 'Dia']);
    $topic = SubjectArea::query()->where('level', SubjectArea::TOPIC)->firstOrFail();
    $org = organization(['official_name' => 'Related University', 'slug' => 'related-university']);
    ($this->work)('10.5555/a', [$ada, $ben]);
    foreach ([$ada, $ben, $cem] as $user) {
        $this->actingAs($user)->put('/app/profile/subjects', ['subjects' => [$topic->slug]])->assertSessionHasNoErrors()->assertRedirect();
        ($this->section)($user, 'subjects', 'public');
        ($this->section)($user, 'publications', 'public');
    }
    foreach ([$ada, $cem, $dia] as $user) {
        ($this->at)($user, $org->id);
    }
    $this->artisan('search:rebuild')->assertSuccessful();

    expect(($this->related)($ada))->toBe(['Ben' => 'Co-author', 'Cem' => 'Also works on '.$topic->name, 'Dia' => 'Also at Related University']);
    ($this->open)($ada)->assertSee('Similar members')->assertSee('Co-author');
});

it('fills up with members of the same role, but not when either hides it', function () {
    [$ada, $ben] = array_map($this->person, ['Ada', 'Ben']);
    $names = fn () => array_column(($this->open)($ada)->viewData('related'), 'reason', 'name');
    $this->artisan('search:rebuild')->assertSuccessful();
    expect($names())->toBe(['Ben' => 'Professor']);

    ($this->section)($ben, 'roles', 'private');
    expect($names())->toBe([]);
    ($this->section)($ben, 'roles', 'public');
    ($this->section)($ada, 'roles', 'private');
    expect($names())->toBe([]);
});

it('never counts an unconfirmed co-author', function () {
    [$ada, $ben] = array_map($this->person, ['Ada', 'Ben']);
    ($this->work)('10.5555/a', [$ada, $ben], 'self_reported');
    foreach ([$ada, $ben] as $user) {
        ($this->section)($user, 'publications', 'public');
    }
    expect(($this->related)($ada, $ben))->toBe([]);
});

it('gives away nothing that is hidden on either profile', function (Closure $hide, array $visitor, array $member) {
    [$ada, $ben, $reader] = array_map($this->person, ['Ada', 'Ben', 'Reader']);
    ($this->work)('10.5555/a', [$ada, $ben]);
    foreach ([$ada, $ben] as $user) {
        ($this->section)($user, 'publications', 'public');
    }
    $hide->call($this, $ada, $ben);
    expect(($this->related)($ada))->toBe($visitor)->and(($this->related)($ada, $reader))->toBe($member);
})->with([
    'nothing hidden' => [fn () => null, ['Ben' => 'Co-author'], ['Ben' => 'Co-author']],
    'her list is for members' => [fn (User $ada) => ($this->section)($ada, 'publications', 'members'), [], ['Ben' => 'Co-author']],
    'his list is private' => [fn (User $ada, User $ben) => ($this->section)($ben, 'publications', 'private'), [], []],
    'his profile is for members' => [fn (User $ada, User $ben) => profileOf($ben)->update(['visibility' => 'members']), [], ['Ben' => 'Co-author']],
    'he left the directories' => [fn (User $ada, User $ben) => $ben->preferences->update(['show_in_directories' => false]), [], []],
    'he does not allow search engines' => [fn (User $ada, User $ben) => $ben->preferences->update(['indexing_opt_in' => false]), [], ['Ben' => 'Co-author']],
]);

it('names members on an organization page to visitors only if they allow search engines', function () {
    $org = organization(['official_name' => 'Page University', 'slug' => 'page-university']);
    [$yes, $no] = [($this->person)('Yolanda'), ($this->person)('Norbert', false)];
    ($this->at)($yes, $org->id);
    ($this->at)($no, $org->id);
    $this->artisan('search:rebuild');
    auth()->logout();
    $this->get('/organization/page-university')->assertOk()->assertSee('Yolanda')->assertDontSee('Norbert');
    $this->actingAs($yes)->get('/organization/page-university')->assertSee('Norbert');
    $yes->preferences->update(['indexing_opt_in' => false]);
    auth()->logout();
    $this->get('/organization/page-university')->assertOk()->assertDontSee('Yolanda')->assertSee('/organization/page-university/people', false);
});

it('counts views without storing who looked, and only the owner sees them', function () {
    [$ada, $ben] = array_map($this->person, ['Ada', 'Ben']);
    ($this->open)($ada, $ada)->assertSee('Only you see this')->assertSee('0</strong> profile views', false);
    ($this->open)($ada, $ben)->assertDontSee('Only you see this')->assertDontSee('profile views');
    ($this->open)($ada, $ben);
    $this->flushSession();
    ($this->open)($ada)->assertDontSee('Only you see this');
    ($this->open)($ada);

    $row = (array) DB::table('profile_views')->sole();
    expect(array_keys($row))->toBe(['id', 'user_id', 'viewed_on', 'members', 'visitors'])
        ->and([$row['user_id'], $row['members'], $row['visitors']])->toEqual([$ada->id, 1, 1]);
    $this->actingAs($ada)->get('/app')->assertInertia(fn (AssertableInertia $p) => $p->where('views', ['days' => 30, 'total' => 2, 'members' => 1, 'visitors' => 1]));
    expect(app(ProfilesPersonalData::class)->export($ada->id)['profile_views_per_day'])->toHaveCount(1);
    app(ProfilesPersonalData::class)->anonymise($ada->id);
    expect(DB::table('profile_views')->count())->toBe(0);
});

it('does not count programs or pages loaded ahead', function (array $headers) {
    $ada = ($this->person)('Ada');
    auth()->logout();
    $this->get(profileOf($ada)->publicUrl(), $headers)->assertOk();
    expect(DB::table('profile_views')->count())->toBe(0);
})->with([
    'a search engine' => [['User-Agent' => 'Mozilla/5.0 (compatible; Googlebot/2.1)']],
    'a script' => [['User-Agent' => 'curl/8.1']],
    'no name' => [['User-Agent' => '']],
    'loaded ahead' => [['Sec-Purpose' => 'prefetch;prerender']],
]);

it('forgets view totals after a year', function () {
    $ada = ($this->person)('Ada');
    foreach ([0, 29, 30, 365, 366] as $days) {
        DB::table('profile_views')->insert(['user_id' => $ada->id, 'viewed_on' => now()->subDays($days)->toDateString(), 'visitors' => 1]);
    }
    $this->actingAs($ada)->get('/app')->assertInertia(fn (AssertableInertia $p) => $p->where('views.total', 2));
    $this->artisan('profiles:purge-views')->assertSuccessful();
    expect(DB::table('profile_views')->count())->toBe(4);
});

it('does not show the completeness score to staff', function () {
    $ada = ($this->person)('Ada');
    $this->actingAs(staff())->get("/admin/members/{$ada->ulid}")->assertInertia(fn (AssertableInertia $p) => $p->has('member.username')->missing('member.completeness'));
});

it('asks OpenAlex for citations in groups, once a month', function () {
    $ada = ($this->person)('Ada');
    [$known, $unknown, $odd, $hidden] = [($this->work)('10.5555/a', [$ada]), ($this->work)('10.5555/b', [$ada]), ($this->work)('10.5555/c,d', [$ada]), ($this->work)('10.5555/e', [$ada], 'rejected')];
    Http::fake(['api.openalex.org/*' => Http::response(['results' => [
        ['doi' => 'https://doi.org/10.5555/A', 'cited_by_count' => 12], ['doi' => 'https://doi.org/10.5555/a', 'cited_by_count' => 3],
        ['doi' => ['x'], 'cited_by_count' => 5], ['doi' => 'https://doi.org/10.5555/b', 'cited_by_count' => 'many'],
    ]])]);
    $this->artisan('publications:citations')->assertSuccessful();
    Http::assertSentCount(1);
    Http::assertSent(fn ($r) => $r['filter'] === 'doi:10.5555/a|10.5555/b' && ! str_contains($r->url(), 'Ada'));
    expect([$known->refresh()->citations, $unknown->refresh()->citations, $odd->refresh()->citations])->toBe([12, null, null])
        ->and($unknown->citations_checked_at)->not->toBeNull()->and($hidden->refresh()->citations_checked_at)->toBeNull();

    $this->artisan('publications:citations');
    Http::assertSentCount(1);
    $this->travel(31)->days();
    $this->artisan('publications:citations');
    Http::assertSentCount(2);
});

it('keeps the old count when OpenAlex does not answer', function () {
    $work = ($this->work)('10.5555/a', [($this->person)('Ada')], data: []);
    $work->forceFill(['citations' => 7, 'citations_checked_at' => now()->subDays(40)])->save();
    Http::fake(['*' => Http::response('', 503)]);
    $this->artisan('publications:citations')->assertSuccessful();
    expect($work->refresh()->citations)->toBe(7)->and($work->citations_checked_at->isBefore(now()->subDays(39)))->toBeTrue();
});

it('adds up citations only for confirmed authorship, with source and date', function () {
    $ada = ($this->person)('Ada');
    ($this->section)($ada, 'publications', 'public');
    $count = fn (Publication $p, int $n) => $p->forceFill(['citations' => $n, 'citations_checked_at' => '2026-12-20 10:00:00'])->save();
    $count(($this->work)('10.5555/famous', [$ada], 'self_reported'), 90000);
    ($this->open)($ada)->assertDontSee('Citations');

    $count($work = ($this->work)('10.5555/a', [$ada]), 1200);
    $count(($this->work)('10.5555/b', [$ada], data: ['role' => 'editor']), 500);
    ($this->open)($ada)->assertSeeInOrder(['Citations', '1,200', 'for 1 publication with confirmed authorship', 'OpenAlex', 'Dec 20, 2026']);
    $this->get($work->publicUrl())->assertOk()->assertSeeInOrder(['Cited by', '1,200 works', 'OpenAlex', 'Dec 20, 2026']);

    ($this->section)($ada, 'publications', 'members');
    ($this->open)($ada)->assertDontSee('1,200');
});
