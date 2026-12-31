<?php

use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Modules\Membership\Models\Membership;
use Modules\Membership\Models\PartnerKey;
use Modules\Membership\Models\Supporter;
use Modules\Membership\Models\SupporterPayment;
use Modules\Membership\Services\MembershipPersonalData;
use Modules\Membership\Services\Supporters;
use Modules\Notifications\Notifications\PlatformNotice;
use Modules\Organizations\Models\OrganizationType;
use Modules\Organizations\Models\PartnerOffer;

beforeEach(function () {
    Notification::fake();
    $this->editor = member();
    $this->journal = organization(['official_name' => 'Journal of Tests', 'organization_type_id' => OrganizationType::query()->where('code', 'academic_journal')->value('id')], $this->editor);
    $this->offer = PartnerOffer::query()->create(['organization_id' => $this->journal->id, 'discount_percent' => 25, 'applies_to' => 'All fees', 'ends_on' => today()->addYears(3), 'status' => 'approved']);
    settings()->set(['supporters.open' => true]);
    $this->member = issuedMember();
    $this->staff = staff();
    $this->id = '1AB23456CD789012E';
    $this->pay = fn (string $plan = 'year', ?string $id = null) => app(Supporters::class)->report($this->member, $plan, $id ?? $this->id);
    $this->codes = "/app/org/{$this->journal->ulid}/discount-codes";
});

it('stays closed until it is switched on and a partner journal is listed', function () {
    $this->get('/supporters')->assertOk()->assertSee('US$50')->assertSee('US$595')->assertDontSee('paypal.com', false);
    $this->get('/partners')->assertSee('supporting membership')->assertDontSee('cannot be used yet');
    $this->offer->update(['status' => 'ended']);
    $this->get('/supporters')->assertNotFound();
    $this->actingAs($this->member)->get('/app/supporter')->assertNotFound();
    $this->post('/app/supporter', ['plan' => 'year', 'reference' => $this->id])->assertNotFound();
    $this->offer->update(['status' => 'approved']);
    settings()->set(['supporters.open' => false]);
    $this->get('/supporters')->assertNotFound();
    $this->actingAs($this->staff)->get('/supporters')->assertOk()->assertSee('Preview for staff')->assertSee('noindex', false);
});

it('goes from the payment to a code that journals can check', function () {
    $this->actingAs($this->member)->get('/app/supporter')->assertInertia(fn (AssertableInertia $p) => $p->component('App/Supporter')->has('plans', 2)->where('running', null)->where('plans.0.url', fn ($u) => str_starts_with($u, 'https://www.paypal.com/')));
    $this->post('/app/supporter', ['plan' => 'year', 'reference' => 'short'])->assertSessionHasErrors('reference');
    $this->post('/app/supporter', ['plan' => 'year', 'reference' => ' '.strtolower($this->id).' '])->assertSessionHasNoErrors();
    $payment = SupporterPayment::query()->sole();
    $code = Supporter::query()->sole()->displayCode();
    expect(app(Supporters::class)->accepts($code))->toBeFalse(); // not confirmed yet

    $this->post("/admin/supporters/{$payment->ulid}/confirm")->assertNotFound();
    $this->actingAs($this->staff)->get('/admin/supporters')->assertInertia(fn (AssertableInertia $p) => $p->where('counts.reported', 1)->where('payments.data.0.reference', $this->id));
    $this->post("/admin/supporters/{$payment->ulid}/confirm")->assertSessionHasNoErrors();
    $this->post("/admin/supporters/{$payment->ulid}/confirm")->assertSessionHasErrors('payment');
    expect($payment->fresh()->ends_on->toDateString())->toBe(today()->addYearNoOverflow()->subDay()->toDateString());
    Notification::assertSentTo($this->member, PlatformNotice::class, fn (PlatformNotice $n) => str_contains(serialize($n), 'Thank you for your support'));

    $this->actingAs($this->member)->get('/app/supporter')->assertInertia(fn (AssertableInertia $p) => $p->where('running.code', $code));
    $this->actingAs($this->editor)->post($this->codes, ['code' => strtolower($code)])->assertSessionHas('partner_result', ['valid' => true, 'discount_percent' => 25]);
    expect(Supporter::query()->sole()->first_checked_at)->not->toBeNull();
    $this->travel(366)->days();
    expect(app(Supporters::class)->accepts($code))->toBeFalse();
});

it('uses a transaction ID once and checks one payment at a time', function () {
    ($this->pay)();
    $this->actingAs($this->member)->post('/app/supporter', ['plan' => 'life', 'reference' => '9ZZ23456CD789012E'])->assertSessionHasErrors('reference');
    $this->actingAs(member())->post('/app/supporter', ['plan' => 'year', 'reference' => $this->id])->assertSessionHasErrors('reference');
});

it('adds a renewal after the running year, and life has no end', function () {
    $supporters = app(Supporters::class);
    $supporters->confirm(($this->pay)(), $this->staff);
    $supporters->confirm($next = ($this->pay)('year', '2AB23456CD789012E'), $this->staff);
    expect($next->fresh()->starts_on->toDateString())->toBe(today()->addYearNoOverflow()->toDateString());
    $supporters->confirm(($this->pay)('life', '3AB23456CD789012E'), $this->staff);
    expect($supporters->running($this->member->id)?->ends_on)->toBeNull();
});

it('lets staff add, decline and end, but never for themselves', function () {
    $id = Membership::query()->where('user_id', $this->member->id)->sole()->displayId();
    $this->actingAs($this->staff)->post('/admin/supporters', ['member_id' => 'nobody', 'plan' => 'year', 'reference' => $this->id])->assertSessionHasErrors('member_id');
    $this->post('/admin/supporters', ['member_id' => $id, 'plan' => 'life', 'reference' => $this->id])->assertSessionHasNoErrors();
    $payment = SupporterPayment::query()->sole();
    $code = $payment->supporter->code;
    $this->post("/admin/supporters/{$payment->ulid}/end")->assertSessionHasErrors('reason');
    $this->post("/admin/supporters/{$payment->ulid}/end", ['reason' => 'Refunded as you asked.'])->assertSessionHasNoErrors();
    expect(app(Supporters::class)->accepts($code))->toBeFalse();
    $second = ($this->pay)('year', '2AB23456CD789012E');
    $this->post("/admin/supporters/{$second->ulid}/decline", ['reason' => 'No such payment arrived.'])->assertSessionHasNoErrors();
    expect($second->fresh()->status)->toBe('declined');

    $own = app(Supporters::class)->report($this->staff, 'year', '4AB23456CD789012E');
    $this->post("/admin/supporters/{$own->ulid}/confirm")->assertSessionHasErrors('payment');
    expect($own->fresh()->status)->toBe('reported');
});

it('answers a partner website with yes or no only', function () {
    app(Supporters::class)->confirm(($this->pay)(), $this->staff);
    $code = Supporter::query()->sole()->displayCode();
    $this->actingAs($this->editor)->post($this->codes.'/key')->assertSessionHasNoErrors();
    $key = session('partner_key');
    expect(PartnerKey::query()->sole()->key_hash)->toBe(hash('sha256', $key));
    auth()->logout();

    $ask = fn (string $key, string $code) => $this->postJson('/api/v1/partner-discount', ['code' => $code], ['Authorization' => 'Bearer '.$key]);
    $ask($key, $code)->assertOk()->assertExactJson(['valid' => true, 'discount_percent' => 25]);
    $ask($key, 'ABCD-EFGH-JKMN')->assertOk()->assertExactJson(['valid' => false, 'discount_percent' => 0]);
    $ask('wrong', $code)->assertUnauthorized();
    $ask('', $code)->assertUnauthorized();
    $this->offer->update(['status' => 'ended']);
    $ask($key, $code)->assertForbidden();
});

it('opens the code page only to owners and admins of a running partner', function () {
    $this->actingAs($this->editor)->get($this->codes)->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->component('App/Org/DiscountCodes')->where('access.exists', false));
    $this->actingAs($this->member)->post($this->codes, ['code' => 'x'])->assertForbidden();
    $this->offer->update(['ends_on' => today()->subDay()]);
    $this->actingAs($this->editor)->post($this->codes.'/key')->assertForbidden();
});

it('replaces a code, and exports and deletes everything with the account', function () {
    app(Supporters::class)->confirm(($this->pay)(), $this->staff);
    $old = Supporter::query()->sole()->code;
    $this->actingAs($this->member)->post('/app/supporter/code')->assertSessionHasNoErrors();
    expect(app(Supporters::class)->accepts($old))->toBeFalse()->and(app(Supporters::class)->accepts(Supporter::query()->sole()->code))->toBeTrue();
    $data = app(MembershipPersonalData::class);
    expect($data->export($this->member->id)['supporter']['payments'][0]['reference'])->toBe($this->id);
    $data->anonymise($this->member->id);
    expect(Supporter::query()->count() + SupporterPayment::query()->count())->toBe(0);
});
