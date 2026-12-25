<?php

use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Modules\Identity\Models\User;
use Modules\Integrations\Models\LinkedIdentifier;
use Modules\Integrations\Ror\RorDirectory;
use Modules\Membership\Models\Membership;
use Modules\Notifications\Notifications\PlatformNotice;
use Modules\Organizations\Models\Organization;
use Modules\Organizations\Models\OrganizationClaim;
use Modules\Organizations\Models\RorUpdateProposal;
use Modules\Organizations\Ror\FollowRorChanges;
use Modules\Organizations\Ror\OrganizationFromRor;
use Modules\Platform\Models\AuditLog;

const ROR_A = 'https://ror.org/0testaa01';
const ROR_B = 'https://ror.org/0testaa02';
const ROR_C = 'https://ror.org/0testaa03';

/** Puts a made-up record in the local copy, or changes it. */
function rorRecord(string $id, array $attrs = []): void
{
    $row = $attrs + ['status' => 'active', 'name' => 'Test University', 'country_code' => 'GB', 'city' => 'Testford', 'types' => ['education'], 'website' => 'https://test.example', 'aliases' => [], 'successors' => [], 'relation_count' => 0];
    DB::table('ror_records')->updateOrInsert(['ror_id' => $id], [
        'status' => $row['status'], 'name' => $row['name'], 'names_search' => implode(' | ', [$row['name'], ...$row['aliases']]),
        'types' => json_encode($row['types']), 'country_code' => $row['country_code'], 'city' => $row['city'], 'domains' => '[]',
        'links' => json_encode($row['website'] ? [['type' => 'website', 'value' => $row['website']]] : []),
        'relationships' => json_encode(array_map(fn ($s) => ['type' => 'successor', 'id' => $s, 'label' => 'x'], $row['successors'])),
        'record_hash' => hash('sha256', json_encode($row)), 'relation_count' => $row['relation_count'],
    ]);
}

/** MySQL's full-text index only sees committed rows. The next test then starts from a fresh database. */
function commitForSearch(): void
{
    if (DB::getDriverName() === 'mysql') {
        DB::commit();
        DB::beginTransaction();
        RefreshDatabaseState::$migrated = false;
    }
}

function pick(string $id = ROR_A): Organization
{
    return app(OrganizationFromRor::class)->handle($id);
}

/** Marks a page as claimed, with an owner. */
function claimedBy(Organization $org, User $owner): Organization
{
    OrganizationClaim::query()->create(['organization_id' => $org->id, 'claimant_user_id' => $owner->id, 'kind' => 'existing', 'claimant_position' => 'Registrar', 'status' => 'approved']);
    $org->representatives()->create(['user_id' => $owner->id, 'role' => 'owner', 'granted_via' => 'claim']);

    return $org->fresh();
}

function follow(): array
{
    return app(FollowRorChanges::class)->follow();
}

beforeEach(function () {
    Http::preventStrayRequests();
    Notification::fake();
    rorRecord(ROR_A);
});

/* Search */

it('finds institutions by name, alias and acronym in the local copy, without any request', function () {
    rorRecord(ROR_B, ['name' => 'Institute of Examples', 'aliases' => ['IOE', 'Instituto de Ejemplos'], 'city' => 'Lima', 'country_code' => 'PE']);
    rorRecord(ROR_C, ['name' => 'Ioelandia Institute']);
    commitForSearch();
    $search = fn (string $q) => $this->actingAs(member())->getJson('/app/lookup/organizations?q='.urlencode($q))->assertOk()->json();

    expect($search('test univ')[0])->toBe(['ulid' => null, 'ror_id' => ROR_A, 'name' => 'Test University', 'location' => 'Testford, United Kingdom'])
        ->and($search('ejemplos')[0]['ror_id'])->toBe(ROR_B)
        ->and($search('IOE')[0]['ror_id'])->toBe(ROR_B)
        ->and($search('100%'))->toBe([])
        ->and($search('+ - * "'))->toBe([]);
    Http::assertNothingSent();
    expect(Organization::count())->toBe(0);
});

it('leaves retired records out and shows a page instead of its ROR record', function () {
    rorRecord(ROR_B, ['name' => 'Test University North', 'status' => 'inactive']);
    rorRecord(ROR_A, ['aliases' => ['Universitas Exemplaris']]);
    $page = pick();
    commitForSearch();

    $results = $this->actingAs(member())->getJson('/app/lookup/organizations?q=exemplaris')->json();
    expect($results)->toHaveCount(1)->and($results[0]['ulid'])->toBe($page->ulid);
    expect($this->getJson('/app/lookup/organizations?q=Test+University')->json())->toHaveCount(1);

    $page->update(['status' => 'suspended']);
    expect($this->getJson('/app/lookup/organizations?q=exemplaris')->json())->toBe([]);
});

it('puts an exact acronym first, then the main name, then institutions with the most related ones', function () {
    rorRecord(ROR_A, ['name' => 'Big Old Place', 'aliases' => ['Kingston College'], 'relation_count' => 90]);
    rorRecord(ROR_B, ['name' => 'Kingston College North', 'relation_count' => 5]);
    rorRecord(ROR_C, ['name' => 'Kingston College South', 'relation_count' => 40]);
    rorRecord('https://ror.org/0testaa04', ['name' => 'Somewhere Else', 'aliases' => ['Kingston Coll']]);
    commitForSearch();

    expect(app(RorDirectory::class)->search('kingston coll')->pluck('name')->all())
        ->toBe(['Somewhere Else', 'Kingston College South', 'Kingston College North', 'Big Old Place']);
});

/* Pages */

it('makes one unclaimed page when members pick the institution', function () {
    $affiliation = ['organization' => ['ulid' => null, 'ror_id' => ROR_A, 'name' => 'Something else'], 'position_title' => 'Lecturer', 'is_current' => true];
    $this->actingAs($first = member())->post('/app/profile/affiliations', $affiliation)->assertSessionHasNoErrors();
    $this->actingAs($second = member())->post('/app/profile/affiliations', $affiliation)->assertSessionHasNoErrors();

    $org = Organization::query()->sole();
    expect($org->official_name)->toBe('Test University')
        ->and($org->isClaimed())->toBeFalse()
        ->and($org->verification_status)->toBe('unverified')
        ->and($org->rorId->value)->toBe(ROR_A)
        ->and($org->rorId->status)->toBe('imported')
        ->and($org->representatives()->count())->toBe(0)
        ->and(Membership::query()->where('organization_id', $org->id)->exists())->toBeFalse()
        ->and(DB::table('organization_affiliations')->where('organization_id', $org->id)->pluck('user_id')->all())->toBe([$first->id, $second->id]);
});

it('keeps the typed name when the ROR ID is unknown or retired', function (string $id) {
    rorRecord(ROR_B, ['status' => 'withdrawn']);
    $this->actingAs(member())->post('/app/profile/affiliations', ['organization' => ['ulid' => null, 'ror_id' => $id, 'name' => 'My Place'], 'position_title' => 'Lecturer'])->assertSessionHasNoErrors();

    expect(Organization::count())->toBe(0)->and(DB::table('organization_affiliations')->value('organization_name_text'))->toBe('My Place');
})->with([ROR_B, ROR_C, 'nonsense']);

it('never indexes an unclaimed page, labels it, and shows the full ROR link', function () {
    settings()->set(['seo.allow_indexing' => true]);
    app()->detectEnvironment(fn () => 'production');
    $org = pick();

    $this->get(route('organizations.show', $org->slug))->assertOk()
        ->assertSee('<meta name="robots" content="noindex,follow">', false)
        ->assertSee('Unclaimed profile')
        ->assertSee('<a href="'.ROR_A.'" rel="noopener" target="_blank" class="inline-block break-all py-1 text-brand underline">'.ROR_A.'</a>', false);

    claimedBy($org, member());
    $this->get(route('organizations.show', $org->slug))->assertSee('content="index,follow"', false)->assertDontSee('Unclaimed profile')->assertSee(ROR_A);
});

/* Updates */

it('updates an unclaimed page by itself, and does nothing the second time', function () {
    $org = pick();
    rorRecord(ROR_A, ['name' => 'Test University of Examples', 'city' => null]);

    expect(follow())->toMatchArray(['organizations_updated' => 1, 'prompts_sent' => 0, 'for_review' => 0])
        ->and($org->fresh()->only(['official_name', 'city', 'slug']))->toBe(['official_name' => 'Test University of Examples', 'city' => null, 'slug' => $org->slug])
        ->and(array_sum(follow()))->toBe(0);
    Notification::assertNothingSent();
});

it('keeps what staff edited on an unclaimed page and asks staff', function () {
    $org = pick();
    $org->update(['official_name' => 'Edited by staff']);
    rorRecord(ROR_A, ['name' => 'New ROR name', 'city' => 'Newtown']);

    expect(follow())->toMatchArray(['organizations_updated' => 1, 'for_review' => 1])
        ->and($org->fresh()->only(['official_name', 'city']))->toBe(['official_name' => 'Edited by staff', 'city' => 'Newtown'])
        ->and(RorUpdateProposal::query()->sole()->changes)->toEqual(['official_name' => ['from' => 'Edited by staff', 'to' => 'New ROR name']]);
});

it('changes a claimed page only where the representative agrees, and does not ask twice', function () {
    $org = claimedBy(pick(), $owner = member());
    rorRecord(ROR_A, ['name' => 'New ROR name', 'city' => 'Newtown']);

    expect(follow())->toMatchArray(['organizations_updated' => 0, 'prompts_sent' => 1])->and($org->fresh()->official_name)->toBe('Test University');
    Notification::assertSentTo($owner, PlatformNotice::class, fn ($n) => str_contains($n->title(), 'ROR update available'));
    $proposal = RorUpdateProposal::query()->sole();
    $url = "/app/org/{$org->ulid}/ror-updates/{$proposal->ulid}";

    $this->actingAs(member())->post($url, ['accept' => ['city']])->assertForbidden();
    $this->actingAs($owner)->get("/app/org/{$org->ulid}")->assertInertia(fn (AssertableInertia $p) => $p->where('rorUpdate.ulid', $proposal->ulid)->has('rorUpdate.fields', 2));
    $this->post($url, ['accept' => ['slug']])->assertSessionHasErrors();
    $this->post($url, ['accept' => ['city']])->assertSessionHasNoErrors();
    $this->post($url, ['accept' => ['official_name']])->assertSessionHasErrors('proposal');

    expect($org->fresh()->only(['official_name', 'city']))->toBe(['official_name' => 'Test University', 'city' => 'Newtown'])
        ->and(array_sum(follow()))->toBe(0);

    rorRecord(ROR_A, ['name' => 'Another ROR name', 'city' => 'Newtown']);
    expect(follow()['prompts_sent'])->toBe(1)
        ->and(RorUpdateProposal::query()->pending()->sole()->changes)->toEqual(['official_name' => ['from' => 'Test University', 'to' => 'Another ROR name']]);
});

it('puts unanswered changes and new ones into a single question', function () {
    $org = claimedBy(pick(), member());
    rorRecord(ROR_A, ['city' => 'Newtown']);
    follow();
    rorRecord(ROR_A, ['city' => 'Newtown', 'name' => 'New ROR name']);
    follow();

    expect(array_keys(RorUpdateProposal::query()->pending()->sole()->changes))->toEqualCanonicalizing(['city', 'official_name']);
});

/* Successors */

it('moves an unclaimed page to its only successor, through a chain', function () {
    $org = pick();
    rorRecord(ROR_A, ['status' => 'withdrawn', 'successors' => [ROR_B]]);
    rorRecord(ROR_B, ['status' => 'inactive', 'successors' => [ROR_C]]);
    rorRecord(ROR_C, ['name' => 'Merged University']);

    expect(follow())->toMatchArray(['references_moved' => 1, 'for_review' => 1])
        ->and($org->fresh()->rorId->value)->toBe(ROR_C)
        ->and($org->fresh()->official_name)->toBe('Merged University')
        ->and(RorUpdateProposal::query()->sole()->only(['kind', 'changes']))->toEqual(['kind' => 'moved', 'changes' => ['from' => ROR_A, 'to' => ROR_C]])
        ->and(AuditLog::query()->where('action', 'organization.ror_id_moved')->sole()->changes)->toEqual(['from' => ROR_A, 'to' => ROR_C])
        ->and(array_sum(follow()))->toBe(0);
});

it('asks staff instead of guessing', function (Closure $retire, string $kind) {
    $org = pick();
    $retire();

    expect(follow())->toMatchArray(['references_moved' => 0, 'for_review' => 1])
        ->and(RorUpdateProposal::query()->sole()->kind)->toBe($kind)
        ->and($org->fresh()->rorId->value)->toBe(ROR_A)
        ->and(array_sum(follow()))->toBe(0);
})->with([
    'several successors' => [function () {
        rorRecord(ROR_B);
        rorRecord(ROR_C);
        rorRecord(ROR_A, ['status' => 'inactive', 'successors' => [ROR_B, ROR_C]]);
    }, 'successor'],
    'no successor' => [fn () => rorRecord(ROR_A, ['status' => 'inactive']), 'retired'],
    'a circle' => [function () {
        rorRecord(ROR_A, ['status' => 'withdrawn', 'successors' => [ROR_B]]);
        rorRecord(ROR_B, ['status' => 'withdrawn', 'successors' => [ROR_A]]);
    }, 'retired'],
    'a record that disappeared' => [fn () => DB::table('ror_records')->where('ror_id', ROR_A)->delete(), 'retired'],
    'a successor with its own page' => [function () {
        rorRecord(ROR_B, ['name' => 'Other University']);
        pick(ROR_B);
        rorRecord(ROR_A, ['status' => 'withdrawn', 'successors' => [ROR_B]]);
    }, 'successor'],
]);

it('never moves the ROR ID of a claimed page without staff', function () {
    $org = claimedBy(pick(), $owner = member());
    rorRecord(ROR_A, ['status' => 'withdrawn', 'successors' => [ROR_B]]);
    rorRecord(ROR_B, ['name' => 'Merged University']);

    follow();
    expect($org->fresh()->rorId->value)->toBe(ROR_A);
    Notification::assertSentTo($owner, PlatformNotice::class, fn ($n) => str_contains($n->title(), 'ROR retired'));

    $proposal = RorUpdateProposal::query()->sole();
    $this->actingAs($owner)->post("/app/org/{$org->ulid}/ror-updates/{$proposal->ulid}", ['accept' => []])->assertNotFound();
    $this->post("/admin/organizations/ror-updates/{$proposal->ulid}", ['successor' => ROR_B])->assertNotFound();

    $this->actingAs(staff())->get('/admin/organizations/ror-updates')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->where('proposals.data.0.candidates.0.name', 'Merged University'));
    $this->post("/admin/organizations/ror-updates/{$proposal->ulid}", ['successor' => ROR_C])->assertSessionHasErrors('successor');
    $this->post("/admin/organizations/ror-updates/{$proposal->ulid}", ['successor' => ROR_B])->assertSessionHasNoErrors();

    // The ID moved. The name is still the representative's to accept.
    expect($org->fresh()->rorId->value)->toBe(ROR_B)
        ->and($org->fresh()->official_name)->toBe('Test University')
        ->and(RorUpdateProposal::query()->pending()->sole()->audience)->toBe('representative');
});

it('does not let two pages share a ROR ID', function () {
    $org = pick();
    rorRecord(ROR_B, ['name' => 'Other University']);
    pick(ROR_B);
    rorRecord(ROR_A, ['status' => 'withdrawn', 'successors' => [ROR_B]]);
    follow();

    $this->actingAs(staff())->post('/admin/organizations/ror-updates/'.RorUpdateProposal::query()->sole()->ulid, ['successor' => ROR_B])->assertSessionHasErrors('successor');
    expect($org->fresh()->rorId->value)->toBe(ROR_A)->and(LinkedIdentifier::query()->where('value', ROR_B)->count())->toBe(1);
});

it('lets staff keep a retired ID or mark a record as checked, and does not ask again', function () {
    $org = pick();
    rorRecord(ROR_A, ['status' => 'inactive']);
    follow();

    $this->actingAs(staff())->post('/admin/organizations/ror-updates/'.RorUpdateProposal::query()->sole()->ulid)->assertSessionHasNoErrors();
    expect(RorUpdateProposal::query()->pending()->count())->toBe(0)->and(array_sum(follow()))->toBe(0)->and($org->fresh()->rorId->value)->toBe(ROR_A);
});

it('has one active answer for a successor search', function () {
    expect(app(RorDirectory::class)->successorOf(ROR_A)->id)->toBeNull();
});
