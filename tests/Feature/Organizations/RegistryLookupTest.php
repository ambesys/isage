<?php

use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Modules\Identity\Models\User;
use Modules\Integrations\Models\LinkedIdentifier;
use Modules\Membership\Services\MembershipTypes;
use Modules\Notifications\Notifications\PlatformNotice;
use Modules\Organizations\Models\Organization;
use Modules\Organizations\Models\OrganizationClaim;
use Modules\Organizations\Models\OrganizationType;
use Modules\Organizations\Ror\OrganizationFromRor;
use Modules\Profiles\Models\IndividualProfile;
use Modules\Verification\Models\VerificationRequest;

const LOOKUP_ISSN = '2049-3630';
const LOOKUP_LEI = 'HWUPKR0MPOU8FGXBT394';

/** @return array<string, mixed> */
function gleifRecord(array $entity = []): array
{
    return ['attributes' => ['lei' => LOOKUP_LEI, 'entity' => $entity + [
        'legalName' => ['name' => 'Test Instruments B.V.'], 'category' => 'GENERAL', 'status' => 'ACTIVE',
        'headquartersAddress' => ['city' => 'Delft', 'country' => 'NL'],
    ]]];
}

function crossrefJournal(): array
{
    return ['message' => ['title' => 'Journal of &amp; Testing', 'publisher' => 'Test Press', 'issn-type' => [['type' => 'electronic', 'value' => LOOKUP_ISSN]]]];
}

beforeEach(function () {
    Http::preventStrayRequests();
    $this->member = member();
    $this->look = fn (string $kind, string $q) => $this->actingAs($this->member)->getJson("/app/lookup/{$kind}?q=".urlencode($q))->assertOk();
    $this->register = fn (string $type, array $identifiers) => $this->actingAs($this->member)->post('/app/organizations', [
        'official_name' => 'Test Registration', 'organization_type_id' => OrganizationType::query()->where('code', $type)->value('id'), 'country_code' => 'NL',
        'claimant_position' => 'Editor', 'authority_confirmed' => true, 'identifiers' => $identifiers,
    ]);
});

it('finds a journal in Crossref and asks only once', function () {
    Http::fake(['api.crossref.org/journals/'.LOOKUP_ISSN => Http::response(crossrefJournal())]);

    foreach ([1, 2] as $ignored) {
        ($this->look)('journals', '20493630')->assertJson(['status' => 'found', 'results' => [[
            'source' => 'Crossref', 'name' => 'Journal of & Testing', 'publisher' => 'Test Press', 'issn_online' => LOOKUP_ISSN, 'issn_print' => null, 'page' => null,
        ]]]);
    }
    Http::assertSentCount(1);
});

it('asks OpenAlex when Crossref does not know the ISSN', function () {
    Http::fake(['api.crossref.org/*' => Http::response('', 404), 'api.openalex.org/*' => Http::response(['display_name' => 'Open Test Journal', 'homepage_url' => 'javascript:alert(1)'])]);

    ($this->look)('journals', LOOKUP_ISSN)->assertJsonPath('results.0.name', 'Open Test Journal')->assertJsonPath('results.0.website', null);
});

it('does not call a registry for a mistyped number or a very short name', function () {
    Http::fake();
    ($this->look)('journals', '2049-3631')->assertJson(['status' => 'invalid']);
    ($this->look)('companies', 'ab')->assertJson(['status' => 'invalid']);
    Http::assertNothingSent();
});

it('says "did not answer" and not "not found" when a registry is down', function () {
    Http::fake(['api.crossref.org/*' => Http::response('', 503), 'api.openalex.org/*' => Http::response('', 404), 'api.gleif.org/*' => Http::failedConnection()]);

    ($this->look)('journals', LOOKUP_ISSN)->assertJson(['status' => 'unavailable']);
    ($this->look)('companies', 'Test Instruments')->assertJson(['status' => 'unavailable']);
});

it('says "not found" when both registries answered', function () {
    Http::fake(['*' => Http::response('', 404)]);
    ($this->look)('journals', LOOKUP_ISSN)->assertJson(['status' => 'not_found']);
});

it('can be switched off, and stays below the provider limit', function () {
    Http::fake(['*' => Http::response(['data' => []])]);
    config(['integrations.gleif.enabled' => false]);
    ($this->look)('companies', 'Test Instruments')->assertJson(['status' => 'unavailable']);
    Http::assertNothingSent();

    config(['integrations.gleif.enabled' => true, 'integrations.gleif.per_minute' => 1]);
    ($this->look)('companies', 'Test Instruments')->assertJson(['status' => 'not_found']);
    ($this->look)('companies', 'Another Company')->assertJson(['status' => 'unavailable']);
    Http::assertSentCount(1);
});

it('finds companies but never sole traders, and sends nothing about the member', function () {
    Http::fake(['api.gleif.org/*' => Http::response(['data' => [gleifRecord(), gleifRecord(['category' => 'SOLE_PROPRIETOR', 'legalName' => ['name' => 'Jan Example']])]])]);

    ($this->look)('companies', 'Test Instruments')->assertJsonCount(1, 'results')
        ->assertJsonPath('results.0.name', 'Test Instruments B.V.')->assertJsonPath('results.0.country_code', 'NL')->assertJsonPath('results.0.lei', LOOKUP_LEI);
    Http::assertSent(fn (ClientRequest $r) => ! str_contains($r->url().json_encode($r->headers()), $this->member->email));
});

it('creates no member, profile or organization by looking something up', function () {
    Http::fake(['api.gleif.org/*' => Http::response(['data' => [gleifRecord()]]), 'api.crossref.org/*' => Http::response(crossrefJournal())]);
    $count = fn () => [User::query()->count(), IndividualProfile::query()->count(), Organization::withTrashed()->count(), LinkedIdentifier::query()->count()];
    $before = $count();

    ($this->look)('companies', 'Test Instruments');
    ($this->look)('journals', LOOKUP_ISSN);

    expect($count())->toBe($before);
});

it('points to the page that already holds the number', function () {
    Http::fake(['api.gleif.org/*' => Http::response(['data' => gleifRecord()])]);
    $org = organization(['official_name' => 'Test Instruments']);
    LinkedIdentifier::query()->create(['organization_id' => $org->id, 'type' => 'lei', 'value' => LOOKUP_LEI, 'source' => 'member', 'status' => 'staff_reviewed', 'exclusive_key' => 'lei:'.LOOKUP_LEI]);

    ($this->look)('companies', LOOKUP_LEI)->assertJsonPath('results.0.page.url', route('organizations.show', $org->slug));

    $org->update(['status' => 'suspended']);
    ($this->look)('companies', LOOKUP_LEI)->assertJsonPath('results.0.page', null);
});

it('is for signed-in members only', function () {
    $this->getJson('/app/lookup/journals?q='.LOOKUP_ISSN)->assertUnauthorized();
});

it('keeps the ISSN with a registration and asks staff after the approval', function () {
    Notification::fake();
    $staff = staff('super_admin');
    ($this->register)('academic_journal', ['issn_print' => '20493630', 'issn_online' => ''])->assertSessionHasNoErrors();

    $identifier = LinkedIdentifier::query()->sole();
    expect($identifier->only(['value', 'status', 'exclusive_key']))->toBe(['value' => LOOKUP_ISSN, 'status' => 'self_reported', 'exclusive_key' => null]);
    Notification::assertNotSentTo($staff, PlatformNotice::class, fn (PlatformNotice $n) => str_contains(json_encode($n->toArray($staff)), 'identifier needs'));

    $queue = fn (int $n) => $this->actingAs($staff)->get('/admin/organizations/identifiers')->assertInertia(fn (AssertableInertia $p) => $p->has('identifiers.data', $n));
    $queue(0);
    $this->post("/admin/organizations/identifiers/{$identifier->ulid}/approve")->assertSessionHasErrors('value');
    $request = VerificationRequest::query()->where('kind', 'organization')->sole();
    $this->get("/admin/verification/{$request->ulid}")->assertInertia(fn (AssertableInertia $p) => $p->where('request.numbers.0.value', LOOKUP_ISSN));

    Organization::query()->sole()->update(['status' => 'active']);
    $queue(1);
});

it('refuses numbers that do not fit', function (string $type, array $identifiers, string $field) {
    ($this->register)($type, $identifiers)->assertSessionHasErrors("identifiers.{$field}");
    expect(OrganizationClaim::query()->count())->toBe(0);
})->with([
    'wrong check digit' => ['academic_journal', ['issn_print' => '2049-3631'], 'issn_print'],
    'same number twice' => ['academic_journal', ['issn_print' => LOOKUP_ISSN, 'issn_online' => LOOKUP_ISSN], 'issn_online'],
    'ISSN for a company' => ['company', ['issn_print' => LOOKUP_ISSN], 'issn_print'],
    'wrong LEI' => ['company', ['lei' => 'HWUPKR0MPOU8FGXBT395'], 'lei'],
]);

it('shows staff what the registry says', function () {
    Http::fake(['api.gleif.org/*' => Http::response(['data' => gleifRecord(['status' => 'INACTIVE'])])]);
    $org = organization();
    $identifier = LinkedIdentifier::query()->create(['organization_id' => $org->id, 'type' => 'lei', 'value' => LOOKUP_LEI, 'source' => 'member', 'status' => 'self_reported']);
    $url = "/admin/organizations/identifiers/{$identifier->ulid}/registry";

    $this->actingAs($this->member)->getJson($url)->assertNotFound();
    $this->actingAs(staff())->getJson($url)->assertOk()->assertJson(['status' => 'found', 'name' => 'Test Instruments B.V.', 'detail' => 'Delft, NL, no longer active']);
});

it('has a company type with its own membership category', function () {
    $type = OrganizationType::query()->where('code', 'company')->sole();
    expect(app(MembershipTypes::class)->forOrganization(organization(['organization_type_id' => $type->id]))->code)->toBe('CP');

    rorTestRecord('https://ror.org/0testcc01', ['types' => ['company', 'funder']]);
    expect(app(OrganizationFromRor::class)->handle('https://ror.org/0testcc01')->type->code)->toBe('company');
});
