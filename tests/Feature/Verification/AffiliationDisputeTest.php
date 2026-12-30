<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Modules\Notifications\Notifications\PlatformNotice;
use Modules\Organizations\Enums\OrgRole;
use Modules\Profiles\Models\OrganizationAffiliation;
use Modules\Verification\Enums\ClaimStatus;
use Modules\Verification\Models\VerificationClaim;
use Modules\Verification\Models\VerificationEvent;
use Modules\Verification\Services\ConflictOfInterest;

beforeEach(function () {
    Notification::fake();
    $this->rep = member(['name' => 'Rina Registrar']);
    $this->org = organization(['official_name' => 'Example University'], $this->rep);
    $this->user = member(['name' => 'Mia Member']);
    $affiliation = tap((new OrganizationAffiliation)->forceFill(['user_id' => $this->user->id, 'organization_id' => $this->org->id, 'position_title' => 'Lecturer', 'is_current' => true]))->save();
    $this->actingAs($this->user)->post('/app/verification/organization-confirmation', ['target' => $affiliation->ulid])->assertSessionHasNoErrors();
    $this->claim = VerificationClaim::query()->sole();
    $this->page = "/app/verification/{$this->claim->request->ulid}";
    $this->decide = fn (string $how, ?string $shownAs = 'name') => $this->actingAs($this->rep)->post("/app/org/{$this->org->ulid}/affiliations/{$this->claim->ulid}/{$how}", ['shown_as' => $shownAs])->assertSessionHasNoErrors();
    $this->dispute = fn () => $this->actingAs($this->user)->post("{$this->page}/evidence", ['note' => 'I have worked here since 2020.'])->assertSessionHasNoErrors();
});

function noticesTo($user, string $title): int
{
    return Notification::sent($user, PlatformNotice::class, fn ($n) => $n->toArray($user)['title'] === $title)->count();
}

it('shows the member who decided, and nobody else', function (string $how, bool $confirmed) {
    ($this->decide)($how);

    $this->actingAs($this->user)->get(str_replace('/app/', '/app/profile/', $this->page))->assertInertia(fn ($p) => $p
        ->where('claims.0.organization_decision.by', 'Rina Registrar')->where('claims.0.organization_decision.confirmed', $confirmed)
        ->where('claims.0.can_dispute', ! $confirmed));
    $this->get('/profile/'.profileOf($this->user)->username)->assertOk()->assertDontSee('Rina Registrar');
    expect(DB::table('audit_logs')->where('action', $confirmed ? 'verification.auto_approved' : 'verification.representative_declined')->where('actor_user_id', $this->rep->id)->count())->toBe(1);
})->with([['confirm', true], ['decline', false]]);

it('shows only the role if the representative prefers that, while staff and the audit log keep the name', function (string $how, ?string $choice) {
    ($this->decide)($how, $choice);

    $this->actingAs($this->user)->get(str_replace('/app/', '/app/profile/', $this->page))->assertDontSee('Rina Registrar')
        ->assertInertia(fn ($p) => $p->where('claims.0.organization_decision.by', 'an organization administrator'));
    Notification::assertSentTo($this->user, PlatformNotice::class, fn ($n) => ! str_contains(json_encode($n->toArray($this->user)), 'Rina'));
    expect(DB::table('audit_logs')->whereIn('action', ['verification.auto_approved', 'verification.representative_declined'])->value('actor_user_id'))->toBe($this->rep->id);
    $this->actingAs(staff('super_admin'))->get('/admin/audit?action=verification.')->assertInertia(fn ($p) => $p->where('entries.data.0.actor_name', 'Rina Registrar'));

    if ($how === 'decline') {
        ($this->dispute)();
        $this->actingAs(staff('super_admin'))->get("/admin/verification/{$this->claim->request->ulid}")
            ->assertInertia(fn ($p) => $p->where('claims.0.dispute.by', 'Rina Registrar')->where('claims.0.dispute.name_hidden', true));
    }
})->with([['confirm', 'role'], ['decline', 'role'], 'no choice sent' => ['decline', null]]);

it('remembers the choice and accepts nothing else', function () {
    $page = "/app/org/{$this->org->ulid}/affiliations";
    $this->actingAs($this->rep)->get($page)->assertInertia(fn ($p) => $p->where('shown_as', 'name')->where('my_name', 'Rina Registrar'));
    $this->post("{$page}/{$this->claim->ulid}/confirm", ['shown_as' => 'Somebody Else'])->assertSessionHasErrors('shown_as');
    expect($this->claim->fresh()->status)->toBe(ClaimStatus::Pending);

    ($this->decide)('confirm', 'role');
    $this->get($page)->assertInertia(fn ($p) => $p->where('shown_as', 'role'));
});

it('gives no name for decisions made before representatives were told, or after they left', function () {
    ($this->decide)('decline');
    $event = VerificationEvent::query()->where('event', 'organization_declined');

    DB::table('users')->where('id', $this->rep->id)->update(['status' => 'anonymized']);
    $this->actingAs($this->user)->get(str_replace('/app/', '/app/profile/', $this->page))->assertInertia(fn ($p) => $p->where('claims.0.organization_decision.by', 'a representative'));

    DB::table('users')->where('id', $this->rep->id)->update(['status' => 'active']);
    $event->toBase()->update(['meta' => null]);
    $this->get(str_replace('/app/', '/app/profile/', $this->page))->assertInertia(fn ($p) => $p->where('claims.0.organization_decision.by', 'a representative')->where('claims.0.can_dispute', true));
});

it('sends a dispute to staff and tells the organization, without what the member wrote', function () {
    ($this->decide)('decline');
    ($this->dispute)();

    expect($this->claim->fresh()->status)->toBe(ClaimStatus::Pending)->and($this->claim->fresh()->isDisputed())->toBeTrue()
        ->and(noticesTo($this->rep, 'A member disputes a declined affiliation'))->toBe(1);
    Notification::assertSentTo($this->rep, PlatformNotice::class, fn ($n) => ! str_contains(json_encode($n->toArray($this->rep)), 'since 2020'));

    // It is with staff now: the organization can no longer decide it, and a second note is not a second dispute.
    $this->actingAs($this->rep)->post("/app/org/{$this->org->ulid}/affiliations/{$this->claim->ulid}/confirm")->assertNotFound();
    ($this->dispute)();
    expect(noticesTo($this->rep, 'A member disputes a declined affiliation'))->toBe(1);

    $staff = staff('super_admin');
    $this->actingAs($staff)->get('/admin/verification')->assertInertia(fn ($p) => $p->where('members.data.0.requests.0.disputed', true));
    $this->get("/admin/verification/{$this->claim->request->ulid}")->assertInertia(fn ($p) => $p->where('claims.0.dispute.by', 'Rina Registrar'));
});

it('tells both sides what staff decided', function (string $action, array $data, ClaimStatus $status, string $title) {
    ($this->decide)('decline');
    ($this->dispute)();
    $this->actingAs(staff('super_admin'))->post("/admin/verification/{$this->claim->request->ulid}/{$action}", $data)->assertSessionHasNoErrors();

    expect($this->claim->fresh()->status)->toBe($status)
        ->and(noticesTo($this->user, $title))->toBe(1)
        ->and(noticesTo($this->rep, 'Dispute decided'))->toBe(1);
})->with([
    'approved' => ['approve', ['scope_note' => 'Appointment letter checked.'], ClaimStatus::Approved, 'Verification approved'],
    'rejected' => ['reject', ['reason_code' => 'insufficient_evidence'], ClaimStatus::Rejected, 'Verification not approved'],
]);

it('says nothing to the organization when there was no dispute', function () {
    $this->actingAs(staff('super_admin'))->post("/admin/verification/{$this->claim->request->ulid}/approve", ['scope_note' => 'Checked on the staff page.'])->assertSessionHasNoErrors();
    expect(noticesTo($this->rep, 'Dispute decided'))->toBe(0);
});

it('does not let the person who declined also decide the dispute as staff', function () {
    $this->rep->assignRole('super_admin');
    ($this->decide)('decline');
    ($this->dispute)();
    $this->org->representatives()->where('user_id', $this->rep->id)->delete(); // no longer a representative
    $this->org->representatives()->create(['user_id' => member()->id, 'role' => OrgRole::Owner->value, 'granted_via' => 'admin']);

    $this->actingAs(staff('super_admin')); // another person may
    $this->get("/admin/verification/{$this->claim->request->ulid}")->assertInertia(fn ($p) => $p->where('conflict', null));
    expect(app(ConflictOfInterest::class)->reason($this->rep, $this->claim->request->fresh()))
        ->toBe('You decided this request for the organization, so you cannot review it.');
});
