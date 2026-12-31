<?php

use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Modules\Notifications\Notifications\PlatformNotice;
use Modules\Organizations\Enums\OrgRole;
use Modules\Organizations\Models\Organization;
use Modules\Organizations\Models\OrganizationType;
use Modules\Organizations\Models\PartnerOffer;
use Modules\Organizations\Services\PartnerOffers;
use Modules\Platform\Models\AuditLog;

beforeEach(function () {
    Notification::fake();
    $this->type = fn (string $code) => ['organization_type_id' => OrganizationType::query()->where('code', $code)->value('id')];
    $this->owner = member();
    $this->journal = organization(['official_name' => 'Journal of Tests'] + ($this->type)('academic_journal'), $this->owner);
    $this->url = "/app/org/{$this->journal->ulid}/partner";
    $this->data = ['discount_percent' => 20, 'applies_to' => 'The article fee of all our journals.', 'conditions' => 'One discount per article.', 'ends_on' => today()->addYear()->toDateString(), 'terms' => true];
    $this->staff = staff('organization_admin');
    $this->offer = fn (Organization $o, array $more = []) => PartnerOffer::query()->create($more + ['organization_id' => $o->id, 'discount_percent' => 25, 'applies_to' => 'All article fees', 'ends_on' => today()->addYear(), 'status' => 'approved', 'is_connected' => false]);
});

it('goes from the journal through staff to the public list', function () {
    $this->get('/partners')->assertOk()->assertSee('There are no partner journals yet');
    $this->actingAs($this->owner)->get($this->url)->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->component('App/Org/Partner')->where('least', 20)->has('offers', 0));
    $this->post($this->url, $this->data)->assertSessionHasNoErrors();
    $offer = PartnerOffer::query()->sole();
    $this->get('/partners')->assertDontSee('Journal of Tests');

    $admin = "/admin/organizations/partners/{$offer->ulid}";
    $this->post("{$admin}/approve", ['connected' => false])->assertNotFound();
    $this->actingAs($this->staff)->get('/admin/organizations/partners')->assertInertia(fn (AssertableInertia $p) => $p->where('counts.waiting', 1)->where('offers.data.0.organization', 'Journal of Tests'));
    $this->post("{$admin}/approve")->assertSessionHasErrors('connected');
    $this->post("{$admin}/approve", ['connected' => '1'])->assertSessionHasNoErrors();
    Notification::assertSentTo($this->owner, PlatformNotice::class);
    expect(AuditLog::query()->where('action', 'partner_offer.approved')->count())->toBe(1);

    $this->get('/partners')->assertSee('Journal of Tests')->assertSee('One discount per article.')->assertSee('These discounts cannot be used yet')
        ->assertSee('Connected to the people who run');
    // A second click changes nothing.
    $this->post("{$admin}/approve", ['connected' => '0'])->assertSessionHasErrors('offer');
    expect($offer->fresh()->is_connected)->toBeTrue();
});

it('checks the discount, the dates and the terms', function (array $wrong, string $field) {
    $this->actingAs($this->owner)->post($this->url, $wrong + $this->data)->assertSessionHasErrors($field);
    expect(PartnerOffer::query()->count())->toBe(0);
})->with([
    [['discount_percent' => 19], 'discount_percent'],
    [['discount_percent' => 101], 'discount_percent'],
    [['ends_on' => '2020-01-01'], 'ends_on'],
    [['ends_on' => '2099-01-01'], 'ends_on'],
    [['terms' => false], 'terms'],
    [['applies_to' => ''], 'applies_to'],
]);

it('is open only to owners and admins of journals and publishers', function () {
    $editor = member();
    $this->journal->representatives()->create(['user_id' => $editor->id, 'role' => OrgRole::Editor->value, 'granted_via' => 'invite']);
    $this->actingAs($editor)->post($this->url, $this->data)->assertForbidden();
    $this->actingAs(member())->get($this->url)->assertForbidden();

    $university = organization([], $this->owner);
    $this->actingAs($this->owner)->get("/app/org/{$university->ulid}/partner")->assertNotFound();
    $tabs = fn (Organization $o) => array_column($this->get("/app/org/{$o->ulid}")->inertiaProps('workspace.tabs'), 'label');
    expect($tabs($university))->not->toContain('Partner offer')->and($tabs($this->journal))->toContain('Partner offer');
});

it('keeps the running offer until the new version is approved', function () {
    $old = ($this->offer)($this->journal);
    $this->actingAs($this->owner)->post($this->url, ['discount_percent' => 30] + $this->data);
    $this->post($this->url, ['discount_percent' => 40] + $this->data);
    expect(PartnerOffer::query()->where('status', 'submitted')->sole()->discount_percent)->toBe(40);
    $this->get('/partners')->assertSee('25%')->assertDontSee('40%');

    $new = PartnerOffer::query()->where('status', 'submitted')->sole();
    app(PartnerOffers::class)->approve($new, $this->staff, false);
    expect($old->fresh()->status)->toBe('ended');
    $this->get('/partners')->assertSee('40%')->assertDontSee('25%');

    $this->delete("{$this->url}/{$new->ulid}")->assertSessionHasNoErrors();
    $this->get('/partners')->assertDontSee('Journal of Tests');
    $other = ($this->offer)(organization(($this->type)('academic_journal')));
    $this->delete("{$this->url}/{$other->ulid}")->assertNotFound();
});

it('tells the journal why an offer was declined or removed', function () {
    $offer = ($this->offer)($this->journal, ['status' => 'submitted']);
    $this->actingAs($this->staff)->post("/admin/organizations/partners/{$offer->ulid}/decline")->assertSessionHasErrors('reason');
    $this->post("/admin/organizations/partners/{$offer->ulid}/decline", ['reason' => 'Please name the journals.'])->assertSessionHasNoErrors();
    $running = ($this->offer)($this->journal);
    $this->post("/admin/organizations/partners/{$running->ulid}/remove", ['reason' => 'The discount was refused.'])->assertSessionHasNoErrors();
    expect([$offer->fresh()->status, $running->fresh()->status])->toBe(['declined', 'ended']);
    Notification::assertSentToTimes($this->owner, PlatformNotice::class, 2);
});

it('lets nobody decide about an organization they represent', function () {
    $this->journal->representatives()->create(['user_id' => $this->staff->id, 'role' => 'viewer', 'granted_via' => 'invite']);
    $offer = ($this->offer)($this->journal, ['status' => 'submitted']);
    $this->actingAs($this->staff)->post("/admin/organizations/partners/{$offer->ulid}/approve", ['connected' => '0'])->assertSessionHasErrors('offer');
    expect($offer->fresh()->status)->toBe('submitted');
});

it('lists partners by name, and hides expired offers and closed pages', function () {
    ($this->offer)(organization(['official_name' => 'Zeta Press'] + ($this->type)('journal_publisher')), ['discount_percent' => 90]);
    ($this->offer)(organization(['official_name' => 'alpha Letters'] + ($this->type)('academic_journal')));
    ($this->offer)(organization(['official_name' => 'Late Journal'] + ($this->type)('academic_journal')), ['ends_on' => today()->subDay()]);
    ($this->offer)(organization(['official_name' => 'Closed Journal', 'status' => 'suspended'] + ($this->type)('academic_journal')));
    ($this->offer)($this->journal, ['ends_on' => today()]);
    $this->get('/partners')->assertSeeInOrder(['alpha Letters', 'Journal of Tests', 'Zeta Press'])->assertDontSee('Late Journal')->assertDontSee('Closed Journal');
});

it('moves offers when two pages are merged, and the kept page wins', function () {
    $duplicate = organization(($this->type)('academic_journal'));
    $kept = ($this->offer)($this->journal);
    $moved = ($this->offer)($duplicate);
    $waiting = ($this->offer)($duplicate, ['status' => 'submitted']);
    app(PartnerOffers::class)->moveTo($this->journal, $duplicate);
    expect([$kept->fresh()->status, $moved->fresh()->status, $waiting->fresh()->status])->toBe(['approved', 'ended', 'submitted'])
        ->and(PartnerOffer::query()->where('organization_id', $duplicate->id)->count())->toBe(0);
});

it('asks search engines to index the list only once it has a partner', function () {
    settings()->set(['seo.allow_indexing' => true]);
    app()->detectEnvironment(fn () => 'production');
    $this->get('/partners')->assertSee('noindex,follow', false);
    ($this->offer)($this->journal);
    $this->get('/partners')->assertDontSee('noindex', false);
});
