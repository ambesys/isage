<?php

use Illuminate\Auth\Events\Verified;
use Illuminate\Support\Facades\Notification;
use Modules\Notifications\Models\NotificationPreference;
use Modules\Notifications\Notifications\PlatformNotice;
use Modules\Notifications\Services\NotificationPreferences;

it('sends a welcome notification when the e-mail is verified', function () {
    Notification::fake();
    $user = member();

    event(new Verified($user));

    Notification::assertSentTo($user, PlatformNotice::class, fn (PlatformNotice $n) => $n->type() === 'welcome');
});

it('uses the brand from the database in e-mails', function () {
    settings()->set(['brand.name' => 'Scholars Commons Test']);
    $user = member();

    $mail = (new PlatformNotice('welcome', 'Hello', ['Line one.'], 'Open', url('/app')))->toMail($user);

    expect($mail->subject)->toBe('Hello · Scholars Commons Test')
        ->and($mail->salutation)->toContain('Scholars Commons Test');

    $html = (string) $mail->render();
    expect($html)->toContain('Scholars Commons Test')->not->toContain(config('app.name').'</a>');
});

it('respects member channel preferences but never lets required types be switched off', function () {
    $user = member();
    $prefs = app(NotificationPreferences::class);

    $prefs->update($user->id, [
        'welcome' => ['mail' => false, 'in_app' => true],
        'security_alert' => ['mail' => false, 'in_app' => false], // required: ignored
    ]);

    expect((new PlatformNotice('welcome', 't', []))->via($user))->toBe(['database'])
        ->and((new PlatformNotice('security_alert', 't', []))->via($user))->toBe(['mail', 'database'])
        ->and(NotificationPreference::query()->where('type', 'security_alert')->exists())->toBeFalse();
});

it('stores in-app notifications and lets the member read them', function () {
    $user = member();
    $user->notifyNow(new PlatformNotice('welcome', 'Welcome aboard', ['Body text.'], 'Open', url('/app/profile')), ['database']);
    $id = $user->notifications()->value('id');

    $this->actingAs($user)->get('/app/notifications')->assertOk()
        ->assertInertia(fn ($page) => $page->component('App/Notifications/Index')->where('notifications.data.0.title', 'Welcome aboard'));

    $this->actingAs($user)->post("/app/notifications/{$id}/read")->assertRedirect(url('/app/profile'));
    expect($user->unreadNotifications()->count())->toBe(0);
});

it('never lets a member read someone else\'s notification', function () {
    $owner = member();
    $owner->notifyNow(new PlatformNotice('welcome', 'Private', []), ['database']);
    $id = $owner->notifications()->value('id');

    $this->actingAs(member())->post("/app/notifications/{$id}/read")->assertNotFound();
});

it('does not redirect to external URLs stored in a notification', function () {
    $user = member();
    $user->notifyNow(new PlatformNotice('welcome', 'x', [], 'Open', 'https://evil.example/phish'), ['database']);
    $id = $user->notifications()->value('id');

    $this->actingAs($user)->from('/app/notifications')->post("/app/notifications/{$id}/read")->assertRedirect('/app/notifications');
});

it('saves notification preferences from the settings page', function () {
    $user = member();

    $this->actingAs($user)->get('/app/settings/notifications')->assertOk();
    $this->actingAs($user)->put('/app/settings/notifications', ['preferences' => [
        'certificate_ready' => ['mail' => false, 'in_app' => true],
        'not_a_type' => ['mail' => true, 'in_app' => true],
    ]])->assertSessionHasNoErrors();

    expect(NotificationPreference::query()->where('user_id', $user->id)->pluck('type')->all())->toBe(['certificate_ready']);
});

it('alerts the member when the password changes', function () {
    Notification::fake();
    $user = member(['password' => 'Old-password-123!']);

    $this->actingAs($user)->put('/app/settings/password', [
        'current_password' => 'Old-password-123!', 'password' => 'A-new-Passphrase-987!', 'password_confirmation' => 'A-new-Passphrase-987!',
    ])->assertSessionHasNoErrors();

    Notification::assertSentTo($user, PlatformNotice::class, fn ($n) => $n->type() === 'security_alert');
});

it('alerts on sign-in from an unknown browser but not from a known one', function () {
    Notification::fake();
    $user = member(['password' => 'Pass-word-12345!']);
    $user->forceFill(['created_at' => now()->subDay()])->save();

    $response = $this->post('/login', ['email' => $user->email, 'password' => 'Pass-word-12345!']);
    Notification::assertSentToTimes($user, PlatformNotice::class, 1);

    $cookie = collect($response->headers->getCookies())->firstWhere(fn ($c) => $c->getName() === 'known_device');
    expect($cookie)->not->toBeNull();

    auth()->logout();
    $this->withUnencryptedCookie('known_device', $cookie->getValue())
        ->post('/login', ['email' => $user->email, 'password' => 'Pass-word-12345!']);
    Notification::assertSentToTimes($user, PlatformNotice::class, 1);
});
