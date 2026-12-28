<?php

use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Modules\Notifications\Notifications\PlatformNotice;
use Modules\Organizations\Models\RorUpdateProposal;
use Modules\Organizations\Ror\FollowRorChanges;
use Modules\Organizations\Ror\OrganizationFromRor;

const ROR_X = 'https://ror.org/0testaa09';

beforeEach(function () {
    Notification::fake();
    rorTestRecord(ROR_X);
    $this->owner = member();
    $this->org = claimOrganization(app(OrganizationFromRor::class)->handle(ROR_X), $this->owner);
    rorTestRecord(ROR_X, ['name' => 'New ROR name']);
    app(FollowRorChanges::class)->follow();
    $this->proposal = RorUpdateProposal::query()->sole();
    $this->staffUrl = "/admin/organizations/ror-updates/{$this->proposal->ulid}";
});

$titles = fn ($user) => Notification::sent($user, PlatformNotice::class)->map(fn ($n) => $n->title())->all();

it('reminds representatives once after 30 days', function () use ($titles) {
    $this->travel(29)->days();
    $this->artisan('ror:follow-up')->assertSuccessful();
    expect($titles($this->owner))->toHaveCount(1);

    $this->travel(2)->days();
    $this->artisan('ror:follow-up');
    $this->artisan('ror:follow-up');

    expect($titles($this->owner))->toHaveCount(2)->and($titles($this->owner)[1])->toStartWith('Reminder:')
        ->and($this->org->fresh()->official_name)->toBe('Test University')
        ->and($this->proposal->fresh()->isForStaff())->toBeFalse();
    $this->actingAs(staff())->post($this->staffUrl, ['accept' => ['official_name']])->assertNotFound();
});

it('passes it to staff after 60 days and never accepts it by itself', function () use ($titles) {
    $staff = staff();
    $this->travel(61)->days();
    $this->artisan('ror:follow-up');
    $this->artisan('ror:follow-up');
    $this->travel(300)->days();
    $this->artisan('ror:follow-up');

    expect($titles($staff))->toBe(['ROR updates need a staff decision'])
        ->and($this->org->fresh()->official_name)->toBe('Test University')
        ->and($this->proposal->fresh()->status)->toBe('pending');

    $this->actingAs($staff)->get('/admin/organizations/ror-updates')->assertInertia(fn (AssertableInertia $p) => $p->where('proposals.data.0.unanswered', true));
    $this->post($this->staffUrl, ['accept' => ['official_name']])->assertSessionHasNoErrors();

    expect($this->org->fresh()->official_name)->toBe('New ROR name')
        ->and($titles($this->owner))->toContain('Details updated for New ROR name');
});

it('still lets a representative answer after 60 days', function () {
    $this->travel(61)->days();
    $this->artisan('ror:follow-up');

    $this->actingAs($this->owner)->post("/app/org/{$this->org->ulid}/ror-updates/{$this->proposal->ulid}", ['accept' => []])->assertSessionHasNoErrors();
    expect($this->proposal->fresh()->status)->toBe('declined');
    $this->actingAs(staff())->post($this->staffUrl, ['accept' => ['official_name']])->assertSessionHasErrors('proposal');
});

it('counts from the oldest unanswered change', function () {
    $this->travel(50)->days();
    rorTestRecord(ROR_X, ['name' => 'New ROR name', 'city' => 'Newtown']);
    app(FollowRorChanges::class)->follow();
    $this->travel(11)->days();
    $this->artisan('ror:follow-up');

    expect(RorUpdateProposal::query()->pending()->sole()->isForStaff())->toBeTrue();
});

it('drops the question when the representative typed the new details in', function () {
    $this->org->update(['official_name' => 'New ROR name']);
    $this->travel(31)->days();
    $this->artisan('ror:follow-up');

    expect($this->proposal->fresh()->status)->toBe('superseded');
});

it('shows ROR\'s version after a decline to staff only', function () {
    $differences = fn () => $this->actingAs(staff())->get('/admin/organizations/ror-updates')->assertOk()->viewData('page')['props']['differences']['data'];
    expect($differences())->toBe([]); // not decided yet

    $this->actingAs($this->owner)->post("/app/org/{$this->org->ulid}/ror-updates/{$this->proposal->ulid}", ['accept' => []]);

    expect($differences())->toHaveCount(1)
        ->and($differences()[0]['fields'])->toBe([['field' => 'official_name', 'label' => 'Official name', 'from' => 'Test University', 'to' => 'New ROR name']]);

    $this->actingAs($this->owner)->get('/admin/organizations/ror-updates')->assertNotFound();
    foreach (['', '/ror', '/edit'] as $tab) {
        $this->get("/app/org/{$this->org->ulid}{$tab}")->assertOk()->assertDontSee('New ROR name');
    }
    $this->get(route('organizations.show', $this->org->slug))->assertOk()->assertDontSee('New ROR name');
    expect($this->org->fresh()->toArray())->not->toHaveKey('ror_values');

    $this->org->update(['official_name' => 'New ROR name']);
    expect($differences())->toBe([]);
});
