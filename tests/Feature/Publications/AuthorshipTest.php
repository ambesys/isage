<?php

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Modules\Identity\Models\User;
use Modules\Notifications\Notifications\PlatformNotice;
use Modules\Profiles\Contracts\ClaimBadges;
use Modules\Publications\Models\Publication;
use Modules\Publications\Models\PublicationClaim;
use Modules\Publications\Models\PublicationReport;
use Modules\Publications\Services\PublicationsPersonalData;
use Modules\Verification\Enums\ClaimStatus;
use Modules\Verification\Models\VerificationClaim;
use Modules\Verification\Models\VerificationRequest;

const AUTHORSHIP_REASON = 'My page at the institution lists this publication: https://example.edu/ada';

beforeEach(function () {
    Http::preventStrayRequests();
    Http::fake(['api.crossref.org/*' => Http::response(['message' => [
        'DOI' => '10.5555/auth.1', 'type' => 'journal-article', 'title' => ['A shared work'], 'container-title' => ['Journal of Testing'], 'issued' => ['date-parts' => [[2024]]],
        'author' => [['given' => 'Ada', 'family' => 'Example', 'ORCID' => 'http://orcid.org/0000-0002-1825-0097'], ['given' => 'Ben', 'family' => 'Sample']],
    ]])]);
    $this->officer = staff('verification_officer');
    $this->moderator = staff('content_moderator');

    $this->list = function (User $user, int $author = 0): PublicationClaim {
        profileOf($user)->update(['visibility' => 'public']);
        $this->actingAs($user)->post('/app/publications', ['doi' => '10.5555/auth.1', 'author' => $author, 'author_name' => ['Ada Example', 'Ben Sample'][$author]])->assertSessionHasNoErrors();

        return PublicationClaim::query()->where('user_id', $user->id)->sole();
    };
    $this->ask = function (PublicationClaim $claim, array $data = []): VerificationRequest {
        $this->actingAs($claim->user)->post('/app/verification', $data + ['claim_type' => 'authorship', 'target' => $claim->ulid, 'statement' => AUTHORSHIP_REASON])->assertSessionHasNoErrors();

        return VerificationRequest::query()->latest('id')->firstOrFail();
    };
    $this->approve = fn (VerificationRequest $request, ?User $by = null) => $this->actingAs($by ?? $this->officer)->post("/admin/verification/{$request->ulid}/approve", ['scope_note' => 'Author of this publication']);
    $this->confirmed = function (User $user): PublicationClaim {
        $claim = ($this->list)($user);
        ($this->approve)(($this->ask)($claim))->assertSessionHasNoErrors();

        return $claim->refresh();
    };
    $this->page = fn (?User $viewer = null) => ($viewer ? $this->actingAs($viewer) : tap($this, fn () => auth()->logout()))->get(Publication::query()->sole()->publicUrl());
    $this->report = fn (User $by, array $data) => $this->actingAs($by)->post('/app/publications/'.Publication::query()->sole()->short_id.'/report', $data + ['message' => 'I know both people and this is wrong.']);
});

it('confirms authorship only when staff approve it', function () {
    $claim = ($this->list)($member = member());
    $request = ($this->ask)($claim);
    expect($claim->refresh()->status)->toBe('self_reported');

    $this->actingAs($this->officer)->get("/admin/verification/{$request->ulid}")->assertInertia(fn (AssertableInertia $p) => $p
        ->where('claims.0.authorship.listed_as', 'Ada Example')->where('claims.0.authorship.publisher_orcid', '0000-0002-1825-0097')->where('claims.0.authorship.member_orcid', null));

    ($this->approve)($request)->assertSessionHasNoErrors();
    expect($claim->refresh()->status)->toBe('confirmed')->and(app(ClaimBadges::class)->summary($member->id))->toBe('Authorship confirmed');
    ($this->page)()->assertOk()->assertSee('Authorship reviewed by')->assertDontSee('<span class="mark">Self-reported</span>', false);
    $this->get(profileOf($member)->publicUrl())->assertSee('Authorship reviewed by');
});

it('needs an explanation or a document', function () {
    $claim = ($this->list)(member());
    $this->post('/app/verification', ['claim_type' => 'authorship', 'target' => $claim->ulid, 'statement' => 'It is me'])->assertSessionHasErrors('statement');
    expect(($this->ask)($claim, ['statement' => '', 'files' => [fakePdf()]])->claims()->count())->toBe(1);
});

it('cannot ask about a publication on somebody else\'s profile', function () {
    $claim = ($this->list)(member());
    $this->actingAs(member())->post('/app/verification', ['claim_type' => 'authorship', 'target' => $claim->ulid, 'statement' => AUTHORSHIP_REASON])->assertNotFound();
});

it('hides others who chose the same author, but not co-authors', function () {
    [$ada, $other, $ben] = [member(), member(), member()];
    $second = ($this->list)($other);
    $coAuthor = ($this->list)($ben, 1);
    $claim = ($this->confirmed)($ada);

    expect($claim->status)->toBe('confirmed')->and($second->refresh()->status)->toBe('disputed')->and($coAuthor->refresh()->status)->toBe('self_reported')
        ->and($other->notifications()->where('data->title', 'A publication on your profile is hidden')->exists())->toBeTrue();
    ($this->page)()->assertSee(profileOf($ada)->display_name)->assertSee(profileOf($ben)->display_name)->assertDontSee(profileOf($other)->publicUrl());
    $this->get(profileOf($other)->publicUrl())->assertDontSee('A shared work');

    // Somebody who comes later starts hidden and learns why.
    expect(($this->list)(member())->status)->toBe('disputed');
});

it('never confirms two members as one author', function () {
    $claim = ($this->confirmed)(member());
    $second = ($this->list)(member());
    $request = ($this->ask)($second);

    ($this->approve)($request)->assertSessionHasErrors('request');
    expect($second->refresh()->status)->toBe('disputed')->and($request->refresh()->status->isOpen())->toBeTrue()
        ->and(fn () => DB::table('publication_claims')->where('id', $second->id)->update(['confirmed_author_id' => $claim->publication_author_id]))->toThrow(UniqueConstraintViolationException::class);
});

it('lets staff correct a wrong confirmation', function () {
    $wrong = ($this->confirmed)(member());
    $right = ($this->list)(member());
    $request = ($this->ask)($right);
    $bystander = ($this->list)(member());
    $verification = VerificationClaim::query()->where('claimable_id', $wrong->id)->sole();

    $this->actingAs($this->officer)->post("/admin/verification/claims/{$verification->ulid}/revoke", ['reason_code' => 'complaint_upheld'])->assertSessionHasNoErrors();
    expect($wrong->refresh()->status)->toBe('rejected')->and($right->refresh()->status)->toBe('self_reported')->and($bystander->refresh()->status)->toBe('self_reported');

    ($this->approve)($request)->assertSessionHasNoErrors();
    expect($right->refresh()->status)->toBe('confirmed')->and($bystander->refresh()->status)->toBe('disputed')->and($wrong->refresh()->status)->toBe('rejected');
});

it('goes back to self-reported when a confirmation expires', function () {
    $claim = ($this->confirmed)(member());
    VerificationClaim::query()->update(['expires_at' => now()->subDay()]);
    $this->artisan('verification:maintain')->assertSuccessful();
    expect($claim->refresh()->status)->toBe('self_reported')->and($claim->confirmed_author_id)->toBeNull();
});

it('closes the check when the member removes the publication', function () {
    $open = ($this->ask)($first = ($this->list)(member()));
    $this->actingAs($first->user)->delete("/app/publications/{$first->ulid}")->assertSessionHasNoErrors();
    expect($open->refresh()->status->value)->toBe('withdrawn');

    $claim = ($this->confirmed)($member = member());
    $other = ($this->list)(member());
    $this->actingAs($member)->delete("/app/publications/{$claim->ulid}")->assertSessionHasNoErrors();
    expect($other->refresh()->status)->toBe('self_reported')
        ->and(VerificationClaim::query()->latest('id')->value('status'))->toBe(ClaimStatus::Withdrawn)
        ->and(app(ClaimBadges::class)->summary($member->id))->toBe('Registered member');
});

it('frees the author when a confirmed member deletes their account', function () {
    $claim = ($this->confirmed)(member());
    $other = ($this->list)(member());
    app(PublicationsPersonalData::class)->anonymise($claim->user_id);
    expect($other->refresh()->status)->toBe('self_reported');
});

it('keeps staff out of decisions about publications they list', function () {
    $request = ($this->ask)(($this->list)(member()));
    ($this->list)($this->officer, 1);
    ($this->approve)($request)->assertSessionHasErrors('request');
});

it('is indexed only with a confirmed author and everyone\'s permission', function () {
    // null leaves the decision to the site, which allows indexing only in production.
    [$ada, $ben] = [member(), member()];
    ($this->confirmed)($ada);
    ($this->page)()->assertViewHas('robots', 'noindex,follow');

    $ada->preferences->update(['indexing_opt_in' => true]);
    ($this->page)()->assertViewHas('robots', null);

    ($this->list)($ben, 1);
    ($this->page)()->assertViewHas('robots', 'noindex,follow');
});

it('sends reports to staff and tells the member the result', function () {
    Notification::fake();
    $claim = ($this->list)($reported = member());
    ($this->report)($reporter = member(), ['kind' => 'not_author', 'member' => $claim->ulid])->assertSessionHasNoErrors();
    ($this->report)($reporter, ['kind' => 'not_author', 'member' => $claim->ulid])->assertSessionHasErrors('message');
    ($this->report)($reported, ['kind' => 'not_author', 'member' => $claim->ulid])->assertSessionHasErrors('member');
    $report = PublicationReport::query()->sole();

    $this->actingAs($this->moderator)->get('/admin/publications')->assertInertia(fn (AssertableInertia $p) => $p->component('Admin/Publications/Reports')->where('reports.data.0.member.listed_as', 'Ada Example'));
    $this->post("/admin/publications/reports/{$report->ulid}/hide", ['note' => ''])->assertSessionHasErrors('note');
    $this->post("/admin/publications/reports/{$report->ulid}/hide", ['note' => 'The author is another person.'])->assertSessionHasNoErrors();

    expect($claim->refresh()->status)->toBe('rejected')->and($report->refresh()->status)->toBe('resolved');
    Notification::assertSentTo($reporter, PlatformNotice::class);
    Notification::assertSentTo($reported, PlatformNotice::class, fn (PlatformNotice $n) => ! str_contains(implode(' ', $n->lines()), $reporter->name));
    ($this->page)()->assertNotFound();

    // It cannot be removed and added again to get around the decision, but a check is possible.
    $this->actingAs($reported)->delete("/app/publications/{$claim->ulid}")->assertSessionHasErrors('claim');
    ($this->approve)(($this->ask)($claim))->assertSessionHasNoErrors();
    expect($claim->refresh()->status)->toBe('confirmed')->and($claim->note)->toBeNull();
});

it('does not let a report undo a confirmation', function () {
    $claim = ($this->confirmed)(member());
    ($this->report)(member(), ['kind' => 'not_author', 'member' => $claim->ulid]);
    $this->actingAs($this->moderator)->post('/admin/publications/reports/'.PublicationReport::query()->value('ulid').'/hide', ['note' => 'Not the author.'])->assertSessionHasErrors('report');
    expect($claim->refresh()->status)->toBe('confirmed');
});

it('updates wrong details from the registry', function () {
    ($this->list)(member());
    ($this->report)(member(), ['kind' => 'details'])->assertSessionHasNoErrors();
    Publication::query()->update(['title' => 'Old title']);
    $this->actingAs($this->moderator)->post('/admin/publications/reports/'.PublicationReport::query()->value('ulid').'/refresh')->assertSessionHasNoErrors();
    expect(Publication::query()->sole()->title)->toBe('A shared work')->and(PublicationReport::query()->value('status'))->toBe('resolved');
});

it('takes reports only from people who can see the page, and only staff decide', function () {
    $claim = ($this->list)($owner = member());
    profileOf($owner)->update(['visibility' => 'private']);
    ($this->report)(member(), ['kind' => 'details'])->assertNotFound();

    profileOf($owner)->update(['visibility' => 'public']);
    ($this->report)($this->moderator, ['kind' => 'details'])->assertSessionHasNoErrors();
    $url = '/admin/publications/reports/'.PublicationReport::query()->value('ulid').'/dismiss';
    $this->actingAs($this->moderator)->post($url, ['note' => 'Nothing wrong here'])->assertSessionHasErrors('report');
    $this->actingAs($owner)->post($url, ['note' => 'Nothing wrong here'])->assertNotFound();
});
