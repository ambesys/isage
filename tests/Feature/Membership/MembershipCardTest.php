<?php

use Illuminate\Support\Facades\Mail;
use Modules\Membership\Enums\MembershipStatus;
use Modules\Membership\Services\MembershipCard;
use Modules\Profiles\Models\OrganizationAffiliation;
use Modules\Shared\Contracts\MemberCardDetails;
use Modules\Verification\Enums\ClaimType;
use Modules\Verification\Models\VerificationClaim;

beforeEach(function () {
    Mail::fake();
    Storage::fake('local');
    Storage::fake('public');
    $this->user = issuedMember(['name' => 'Prof. Dr. Mia Member']);
    $this->membership = membershipOf($this->user);

    // The page as text, without the PDF engine's encoding.
    $this->html = function (string $format = 'card', bool $photo = false): string {
        $seen = '';
        View::composer('membership::card.pdf', function ($view) use (&$seen) {
            $data = $view->getData();
            $seen = $view->getFactory()->getFinder()->find('membership::card.pdf');
            $seen = Blade::render(file_get_contents($seen), $data);
        });
        app(MembershipCard::class)->render($this->membership->fresh(), $format, $photo);

        return str_replace('<br>', ' ', $seen); // long lines are broken by the card itself
    };
    $this->confirmed = function (string $name): VerificationClaim {
        $rep = member(['name' => 'Rina Registrar']);
        $org = organization(['official_name' => $name], $rep);
        $affiliation = tap((new OrganizationAffiliation)->forceFill(['user_id' => $this->user->id, 'organization_id' => $org->id, 'position_title' => 'Lecturer', 'is_current' => true]))->save();
        $this->actingAs($this->user)->post('/app/verification/organization-confirmation', ['target' => $affiliation->ulid])->assertSessionHasNoErrors();
        $claim = VerificationClaim::query()->latest('id')->first();
        $this->actingAs($rep)->post("/app/org/{$org->ulid}/affiliations/{$claim->ulid}/confirm", ['shown_as' => 'name'])->assertSessionHasNoErrors();

        return $claim->fresh();
    };
});

it('opens the card with a front and a back, or on one A4 page, and never stores it', function (string $format, int $pages) {
    $before = Storage::disk('local')->allFiles();
    $response = $this->actingAs($this->user)->get("/app/membership/card/{$format}")->assertOk()->assertHeader('Content-Type', 'application/pdf');

    expect($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and($response->headers->get('Content-Disposition'))->toStartWith('inline')
        ->and(preg_match_all('/\/Type \/Page\b(?!s)/', $response->getContent()))->toBe($pages)
        ->and(Storage::disk('local')->allFiles())->toBe($before);
})->with([['card', 2], ['a4', 1]]);

it('needs no extra page for very long names', function (string $format, int $pages) {
    $this->user->update(['name' => str_repeat('Maximiliana Bartholomea ', 7)]);
    foreach (range(1, 4) as $n) {
        ($this->confirmed)(str_repeat('National University of Advanced Studies ', 4).$n);
    }

    expect(preg_match_all('/\/Type \/Page\b(?!s)/', app(MembershipCard::class)->render($this->membership->fresh(), $format, false)))->toBe($pages);
})->with([['card', 2], ['a4', 1]]);

it('prints the plain name, the member ID and the required small print, and never calls itself an ID card', function () {
    $html = ($this->html)('a4');

    expect($html)->toContain('Mia Member')->not->toContain('Prof.')
        ->toContain($this->membership->displayId())->toContain('does not verify legal identity.')
        ->toContain('It is not proof of identity')
        ->not->toMatch('/\b(ID card|identity card|identification|official)\b/i')
        ->not->toContain('Photo provided by the member');
});

it('shows the profile photo, the initials without one, and lets the member leave the photo out', function () {
    $this->actingAs($this->user)->get('/app/membership')->assertInertia(fn ($p) => $p->where('hasPhoto', false)->where('membership.has_card', true));
    expect(($this->html)('card', true))->not->toContain('image/jpeg')->toContain('<div class="letters display">MM</div>');

    $this->post('/app/profile/photo', ['photo' => fakePng('me.png', 300, 200)])->assertSessionHasNoErrors();
    $this->get('/app/membership')->assertInertia(fn ($p) => $p->where('hasPhoto', true));

    expect(($this->html)())->not->toContain('image/jpeg')
        ->and(($this->html)('card', true))->toContain('data:image/jpeg')->toContain('Photo provided by the member.');
    expect($this->get('/app/membership/card/card')->assertOk()->getContent())->toContain('/Subtype /Image')
        ->and($this->get('/app/membership/card/card?photo=0')->assertOk()->getContent())->not->toContain('/Width 480');
    expect(array_slice(getimagesizefromstring(app(MemberCardDetails::class)->photo($this->user->id)), 0, 2))->toBe([480, 480]);
});

it('shows only affiliations that are confirmed, current and still valid', function () {
    (new OrganizationAffiliation)->forceFill(['user_id' => $this->user->id, 'organization_name_text' => 'Unchecked College', 'position_title' => 'Dean', 'is_current' => true])->save();
    $claim = ($this->confirmed)('Example University');

    expect(($this->html)())->toContain('Affiliation: Example University')->toContain('Confirmed by the organization · '.$claim->approved_at->format('M Y'))->not->toContain('Affiliation confirmed')->not->toContain('Unchecked College')->not->toContain('Lecturer');

    $claim->forceFill(['expires_at' => now()->subDay()])->save();
    expect(($this->html)())->not->toContain('Example University');

    $claim->forceFill(['expires_at' => null])->save();
    $claim->claimable->update(['is_current' => false]);
    expect(($this->html)())->not->toContain('Example University');
});

it('gives the front as a picture for a phone', function () {
    $this->actingAs($this->user)->post('/app/profile/photo', ['photo' => fakePng('me.png', 300, 200)])->assertSessionHasNoErrors();
    ($this->confirmed)('Example University');
    $response = $this->actingAs($this->user)->get('/app/membership/card/phone')->assertOk()->assertHeader('Content-Type', 'image/png');
    $size = getimagesizefromstring($response->getContent());

    expect([$size[0], $size[1], $size['mime']])->toBe([1712, 1080, 'image/png'])
        ->and($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and($response->headers->get('Content-Disposition'))->toContain('.png');
});

it('is marked as not valid everywhere except in production', function () {
    $draw = fn () => app(MembershipCard::class)->render($this->membership->fresh(), 'phone', false);
    $marked = $draw();
    expect(substr_count(($this->html)(), 'STAGING · NOT VALID'))->toBe(2)->and(substr_count(($this->html)('a4'), 'STAGING · NOT VALID'))->toBe(2);

    app()->detectEnvironment(fn () => 'production');
    expect(($this->html)())->not->toContain('NOT VALID')->and($draw())->not->toBe($marked);
});

it('prints nothing smaller than 6 pt', function () {
    settings()->set(['brand.formal_name' => 'International Society of Academics for Global Engagement', 'contact.public_email' => 'contact@example.org']);
    foreach (range(1, 3) as $n) {
        ($this->confirmed)("Sample Institute for Advanced Interdisciplinary Studies in the Humanities, Social Sciences and Public Policy {$n}");
    }
    $html = ($this->html)();
    preg_match_all('/font-size: ([\d.]+)pt/', $html, $sizes);

    expect(min(array_diff(array_map(floatval(...), $sizes[1]), [1.0])))->toBeGreaterThanOrEqual(6.0) // 1 pt is the empty page break
        ->and($html)->toContain('International Society of Academics for Global Engagement</div>')->toContain('/verify · contact@example.org</div>');
});

it('counts affiliations whose letters the fonts do not have, instead of printing empty boxes', function () {
    ($this->confirmed)('東京大学');

    expect(($this->html)())->not->toContain('東京大学')->toContain('+1 more not listed here');
});

it('lists three affiliations on the back and counts the others', function () {
    foreach (range(1, 5) as $n) {
        ($this->confirmed)("Example University {$n}");
    }
    $html = ($this->html)();

    expect(substr_count($html, 'Confirmed by the organization'))->toBe(3)->and($html)->toContain('+2 more not listed here');
});

it('never presents a work e-mail as a confirmed affiliation', function () {
    ($this->confirmed)('Example University')->forceFill(['claim_type' => ClaimType::EmailDomain, 'method' => 'work_email'])->save();

    expect(($this->html)())->toContain('Work e-mail: Example University')->toContain('Work e-mail confirmed · ')
        ->not->toContain('Affiliation: ')->not->toContain('Confirmed by the organization');

    ($this->confirmed)('Second College');
    expect(($this->html)())->toContain('Affiliation: Second College')->not->toContain('Work e-mail: ');
});

it('is not available while the membership is not active', function (MembershipStatus $status) {
    $this->membership->forceFill(['status' => $status])->save();

    $this->actingAs($this->user)->get('/app/membership/card/card')->assertNotFound();
    $this->get('/app/membership')->assertInertia(fn ($p) => $p->where('membership.has_card', false));
})->with([[MembershipStatus::Suspended], [MembershipStatus::Revoked], [MembershipStatus::Closed]]);

it('is only for the member', function () {
    $this->get('/app/membership/card/card')->assertRedirect('/login');
    $this->actingAs(member())->get('/app/membership/card/card')->assertNotFound();
    $this->actingAs($this->user)->get('/app/membership/card/poster')->assertNotFound();
});
