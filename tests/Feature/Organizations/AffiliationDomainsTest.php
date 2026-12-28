<?php

use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Modules\Identity\Models\User;
use Modules\Notifications\Notifications\PlatformNotice;
use Modules\Organizations\Domains\EmailDomainRules;
use Modules\Organizations\Domains\PublicSuffixList;
use Modules\Organizations\Models\AffiliationDomain;
use Modules\Organizations\Models\Organization;
use Modules\Organizations\Ror\OrganizationFromRor;
use Modules\Profiles\Models\OrganizationAffiliation;
use Modules\Verification\Models\VerificationClaim;

const MAIL_ROR = 'https://ror.org/042nb2s44';

beforeEach(function () {
    Notification::fake();
    $this->member = member();
    $this->page = function (array $domains, ?string $website = 'https://www.test-uni.ac.uk/about'): Organization {
        rorTestRecord(MAIL_ROR, ['website' => $website]);
        DB::table('ror_records')->where('ror_id', MAIL_ROR)->update(['domains' => json_encode($domains)]);

        return app(OrganizationFromRor::class)->handle(MAIL_ROR);
    };
    $this->send = function (Organization $org, string $email, ?User $by = null) {
        $by ??= $this->member;
        $item = OrganizationAffiliation::query()->where('user_id', $by->id)->where('organization_id', $org->id)->first()
            ?? OrganizationAffiliation::query()->forceCreate(['user_id' => $by->id, 'organization_id' => $org->id, 'position_title' => 'Lecturer', 'is_current' => true]);

        return $this->actingAs($by)->post('/app/verification/work-email', ['target' => $item->ulid, 'email' => $email]);
    };
    $this->decide = fn (AffiliationDomain $d, string $action, array $data = [], ?User $by = null) => $this->actingAs($by ?? staff('organization_admin'))->post("/admin/organizations/email-domains/{$d->ulid}/{$action}", $data);
});

it('finds the registered part of a host', function (string $host, ?string $registrable) {
    expect((new PublicSuffixList)->registrable($host))->toBe($registrable);
})->with([
    ['chem.example.ac.uk', 'example.ac.uk'], ['example.edu', 'example.edu'], ['ac.uk', null], ['uk', null],
    ['www.city.kawasaki.jp', 'city.kawasaki.jp'], ['a.b.ck', 'a.b.ck'], ['www.ck', 'www.ck'], // wildcard and exception rules
    ['herzen.spb.ru', 'herzen.spb.ru'], ['rub.de', null], ['a.xn--55qx5d.cn', 'a.xn--55qx5d.cn'],
]);

it('knows which addresses can never count', function (string $accepted, string $domain, bool $counts) {
    expect(app(EmailDomainRules::class)->covers($accepted, $domain))->toBe($counts);
})->with([
    ['example.edu', 'example.edu', true], ['example.edu', 'chem.example.edu', true], ['example.edu', 'notexample.edu', false],
    ['example.edu', 'alumni.example.edu', false], ['example.edu', 'mail.alum.example.edu', false], ['example.edu', 'alumnos.example.edu', true],
    ['gov.uk', 'anything.gov.uk', false], ['gov.uk', 'gov.uk', false], ['uni.github.io', 'uni.github.io', false], ['uni.wixsite.com', 'uni.wixsite.com', false],
    ['rub.de', 'rub.de', true], ['rub.de', 'someone.rub.de', false], ['herzen.spb.ru', 'herzen.spb.ru', true],
]);

it('confirms a work e-mail at an institution that has not joined, and gives no control of its page', function () {
    $page = ($this->page)(['test-uni.ac.uk']);
    ($this->send)($page, 'ada@physics.test-uni.ac.uk')->assertSessionHasNoErrors();
    $claim = VerificationClaim::query()->sole();
    $code = null;
    Notification::assertSentTo(new AnonymousNotifiable, PlatformNotice::class, function (PlatformNotice $n) use (&$code) {
        return preg_match('/\b(\d{6})\b/', $n->lines()[0], $m) === 1 && ($code = $m[1]) !== null;
    });
    $this->post("/app/verification/claims/{$claim->ulid}/code", ['code' => $code])->assertSessionHasNoErrors();

    expect($claim->fresh()->status->value)->toBe('approved')
        ->and($page->fresh()->verification_status)->toBe('unverified')
        ->and($page->fresh()->isClaimed())->toBeFalse()
        ->and($page->fresh()->roleOf($this->member))->toBeNull();
    $this->get('/profile/'.profileOf($this->member)->username)->assertSee('Email at physics.test-uni.ac.uk confirmed');
});

it('refuses alumni, free and unrelated addresses without asking staff', function (string $email) {
    ($this->send)(($this->page)(['test-uni.ac.uk']), $email)->assertSessionHasErrors('email');
    expect(AffiliationDomain::query()->count())->toBe(0)->and(VerificationClaim::query()->count())->toBe(0);
})->with(['ada@alumni.test-uni.ac.uk', 'ada@gmail.com', 'ada@other.ac.uk', 'ada@ac.uk', 'ada@test-uni.blogspot.com']);

it('asks staff once about a website domain, then works for everyone there', function () {
    $page = ($this->page)([]);
    $second = member();
    ($this->send)($page, 'ada@test-uni.ac.uk')->assertSessionHasNoErrors()->assertRedirect('/app/profile/verification');
    ($this->send)($page, 'bob@test-uni.ac.uk', $second)->assertSessionHasNoErrors();

    $row = AffiliationDomain::query()->sole();
    expect($row->domain)->toBe('test-uni.ac.uk')->and($row->requesters()->count())->toBe(2)
        ->and(VerificationClaim::query()->count())->toBe(0)
        ->and(json_encode(DB::table('organization_affiliation_domains')->get()))->not->toContain('ada');
    Notification::assertNotSentTo(new AnonymousNotifiable, PlatformNotice::class);

    $this->actingAs(staff('organization_admin'))->get('/admin/organizations/email-domains')
        ->assertInertia(fn ($p) => $p->component('Admin/Organizations/EmailDomains')->where('pending.data.0.waiting', 2)->where('pending.data.0.options', ['test-uni.ac.uk']));
    ($this->decide)($row, 'approve', ['domain' => 'evil.example'])->assertSessionHasErrors('domain');
    ($this->decide)($row, 'approve', ['domain' => 'test-uni.ac.uk'])->assertSessionHasNoErrors();
    ($this->decide)($row, 'decline')->assertSessionHasErrors('domain');

    Notification::assertSentTo([$this->member, $second], PlatformNotice::class);
    expect($row->requesters()->count())->toBe(0);
    ($this->send)($page, 'eve@lab.test-uni.ac.uk', member())->assertSessionHasNoErrors();
    expect(VerificationClaim::query()->count())->toBe(1);

    ($this->decide)($row->fresh(), 'withdraw')->assertSessionHasNoErrors();
    ($this->send)($page, 'new@test-uni.ac.uk', member())->assertSessionHasErrors('email'); // staff are not asked again
});

it('can approve only the host of an institution under a larger one', function () {
    $page = ($this->page)([], 'https://law.big-uni.edu');
    ($this->send)($page, 'ada@law.big-uni.edu')->assertSessionHasNoErrors();
    ($this->decide)(AffiliationDomain::query()->sole(), 'approve', ['domain' => 'law.big-uni.edu'])->assertSessionHasNoErrors();

    ($this->send)($page, 'ada@law.big-uni.edu')->assertSessionHasNoErrors();
    ($this->send)($page, 'eve@chem.big-uni.edu', member())->assertSessionHasErrors('email');
    expect(VerificationClaim::query()->count())->toBe(1);
});

it('keeps staff with an interest and ordinary members away from the decision', function () {
    $staff = staff('organization_admin');
    ($this->send)(($this->page)([]), 'me@test-uni.ac.uk', $staff)->assertSessionHasNoErrors();
    $row = AffiliationDomain::query()->sole();

    ($this->decide)($row, 'approve', ['domain' => 'test-uni.ac.uk'], $staff)->assertSessionHasErrors('domain');
    ($this->decide)($row, 'approve', ['domain' => 'test-uni.ac.uk'], $this->member)->assertNotFound();
    expect($row->fresh()->status)->toBe('pending');
});

it('moves approved domains when two pages are merged', function () {
    [$keep, $duplicate] = [organization(), organization()];
    AffiliationDomain::query()->create(['organization_id' => $duplicate->id, 'domain' => 'moved.edu', 'status' => 'approved']);
    $this->actingAs(staff('organization_admin'))->post("/admin/organizations/{$duplicate->ulid}/merge", ['into' => $keep->ulid, 'confirmed' => true])->assertSessionHasNoErrors();

    ($this->send)($keep, 'ada@moved.edu')->assertSessionHasNoErrors();
});
