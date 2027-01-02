<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Modules\Notifications\Notifications\PlatformNotice;
use Modules\Organizations\Enums\OrgRole;
use Modules\Profiles\Models\AcademicQualification;
use Modules\Profiles\Models\OrganizationAffiliation;
use Modules\Verification\Enums\ClaimStatus;
use Modules\Verification\Models\VerificationClaim;
use Modules\Verification\Models\VerificationEvent;
use Modules\Verification\Models\VerificationEvidence;
use Modules\Verification\Models\VerificationRequest;

function degreeOf($user): AcademicQualification
{
    return tap((new AcademicQualification)->forceFill(['user_id' => $user->id, 'degree_level' => 'doctorate', 'degree_name' => 'PhD in Chemistry', 'institution_name_text' => 'University of Testing', 'end_year' => 2019]))->save();
}

function affiliationOf($user, $org = null): OrganizationAffiliation
{
    return tap((new OrganizationAffiliation)->forceFill(['user_id' => $user->id, 'organization_id' => $org?->id, 'organization_name_text' => $org ? null : 'Some Institute', 'position_title' => 'Assistant Professor', 'is_current' => true]))->save();
}

function submitDegree($test, $user, ?AcademicQualification $degree = null, ?array $files = null): VerificationRequest
{
    $degree ??= degreeOf($user);
    $test->actingAs($user)->post('/app/verification', [
        'claim_type' => 'degree', 'target' => $degree->ulid, 'statement' => 'Scan of my diploma.', 'files' => $files ?? [fakePdf()],
    ])->assertSessionHasNoErrors();

    return VerificationRequest::query()->latest('id')->firstOrFail();
}

beforeEach(function () {
    $this->officer = staff('verification_officer');
});

it('stores evidence encrypted on the private disk and never in plain text', function () {
    Notification::fake();
    $user = member();
    $request = submitDegree($this, $user, null, [fakePdf('SECRET-DIPLOMA-CONTENT')]);

    $evidence = VerificationEvidence::query()->sole();
    $raw = Storage::disk('private_documents')->get($evidence->file_path);

    expect($raw)->not->toContain('SECRET-DIPLOMA-CONTENT')
        ->and(Crypt::decryptString($raw))->toContain('SECRET-DIPLOMA-CONTENT')
        ->and($evidence->sha256)->toBe(hash('sha256', Crypt::decryptString($raw)))
        ->and(DB::table('verification_evidence')->value('original_name_enc'))->not->toContain('letter.pdf')
        ->and($evidence->original_name_enc)->toBe('letter.pdf')
        ->and($request->claims()->sole()->status)->toBe(ClaimStatus::Pending);

    Notification::assertSentTo($user, PlatformNotice::class, fn ($n) => $n->title() === 'Verification request received');
});

it('refuses dangerous or invalid uploads', function (UploadedFile $file) {
    $user = member();
    $degree = degreeOf($user);

    $this->actingAs($user)->post('/app/verification', ['claim_type' => 'degree', 'target' => $degree->ulid, 'files' => [$file]])
        ->assertSessionHasErrors();
    expect(VerificationClaim::query()->count())->toBe(0);
})->with([
    'pdf with javascript' => fn () => fakePdf('/OpenAction << /S /JavaScript /JS (app.alert(1)) >>'),
    'pdf with hex-escaped javascript' => fn () => fakePdf('/J#61vaScript (x)'),
    'php disguised as pdf' => fn () => UploadedFile::fake()->createWithContent('cv.pdf', '<?php system($_GET["c"]); ?>'),
    'svg' => fn () => UploadedFile::fake()->createWithContent('x.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'),
    'too large' => fn () => UploadedFile::fake()->create('big.pdf', 11 * 1024, 'application/pdf'),
]);

it('re-encodes image evidence, dropping appended payloads and metadata', function () {
    $user = member();
    $png = fakePng('diploma.png');
    file_put_contents($png->getRealPath(), file_get_contents($png->getRealPath()).'<?php echo "PAYLOAD"; ?>');
    submitDegree($this, $user, null, [$png]);

    $stored = Crypt::decryptString(Storage::disk('private_documents')->get(VerificationEvidence::query()->value('file_path')));
    expect($stored)->toStartWith("\x89PNG")->not->toContain('PAYLOAD');
});

it('only lets members verify their own items, once at a time', function () {
    $owner = member();
    $degree = degreeOf($owner);

    $this->actingAs(member())->post('/app/verification', ['claim_type' => 'degree', 'target' => $degree->ulid, 'files' => [fakePdf()]])->assertNotFound();

    submitDegree($this, $owner, $degree);
    $this->actingAs($owner)->post('/app/verification', ['claim_type' => 'degree', 'target' => $degree->ulid, 'files' => [fakePdf()]])
        ->assertSessionHasErrors('target');
});

it('hides other members\' requests', function () {
    $request = submitDegree($this, member());

    $this->actingAs(member())->get("/app/profile/verification/{$request->ulid}")->assertNotFound();
    $this->actingAs(member())->post("/app/verification/{$request->ulid}/withdraw", ['purge_now' => true])->assertNotFound();
});

it('approves with a scope note and shows a claim-specific badge next to that item only', function () {
    Notification::fake();
    $user = member();
    $degree = degreeOf($user);
    $other = tap((new AcademicQualification)->forceFill(['user_id' => $user->id, 'degree_level' => 'masters', 'degree_name' => 'MSc Physics', 'institution_name_text' => 'Elsewhere']))->save();
    profileOf($user)->forceFill(['title' => 'Dr.'])->save();
    $request = submitDegree($this, $user, $degree);

    $this->actingAs($this->officer)->post("/admin/verification/{$request->ulid}/approve", ['scope_note' => 'short'])->assertSessionHasErrors('scope_note');
    $this->actingAs($this->officer)->post("/admin/verification/{$request->ulid}/approve", [
        'scope_note' => 'Doctoral diploma checked against the university registry.', 'internal_note' => 'Called the registry office.',
    ])->assertSessionHasNoErrors();

    $claim = $request->claims()->sole();
    expect($claim->status)->toBe(ClaimStatus::Approved)
        ->and($degree->fresh()->verification_status)->toBe('verified')
        ->and($other->fresh()->verification_status)->toBe('self_declared')
        ->and(VerificationEvidence::query()->value('purge_after')->toDateString())->toBe(now()->addDays(90)->toDateString());

    profileOf($user)->update(['visibility' => 'public']);
    $html = $this->get('/profile/'.profileOf($user)->username)->assertOk()->getContent();
    expect($html)->toContain('Degree reviewed by '.brand('name').' staff')
        ->toContain('Credentials reviewed')
        // One check mark, that names what was checked. The MSc has none.
        ->and(substr_count($html, 'aria-label="Checked: '))->toBe(1)
        ->and($html)->toContain('aria-label="Checked: Degree reviewed by')->toContain('The member added everything else.')
        ->not->toContain('Self-reported')
        ->not->toContain('Called the registry office');

    Notification::assertSentTo($user, PlatformNotice::class, fn ($n) => $n->title() === 'Verification approved'
        && str_contains((string) json_encode($n->toArray($user)), 'can now show your title, Dr.'));
});

it('rejects with a member-visible reason and keeps internal notes private', function () {
    $user = member();
    $request = submitDegree($this, $user);

    $this->actingAs($this->officer)->post("/admin/verification/{$request->ulid}/reject", [
        'reason_code' => 'name_mismatch', 'internal_note' => 'INTERNAL-ONLY-NOTE',
    ])->assertSessionHasNoErrors();

    $this->actingAs($user)->get("/app/profile/verification/{$request->ulid}")->assertOk()
        ->assertInertia(fn ($p) => $p->where('claims.0.status', 'rejected')
            ->where('claims.0.reasons.0.text', 'The name on the document does not match the name on your account.'))
        ->assertDontSee('INTERNAL-ONLY-NOTE');
});

it('asks for more information, accepts the response and resets the SLA', function () {
    $user = member();
    $request = submitDegree($this, $user);

    $this->actingAs($this->officer)->post("/admin/verification/{$request->ulid}/request-info", ['reason_code' => 'need_clearer_copy'])->assertSessionHasNoErrors();
    expect($request->fresh()->status->value)->toBe('more_info_requested');

    $this->travel(3)->days();
    $this->actingAs($user)->post("/app/verification/{$request->ulid}/evidence", ['files' => [fakePdf('clearer')], 'note' => 'Better scan'])->assertSessionHasNoErrors();

    expect($request->fresh()->status->value)->toBe('submitted')
        ->and($request->claims()->sole()->status)->toBe(ClaimStatus::Pending)
        ->and($request->fresh()->sla_due_at->toDateString())->toBe(now()->addDays(14)->toDateString())
        ->and(VerificationEvidence::query()->count())->toBe(3); // 2 documents + the note
});

it('withdraws automatically when the member does not respond in time', function () {
    $user = member();
    $request = submitDegree($this, $user);
    $this->actingAs($this->officer)->post("/admin/verification/{$request->ulid}/request-info", ['message' => 'Please upload the full diploma.']);

    $this->travel(31)->days();
    $this->artisan('verification:maintain')->assertSuccessful();

    expect($request->fresh()->status->value)->toBe('withdrawn')
        ->and($request->claims()->sole()->status)->toBe(ClaimStatus::Withdrawn);
});

it('purges evidence files after the retention period but keeps the record and hash', function () {
    $user = member();
    $request = submitDegree($this, $user);
    $this->actingAs($this->officer)->post("/admin/verification/{$request->ulid}/approve", ['scope_note' => 'Doctoral diploma checked.']);
    $evidence = VerificationEvidence::query()->sole();

    $this->artisan('verification:maintain');
    expect(Storage::disk('private_documents')->exists($evidence->file_path))->toBeTrue();

    $this->travel(91)->days();
    $this->artisan('verification:maintain');

    $evidence->refresh();
    expect($evidence->purged_at)->not->toBeNull()
        ->and($evidence->file_path)->toBeNull()
        ->and($evidence->sha256)->not->toBeNull()
        ->and(Storage::disk('private_documents')->allFiles('evidence'))->toBe([])
        ->and(VerificationEvent::query()->where('event', 'evidence_purged')->exists())->toBeTrue();
});

it('lets the member withdraw and delete documents immediately', function () {
    $user = member();
    $request = submitDegree($this, $user);

    $this->actingAs($user)->post("/app/verification/{$request->ulid}/withdraw", ['purge_now' => true])->assertSessionHasNoErrors();

    expect(VerificationEvidence::query()->sole()->purged_at)->not->toBeNull()
        ->and(Storage::disk('private_documents')->allFiles('evidence'))->toBe([]);
});

it('streams evidence only through a 5-minute signed URL bound to the reviewer and logs each view', function () {
    $request = submitDegree($this, member());
    $evidence = VerificationEvidence::query()->sole();

    $redirect = $this->actingAs($this->officer)->get("/admin/verification/evidence/{$evidence->ulid}")->assertRedirect();
    $signed = $redirect->headers->get('Location');

    $this->actingAs($this->officer)->get($signed)->assertOk()
        ->assertHeader('content-type', 'application/pdf')->assertHeader('X-Content-Type-Options', 'nosniff');
    expect(VerificationEvent::query()->where('event', 'evidence_viewed')->where('actor_user_id', $this->officer->id)->count())->toBe(1);

    // Another reviewer cannot reuse the link.
    $this->actingAs(staff('verification_officer'))->get($signed)->assertForbidden();
    // Unsigned and expired links fail.
    $this->actingAs($this->officer)->get("/admin/verification/evidence/{$evidence->ulid}/stream?reviewer={$this->officer->ulid}")->assertForbidden();
    $this->travel(6)->minutes();
    $this->actingAs($this->officer)->get($signed)->assertForbidden();
});

it('keeps individual evidence from organization staff, members and non-verification staff', function () {
    submitDegree($this, member());
    $evidence = VerificationEvidence::query()->sole();
    $url = "/admin/verification/evidence/{$evidence->ulid}";

    $this->actingAs(staff('organization_admin'))->get($url)->assertForbidden();
    $this->actingAs(staff('seo_manager'))->get($url)->assertForbidden();
    $this->actingAs(member())->get($url)->assertNotFound();
});

it('blocks reviewers with a conflict of interest', function () {
    // The officer represents the organization of the affiliation under review.
    $org = organization([], $this->officer, OrgRole::Admin);
    $user = member();
    $affiliation = affiliationOf($user, $org);
    $this->actingAs($user)->post('/app/verification', ['claim_type' => 'affiliation', 'target' => $affiliation->ulid, 'files' => [fakePdf()]]);
    $request = VerificationRequest::query()->sole();

    $this->actingAs($this->officer)->post("/admin/verification/{$request->ulid}/approve", ['scope_note' => 'Looks fine to me, approving.'])
        ->assertSessionHasErrors('request');
    $this->actingAs($this->officer)->get('/admin/verification/evidence/'.VerificationEvidence::query()->value('ulid'))->assertForbidden();

    // Staff cannot review their own request either.
    $own = submitDegree($this, $this->officer);
    $this->actingAs($this->officer)->post("/admin/verification/{$own->ulid}/approve", ['scope_note' => 'Approving my own degree.'])
        ->assertSessionHasErrors('request');
});

it('revokes an approved claim and removes its badge', function () {
    $user = member();
    $degree = degreeOf($user);
    $request = submitDegree($this, $user, $degree);
    $this->actingAs($this->officer)->post("/admin/verification/{$request->ulid}/approve", ['scope_note' => 'Doctoral diploma checked.']);
    $claim = $request->claims()->sole();

    $this->actingAs($this->officer)->post("/admin/verification/claims/{$claim->ulid}/revoke", ['reason_code' => 'fraudulent_evidence'])->assertSessionHasNoErrors();

    expect($claim->fresh()->status)->toBe(ClaimStatus::Revoked)
        ->and($degree->fresh()->verification_status)->toBe('self_declared');
    $this->get('/profile/'.profileOf($user)->username)->assertDontSee('Degree reviewed by');
});

it('expires claims and warns 30 days before', function () {
    Notification::fake();
    $user = member();
    $request = submitDegree($this, $user);
    $this->actingAs($this->officer)->post("/admin/verification/{$request->ulid}/approve", ['scope_note' => 'Doctoral diploma checked.', 'expires_at' => now()->addDays(40)->toDateString()]);

    $this->travel(15)->days();
    $this->artisan('verification:maintain');
    Notification::assertSentTo($user, PlatformNotice::class, fn ($n) => $n->title() === 'Verification expiring soon');

    $this->travel(30)->days();
    $this->artisan('verification:maintain');
    expect($request->claims()->sole()->status)->toBe(ClaimStatus::Expired);
    Notification::assertSentTo($user, PlatformNotice::class, fn ($n) => $n->title() === 'Verification expired');
});

it('restricts organization staff to organization requests', function () {
    $request = submitDegree($this, member());

    $this->actingAs(staff('organization_admin'))->post("/admin/verification/{$request->ulid}/approve", ['scope_note' => 'Trying to approve a degree.'])->assertForbidden();
    $this->actingAs(staff('organization_admin'))->get("/admin/verification/{$request->ulid}")->assertNotFound();
    $this->actingAs(staff('organization_admin'))->get('/admin/verification')->assertOk()
        ->assertInertia(fn ($p) => $p->where('members.data', []));
});

it('renders the queue and the review screen', function () {
    $request = submitDegree($this, member());

    $this->actingAs($this->officer)->get('/admin/verification')->assertOk()
        ->assertInertia(fn ($p) => $p->component('Admin/Verification/Index')->where('members.data.0.requests.0.ulid', $request->ulid));
    $this->actingAs($this->officer)->get("/admin/verification/{$request->ulid}")->assertOk()
        ->assertInertia(fn ($p) => $p->component('Admin/Verification/Show')->where('can.decide', true));
    $this->actingAs($this->officer)->post("/admin/verification/{$request->ulid}/assign", ['assignee' => $this->officer->id])->assertSessionHasNoErrors();
    expect($request->fresh()->status->value)->toBe('under_review');
});

it('groups the queue by member and shows all of a member\'s requests on each review page', function () {
    $maya = member(['name' => 'Maya Several']);
    $first = submitDegree($this, $maya);
    $other = submitDegree($this, member(['name' => 'Omar Single']));
    $second = submitDegree($this, $maya);
    foreach ([[$first, 3], [$other, 2], [$second, 1]] as [$request, $days]) {
        $request->forceFill(['submitted_at' => now()->subDays($days)])->save();
    }

    $this->actingAs($this->officer)->get('/admin/verification')->assertInertia(fn ($p) => $p
        ->has('members.data', 2)
        ->where('members.data.0.name', 'Maya Several')->has('members.data.0.requests', 2)->where('members.data.0.requests.0.ulid', $first->ulid)
        ->where('members.data.1.requests.0.ulid', $other->ulid));
    $this->get('/admin/verification?q=omar')->assertInertia(fn ($p) => $p->has('members.data', 1)->where('members.data.0.name', 'Omar Single'));
    $this->get("/admin/verification/{$first->ulid}")->assertInertia(fn ($p) => $p->has('verifications', 2)
        ->where('request.title', fn ($title) => str_starts_with($title, 'Position, degree or certification: PhD in Chemistry')));

    // A decision is for one request only, and leads to the member's next one.
    $this->post("/admin/verification/{$first->ulid}/approve", ['scope_note' => 'Doctoral diploma checked.'])->assertRedirect("/admin/verification/{$second->ulid}");
    expect($second->fresh()->status->isOpen())->toBeTrue();
    $this->get('/admin/verification')->assertInertia(fn ($p) => $p->where('members.data.1.name', 'Maya Several')->has('members.data.1.requests', 1)->where('members.data.1.others', 1));
    $this->get("/admin/members/{$maya->ulid}")->assertInertia(fn ($p) => $p->has('verifications', 2)->where('verifications.0.ulid', $second->ulid)->where('verifications.1.status', 'Approved')->where('verifications.1.good', true));
    $this->post("/admin/verification/{$second->ulid}/approve", ['scope_note' => 'Doctoral diploma checked.'])->assertRedirect('/admin/verification');
});

it('shows organization staff only the organization requests of a member', function () {
    $user = member();
    submitDegree($this, $user);
    $this->actingAs(staff('organization_admin'))->get("/admin/members/{$user->ulid}")->assertInertia(fn ($p) => $p->where('verifications', []));
    $this->actingAs(staff('community_moderator'))->get("/admin/members/{$user->ulid}")->assertInertia(fn ($p) => $p->where('verifications', null));
});
