<?php

use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Modules\Identity\Models\User;
use Modules\Integrations\Models\LinkedIdentifier;
use Modules\Integrations\Support\IdentifierTypes;
use Modules\Notifications\Notifications\PlatformNotice;
use Modules\Organizations\Models\Organization;
use Modules\Organizations\Models\OrganizationType;
use Modules\Organizations\Models\RorUpdateProposal;
use Modules\Organizations\Ror\OrganizationFromRor;
use Modules\Profiles\Models\IndividualProfile;

const LEI = 'HWUPKR0MPOU8FGXBT394';
const ROR_MIT = 'https://ror.org/042nb2s44';

beforeEach(function () {
    $this->owner = member();
    $this->org = organization([], $this->owner);
    $this->base = "/app/org/{$this->org->ulid}";
    $this->add = fn (string $type, string $value, ?Organization $org = null, ?User $by = null) => $this->actingAs($by ?? $this->owner)
        ->post('/app/org/'.($org ?? $this->org)->ulid.'/identifiers', ['type' => $type, 'value' => $value]);
    $this->journal = fn (User $owner) => organization(['official_name' => 'Test Journal', 'organization_type_id' => OrganizationType::query()->where('code', 'academic_journal')->value('id')], $owner);
    $this->decide = fn (LinkedIdentifier $i, string $action, array $data = [], ?User $by = null) => $this->actingAs($by ?? staff())->post("/admin/organizations/identifiers/{$i->ulid}/{$action}", $data);
});

it('stores one form of each type and links to it', function (string $type, string $input, ?string $stored) {
    $types = IdentifierTypes::organization();
    expect($types->normalise($type, $input))->toBe($stored);
    if ($stored !== null) {
        expect($types->url($type, $stored))->toStartWith('https://');
    }
})->with([
    ['ror', 'ror.org/042nb2s44', null],
    ['ror', '042NB2S44', ROR_MIT],
    ['ror', ROR_MIT, ROR_MIT],
    ['issn_print', 'ISSN 20493630', '2049-3630'],
    ['issn_online', 'https://portal.issn.org/resource/ISSN/2434-561x', '2434-561X'],
    ['isni', '0000 0001 2103 2683', '0000000121032683'],
    ['wikidata', 'https://www.wikidata.org/wiki/Q49108', 'Q49108'],
    ['lei', strtolower(LEI), LEI],
    ['crossref_member', 'https://www.crossref.org/members/prep/98', '98'],
    ['crossref_member', 'https://evil.example/98', null],
]);

it('shows a shared type at once as self-reported and asks staff nothing', function () {
    ($this->add)('wikidata', 'Q49108')->assertSessionHasNoErrors();

    $this->get('/organization/'.$this->org->slug)->assertSee('https://www.wikidata.org/wiki/Q49108')->assertSee('· Self-reported');
    expect(LinkedIdentifier::query()->forReview()->count())->toBe(0);
});

it('lets staff confirm an identifier with one holder', function () {
    Notification::fake();
    $staff = staff();
    ($this->add)('lei', LEI)->assertSessionHasNoErrors();
    $identifier = LinkedIdentifier::query()->sole();

    expect($identifier->status)->toBe('self_reported')->and($identifier->exclusive_key)->toBeNull();
    Notification::assertSentTo($staff, PlatformNotice::class);
    $this->actingAs($staff)->get('/admin/organizations/identifiers')->assertOk()
        ->assertInertia(fn (AssertableInertia $p) => $p->component('Admin/Organizations/Identifiers')->where('identifiers.data.0.value', LEI)->where('identifiers.data.0.holder', null));

    ($this->decide)($identifier, 'approve', [], $staff)->assertSessionHasNoErrors();

    expect($identifier->fresh())->status->toBe('staff_reviewed')->exclusive_key->toBe('lei:'.LEI)->verified_by->toBe($staff->id);
    Notification::assertSentTo($this->owner, PlatformNotice::class);
    $this->get('/organization/'.$this->org->slug)->assertSee('· Checked by our staff');
    ($this->decide)($identifier, 'approve')->assertSessionHasErrors(['value' => 'This identifier was already handled.']);
});

it('hides a competing claim and does not tell the claimant', function () {
    ($this->add)('lei', LEI);
    ($this->decide)(LinkedIdentifier::query()->sole(), 'approve');
    $rival = member();
    $other = organization(['official_name' => 'Other Organization'], $rival);

    ($this->add)('lei', LEI, $other, $rival)->assertSessionHasNoErrors()->assertSessionHas('success', 'Identifier added. Our staff will check that it belongs to this organization.');

    $claim = $other->identifiers()->sole();
    expect($claim->status)->toBe('disputed');
    $this->get('/app/org/'.$other->ulid.'/edit')->assertInertia(fn (AssertableInertia $p) => $p->where('identifiers.items.0.state', 'Waiting for a staff check'))->assertDontSee('University of Testing');
    $this->get('/organization/'.$other->slug)->assertDontSee(LEI);

    // Never moved by accident, only on purpose.
    ($this->decide)($claim, 'approve')->assertSessionHasErrors('value');
    expect($this->org->identifiers()->sole()->status)->toBe('staff_reviewed');
    ($this->decide)($claim, 'approve', ['move' => true])->assertSessionHasNoErrors();
    expect($claim->fresh()->status)->toBe('staff_reviewed')
        ->and($this->org->identifiers()->sole())->status->toBe('rejected')->exclusive_key->toBeNull();
    $this->get('/organization/'.$this->org->slug)->assertDontSee(LEI);
});

it('marks other waiting claims as competing once one is confirmed', function () {
    $rival = member();
    $other = organization(['official_name' => 'Other Organization'], $rival);
    ($this->add)('lei', LEI);
    ($this->add)('lei', LEI, $other, $rival);

    ($this->decide)($this->org->identifiers()->sole(), 'approve');

    expect($other->identifiers()->sole()->status)->toBe('disputed');
});

it('shows a declined identifier only in the workspace, with the reason', function () {
    ($this->add)('lei', LEI);
    $identifier = LinkedIdentifier::query()->sole();
    ($this->decide)($identifier, 'reject')->assertSessionHasErrors('reason');
    ($this->decide)($identifier, 'reject', ['reason' => 'The record names another city.'])->assertSessionHasNoErrors();

    $this->actingAs($this->owner)->get($this->base.'/edit')->assertInertia(fn (AssertableInertia $p) => $p->where('identifiers.items.0.state', 'Not accepted: The record names another city.'));
    $this->get('/organization/'.$this->org->slug)->assertDontSee(LEI);
    $this->delete("{$this->base}/identifiers/{$identifier->ulid}")->assertSessionHasNoErrors();
    expect(LinkedIdentifier::query()->count())->toBe(0);
});

it('allows ISSNs on journals only, and print and online share one owner', function () {
    ($this->add)('issn_print', '2049-3630')->assertSessionHasErrors('type');

    $journal = ($this->journal)($this->owner);
    ($this->add)('issn_print', '2049-3630', $journal)->assertSessionHasNoErrors();
    ($this->add)('issn_online', '2049-3630', $journal)->assertSessionHasErrors(['value' => 'This identifier is already on the list.']);
    ($this->decide)($journal->identifiers()->sole(), 'approve')->assertSessionHasNoErrors();

    $rival = member();
    $second = ($this->journal)($rival);
    ($this->add)('issn_online', '2049-3630', $second, $rival);
    expect($second->identifiers()->sole()->status)->toBe('disputed');
});

it('checks a ROR ID against our copy, then follows its record', function () {
    ($this->add)('ror', ROR_MIT)->assertSessionHasErrors('value');
    rorTestRecord(ROR_MIT, ['name' => 'University of Testing', 'country_code' => 'NL', 'city' => 'Delft']);
    ($this->add)('ror', ROR_MIT)->assertSessionHasNoErrors();
    claimOrganization($this->org->fresh()->load('claims'), member());

    ($this->decide)(LinkedIdentifier::query()->sole(), 'approve')->assertSessionHasNoErrors();

    // Nothing on the page changes by itself; the representatives are asked.
    expect($this->org->fresh()->city)->toBe('Leiden')
        ->and(RorUpdateProposal::query()->sole())->audience->toBe('representative')->changes->toHaveKey('city');
    $this->actingAs($this->owner)->delete("{$this->base}/identifiers/".LinkedIdentifier::query()->sole()->ulid)->assertSessionHasErrors('value');
});

it('never takes a ROR ID from the page made for it', function () {
    rorTestRecord(ROR_MIT);
    $page = app(OrganizationFromRor::class)->handle(ROR_MIT);
    ($this->add)('ror', ROR_MIT)->assertSessionHasNoErrors();
    $claim = $this->org->identifiers()->sole();

    ($this->decide)($claim, 'approve', ['move' => true])->assertSessionHasErrors(['value' => 'Another organization page already uses this ROR ID. If both describe the same organization, merge them.']);
    expect($page->rorId()->exists())->toBeTrue()->and($claim->fresh()->status)->toBe('disputed');
});

it('keeps outsiders, viewers and staff with an interest out', function () {
    ($this->add)('lei', LEI);
    $identifier = LinkedIdentifier::query()->sole();
    $viewer = member();
    $this->org->representatives()->create(['user_id' => $viewer->id, 'role' => 'viewer', 'granted_via' => 'admin']);

    ($this->add)('wikidata', 'Q1', by: member())->assertForbidden();
    ($this->add)('wikidata', 'Q1', by: $viewer)->assertForbidden();
    $this->actingAs($viewer)->delete("{$this->base}/identifiers/{$identifier->ulid}")->assertForbidden();
    $mine = organization([], $viewer);
    $this->delete("/app/org/{$mine->ulid}/identifiers/{$identifier->ulid}")->assertNotFound();
    ($this->decide)($identifier, 'approve', by: $this->owner)->assertNotFound();

    $interested = staff();
    $this->org->representatives()->create(['user_id' => $interested->id, 'role' => 'admin', 'granted_via' => 'admin']);
    ($this->decide)($identifier, 'approve', by: $interested)->assertSessionHasErrors('value');
    expect($identifier->fresh()->status)->toBe('self_reported');
});

it('never makes a member or profile', function () {
    $before = [User::query()->count(), IndividualProfile::query()->count()];
    ($this->add)('lei', LEI);
    ($this->add)('wikidata', 'Q1');
    expect([User::query()->count(), IndividualProfile::query()->count()])->toBe($before);
});
