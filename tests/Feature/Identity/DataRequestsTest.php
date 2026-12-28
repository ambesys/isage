<?php

use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Modules\Identity\Enums\AccountStatus;
use Modules\Identity\Models\AccountDeletionRequest;
use Modules\Identity\Models\DataExportRequest;
use Modules\Membership\Enums\MembershipStatus;
use Modules\Notifications\Notifications\PlatformNotice;
use Modules\Profiles\Models\IndividualProfile;
use Modules\Profiles\Models\ProfileContact;

function exportUrl($user): string
{
    $url = null;
    Notification::assertSentTo($user, PlatformNotice::class, function (PlatformNotice $n) use (&$url) {
        $url = $n->actionUrl();

        return $n->title() === 'Your data export is ready';
    });

    return (string) $url;
}

describe('data export', function () {
    it('builds a ZIP with every module\'s data and a signed 7-day link', function () {
        Notification::fake();
        $user = issuedMember(['name' => 'Export Person', 'email' => 'export.person@example.org']);
        tap((new ProfileContact)->forceFill(['user_id' => $user->id, 'type' => 'phone', 'value' => '+31 6 1234 5678']))->save();

        $this->actingAs($user)->post('/app/settings/data/export')->assertSessionHasNoErrors();
        $export = DataExportRequest::query()->sole();
        expect($export->status)->toBe('ready');

        $zipPath = tempnam(sys_get_temp_dir(), 'zip');
        file_put_contents($zipPath, Storage::disk('private_documents')->get($export->file_path));
        $zip = new ZipArchive;
        $zip->open($zipPath);
        $names = collect(range(0, $zip->numFiles - 1))->map(fn ($i) => $zip->getNameIndex($i))->all();

        expect($names)->toContain('README.txt', 'account.json', 'profile.json', 'membership.json', 'verification.json', 'notifications.json', 'organizations.json')
            ->and(collect($names)->first(fn ($n) => str_starts_with($n, 'files/certificates/')))->not->toBeNull()
            ->and($zip->getFromName('account.json'))->toContain('export.person@example.org')
            ->and($zip->getFromName('profile.json'))->toContain('+31 6 1234 5678')
            ->and($zip->getFromName('membership.json'))->toContain(membershipOf($user)->displayId());

        $url = exportUrl($user);
        $this->actingAs($user)->get($url)->assertOk()->assertHeader('content-type', 'application/zip');
        $this->actingAs(member())->get($url)->assertNotFound();
        $this->actingAs($user)->get("/app/settings/data/export/{$export->ulid}")->assertForbidden(); // unsigned

        $this->travel(8)->days();
        $this->actingAs($user)->get($url)->assertForbidden();
        $this->artisan('accounts:process-data-requests');
        expect($export->fresh()->status)->toBe('expired')
            ->and(Storage::disk('private_documents')->allFiles('exports'))->toBe([]);
    });

    it('allows one export per day', function () {
        $user = member();
        $this->actingAs($user)->post('/app/settings/data/export')->assertSessionHasNoErrors();
        $this->actingAs($user)->post('/app/settings/data/export')->assertSessionHasErrors('export');
    });

    it('stays available to suspended members', function () {
        $user = member();
        $user->forceFill(['status' => 'suspended'])->save();

        $this->actingAs($user)->get('/app/settings/data')->assertOk();
        $this->actingAs($user)->post('/app/settings/data/export')->assertSessionHasNoErrors();
    });
});

describe('account deletion', function () {
    it('requires the password and schedules deletion after the cooling-off period', function () {
        Notification::fake();
        $user = issuedMember(['password' => 'Pass-word-12345!']);

        $this->actingAs($user)->post('/app/settings/data/delete', ['password' => 'wrong', 'confirm' => true])->assertSessionHasErrors('password');
        $this->actingAs($user)->post('/app/settings/data/delete', ['password' => 'Pass-word-12345!', 'confirm' => true, 'reason' => 'Moving on'])->assertSessionHasNoErrors();

        $request = AccountDeletionRequest::query()->sole();
        expect($request->scheduled_for->toDateString())->toBe(now()->addDays(14)->toDateString())
            ->and($user->fresh()->status)->toBe(AccountStatus::PendingDeletion);
        Notification::assertSentTo($user, PlatformNotice::class, fn ($n) => $n->title() === 'Your account is scheduled for deletion');

        // Read-only meanwhile, but cancel still works.
        $this->actingAs($user->fresh())->put('/app/profile/basics', ['display_name' => 'x'])->assertForbidden();
        $this->actingAs($user->fresh())->post('/app/settings/data/delete/cancel')->assertSessionHasNoErrors();
        expect($user->fresh()->status)->toBe(AccountStatus::Active)
            ->and($request->fresh()->status)->toBe('cancelled');
    });

    it('anonymises everything after the cooling-off period and keeps the public ID reserved', function () {
        Notification::fake();
        $user = issuedMember(['name' => 'Leaving Person', 'email' => 'leaving@example.org', 'password' => 'Pass-word-12345!']);
        $membership = membershipOf($user);
        $publicId = $membership->public_id;
        $username = profileOf($user)->username;
        $certificate = $membership->currentCertificate()->firstOrFail();

        $this->actingAs($user)->post('/app/settings/data/delete', ['password' => 'Pass-word-12345!', 'confirm' => true]);
        $this->travel(13)->days();
        $this->artisan('accounts:process-data-requests');
        expect($user->fresh()->status)->toBe(AccountStatus::PendingDeletion);

        $this->travel(2)->days();
        $this->artisan('accounts:process-data-requests')->assertSuccessful();

        $user->refresh();
        expect($user->status)->toBe(AccountStatus::Anonymized)
            ->and($user->name)->toBe('Former member')
            ->and($user->email)->toEndWith('@deleted.invalid')
            ->and($user->anonymized_at)->not->toBeNull()
            ->and(IndividualProfile::query()->where('user_id', $user->id)->exists())->toBeFalse()
            ->and($membership->fresh()->status)->toBe(MembershipStatus::Closed)
            ->and($membership->fresh()->public_id)->toBe($publicId)
            ->and($certificate->fresh()->status->value)->toBe('revoked')
            ->and(Storage::disk('private_documents')->allFiles('certificates'))->toBe([])
            ->and(AccountDeletionRequest::query()->sole()->status)->toBe('completed');

        $this->get('/')->assertRedirect('/login'); // the old browser session ends
        $this->assertGuest();
        $this->get("/verify/{$publicId}")->assertSee('Closed')->assertDontSee('Leaving Person');
        $this->get("/profile/{$username}")->assertNotFound();
        auth()->logout();
        $this->post('/login', ['email' => 'leaving@example.org', 'password' => 'Pass-word-12345!']);
        $this->assertGuest();

        Notification::assertSentTo(new AnonymousNotifiable, PlatformNotice::class, fn ($n, $channels, $notifiable) => $n->title() === 'Your account has been deleted' && $notifiable->routes['mail'] === 'leaving@example.org');
    });

    it('refuses deletion for staff accounts', function () {
        $admin = staff('verification_officer');
        $admin->forceFill(['password' => Hash::make('Pass-word-12345!')])->save();

        $this->actingAs($admin)->post('/app/settings/data/delete', ['password' => 'Pass-word-12345!', 'confirm' => true])->assertSessionHasErrors('password');
    });
});
