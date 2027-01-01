<?php

use Illuminate\Support\Facades\Notification;
use Modules\Identity\Actions\NameChanges;
use Modules\Identity\Models\NameChange;
use Modules\Identity\Services\IdentityPersonalData;
use Modules\Membership\Models\MembershipCertificate;
use Modules\Notifications\Notifications\PlatformNotice;
use Modules\Platform\Models\AuditLog;

beforeEach(function () {
    Storage::fake('local');
    Storage::fake('private_documents');
    Notification::fake();
    $this->user = issuedMember();
    $this->ask = fn (array $data = []) => $this->actingAs($this->user)->post('/app/profile/name-change', $data + ['given_name' => 'Ada', 'family_name' => 'King', 'reason' => 'I got married last month.']);
    $this->officer = staff('verification_officer');
});

it('locks the name after sign-up', function () {
    $before = $this->user->name;
    $this->actingAs($this->user)->put('/app/profile/basics', ['given_name' => 'Somebody', 'family_name' => 'Else', 'visibility' => 'public'])->assertSessionHasNoErrors();

    expect($this->user->fresh()->name)->toBe($before)->and(profileOf($this->user)->given_name)->toBe('Ada');
});

it('changes the name everywhere only once staff approve it', function () {
    $old = MembershipCertificate::query()->sole();
    ($this->ask)()->assertSessionHasNoErrors();
    $change = NameChange::query()->sole();

    expect($this->user->fresh()->name)->not->toBe('Ada King');
    $this->get('/app/profile/panel/name')->assertInertia(fn ($p) => $p->where('name.pending.name', 'Ada King'));
    $this->get("/app/membership/certificates/{$old->ulid}/download")->assertOk();
    expect($old->fresh()->name_on_certificate)->not->toBe('Ada King');

    $this->actingAs($this->officer)->get('/admin/name-changes')->assertInertia(fn ($p) => $p->component('Admin/Members/NameChanges')->where('requests.data.0.to.name', 'Ada King')->where('requests.data.0.own', false));
    $this->post("/admin/name-changes/{$change->ulid}/approve")->assertSessionHasNoErrors();

    expect($this->user->fresh()->name)->toBe('Ada King')->and(profileOf($this->user)->display_name)->toBe('Ada King')->and(profileOf($this->user)->family_name)->toBe('King');
    Notification::assertSentTo($this->user, PlatformNotice::class, fn (PlatformNotice $n) => $n->title() === 'Your name was changed');

    $this->actingAs($this->user)->get("/app/membership/certificates/{$old->ulid}/download")->assertOk();
    $now = MembershipCertificate::query()->sole();
    expect($now->name_on_certificate)->toBe('Ada King')->and($now->public_id)->toBe($old->public_id);
});

it('keeps the name when staff decline, and tells the member why', function () {
    ($this->ask)();
    $change = NameChange::query()->sole();
    $this->actingAs($this->officer)->post("/admin/name-changes/{$change->ulid}/decline", ['note' => ''])->assertSessionHasErrors('note');
    $this->post("/admin/name-changes/{$change->ulid}/decline", ['note' => 'This looks like another person.'])->assertSessionHasNoErrors();

    expect($this->user->fresh()->name)->not->toBe('Ada King');
    Notification::assertSentTo($this->user, PlatformNotice::class, fn (PlatformNotice $n) => $n->title() === 'We did not change your name' && str_contains(implode(' ', $n->lines()), 'another person'));
    $this->actingAs($this->user)->get('/app/profile/panel/name')->assertInertia(fn ($p) => $p->where('name.pending', null)->where('name.declined.note', 'This looks like another person.'));

    // Decided once only.
    $this->actingAs($this->officer)->post("/admin/name-changes/{$change->ulid}/approve")->assertSessionHasErrors('note');
    expect($this->user->fresh()->name)->not->toBe('Ada King');
});

it('allows one open request, which the member can withdraw', function () {
    ($this->ask)();
    ($this->ask)(['given_name' => 'Eve'])->assertSessionHasErrors('given_name');
    $change = NameChange::query()->sole();
    $this->actingAs(member())->delete('/app/profile/name-change');
    expect($change->fresh()->status)->toBe('pending');

    $this->actingAs($this->user)->delete('/app/profile/name-change')->assertSessionHasNoErrors();
    $this->actingAs($this->officer)->post("/admin/name-changes/{$change->ulid}/approve")->assertSessionHasErrors('note');
    expect($this->user->fresh()->name)->not->toBe('Ada King');
    ($this->ask)(['given_name' => 'Eve'])->assertSessionHasNoErrors();
});

it('checks what is sent', function (array $data, string $field) {
    ($this->ask)($data)->assertSessionHasErrors($field);
    expect(NameChange::query()->count())->toBe(0);
})->with([
    'no name' => [['given_name' => ' '], 'given_name'],
    'no reason' => [['reason' => ''], 'reason'],
    'Latin name in another script' => [['name_latin' => 'अदिति'], 'name_latin'],
    'Latin name in Cyrillic' => [['name_latin' => 'Дмитрий'], 'name_latin'],
    'Latin name without letters' => [['name_latin' => '123'], 'name_latin'],
]);

it('refuses a request that changes nothing', function () {
    $this->user->update(['name' => 'Ada King']);
    ($this->ask)()->assertSessionHasErrors('given_name');
});

it('is decided by verification staff, and never by the member', function () {
    ($this->ask)();
    $url = '/admin/name-changes/'.NameChange::query()->sole()->ulid.'/approve';
    $this->post($url)->assertNotFound();
    $this->actingAs(staff('content_moderator'))->post($url)->assertForbidden();
    $this->get('/admin/name-changes')->assertForbidden();

    $this->actingAs($this->officer)->post('/app/profile/name-change', ['given_name' => 'Own', 'family_name' => 'Name', 'reason' => 'Because I want it.'])->assertSessionHasNoErrors();
    $own = NameChanges::pending($this->officer);
    $this->post("/admin/name-changes/{$own->ulid}/approve")->assertSessionHasErrors('note');
    expect($this->officer->fresh()->name)->not->toBe('Own Name');
});

it('keeps names out of the audit log, exports the requests and deletes them with the account', function () {
    ($this->ask)(['reason' => 'Secret wedding story.']);
    $this->actingAs($this->officer)->post('/admin/name-changes/'.NameChange::query()->sole()->ulid.'/approve');

    $log = AuditLog::query()->where('action', 'like', 'user.name_change%')->get();
    expect($log)->toHaveCount(2)->and($log->toJson())->not->toContain('King')->not->toContain('wedding');

    $data = app(IdentityPersonalData::class);
    expect($data->export($this->user->id)['name_changes'][0])->toMatchArray(['to' => 'Ada King', 'status' => 'approved', 'reason' => 'Secret wedding story.']);
    $data->anonymise($this->user->id);
    expect(NameChange::query()->count())->toBe(0)->and($this->user->fresh()->name_latin)->toBeNull();
});

it('shows an approved Latin name on the profile', function () {
    ($this->ask)(['given_name' => 'अदिति', 'family_name' => 'शर्मा', 'name_latin' => 'Aditi Sharma']);
    $url = '/profile/'.profileOf($this->user)->username;
    $this->get($url)->assertDontSee('Aditi Sharma');
    $this->actingAs($this->officer)->post('/admin/name-changes/'.NameChange::query()->sole()->ulid.'/approve');
    $this->get($url)->assertSee('अदिति शर्मा')->assertSee('Aditi Sharma');
});
