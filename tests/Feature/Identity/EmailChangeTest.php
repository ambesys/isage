<?php

use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Laravel\Fortify\Fortify;
use Modules\Identity\Models\EmailChange;
use Modules\Identity\Models\SignInAccount;
use Modules\Identity\Models\User;
use Modules\Identity\Notifications\ResetPasswordLink;
use Modules\Leads\Models\Lead;
use Modules\Notifications\Notifications\PlatformNotice;
use Modules\Notifications\Notifications\PrivateLinkNotice;
use Modules\Profiles\Actions\OrcidConnection;
use Modules\Profiles\Models\OrganizationAffiliation;
use Modules\Profiles\Models\ProfileLink;
use Modules\Verification\Enums\ClaimStatus;
use Modules\Verification\Models\VerificationClaim;
use Modules\Verification\Models\VerificationRequest;
use Modules\Verification\Services\ClaimEvents;
use PragmaRX\Google2FA\Google2FA;

const PASSWORD = 'Pass-word-12345!';

beforeEach(function () {
    Notification::fake();
    $this->user = member();
    $this->user->forceFill(['email' => 'maya@old-uni.edu', 'password' => Hash::make(PASSWORD)])->save();
    $this->ask = fn (string $email = 'maya@home.example', array $more = []) => $this->actingAs($this->user->fresh())->post('/app/settings/account/email', $more + ['email' => $email, 'password' => PASSWORD]);
    // The link in the newest mail to an address.
    $this->link = function (string $to, string $class = PrivateLinkNotice::class): ?string {
        $url = null;
        Notification::assertSentTo(new AnonymousNotifiable, $class, function ($n, $channels, $notifiable) use ($to, &$url) {
            if ($notifiable->routes['mail'] === $to) {
                $url = $n->actionUrl();
            }

            return true;
        });

        return $url;
    };
    $this->confirm = fn () => $this->actingAs($this->user->fresh())->post(($this->link)('maya@home.example'));
});

/** A badge for an e-mail address at this domain. */
function emailBadge(User $user, string $domain): VerificationClaim
{
    $affiliation = tap((new OrganizationAffiliation)->forceFill(['user_id' => $user->id, 'organization_id' => organization()->id, 'position_title' => 'Lecturer', 'is_current' => true, 'verification_status' => 'verified']))->save();
    $request = $user->hasMany(VerificationRequest::class, 'requester_user_id')->create(['subject_type' => 'user', 'subject_id' => $user->id, 'kind' => 'affiliation', 'status' => 'decided', 'submitted_at' => now()]);
    $claim = VerificationClaim::query()->create(['verification_request_id' => $request->id, 'claim_type' => 'email_domain', 'claimable_type' => $affiliation->getMorphClass(), 'claimable_id' => $affiliation->id, 'claim_summary' => 'Lecturer', 'status' => 'approved', 'level' => '1', 'method' => 'work_email', 'approved_at' => now(), 'expires_at' => now()->addYear()]);
    ClaimEvents::record($claim, 'work_email_confirmed', $user->id, ['domain' => $domain]);

    return $claim;
}

it('changes nothing until the link is opened and confirmed', function () {
    ($this->ask)(' Maya@Home.example ')->assertSessionHasNoErrors();
    expect($this->user->fresh()->email)->toBe('maya@old-uni.edu');

    $link = ($this->link)('maya@home.example');
    // Mail programs open links to check them: opening alone does nothing.
    $this->get($link)->assertOk()->assertSee('maya@home.example')->assertSee('Use this address');
    expect($this->user->fresh()->email)->toBe('maya@old-uni.edu');

    $this->post($link)->assertRedirect('/app/settings/account')->assertSessionHas('success');
    expect($this->user->fresh()->email)->toBe('maya@home.example')->and($this->user->fresh()->hasVerifiedEmail())->toBeTrue();

    // It works once.
    $this->post($link)->assertSessionHasErrors('email');
    $this->get($link)->assertSee('This link no longer works');

    auth()->logout();
    $this->post('/login', ['email' => 'maya@old-uni.edu', 'password' => PASSWORD])->assertSessionHasErrors();
    $this->post('/login', ['email' => 'maya@home.example', 'password' => PASSWORD])->assertSessionHasNoErrors();
    $this->assertAuthenticatedAs($this->user);
});

it('needs the password', function () {
    ($this->ask)('maya@home.example', ['password' => 'wrong'])->assertSessionHasErrors('password');
    expect(EmailChange::query()->count())->toBe(0);
    Notification::assertNothingSent();
});

it('needs a two-factor code as well, when that is on', function () {
    $secret = app(Google2FA::class)->generateSecretKey();
    $this->user->forceFill(['two_factor_secret' => Fortify::currentEncrypter()->encrypt($secret), 'two_factor_recovery_codes' => Fortify::currentEncrypter()->encrypt(json_encode(['aaaaaaaaaa-bbbbbbbbbb'])), 'two_factor_confirmed_at' => now()->subYear()])->save();

    ($this->ask)()->assertSessionHasErrors('code');
    ($this->ask)('maya@home.example', ['code' => '000000'])->assertSessionHasErrors('code');
    expect(EmailChange::query()->count())->toBe(0);

    ($this->ask)('maya@home.example', ['code' => app(Google2FA::class)->getCurrentOtp($secret)])->assertSessionHasNoErrors();
    ($this->ask)('maya2@home.example', ['code' => 'aaaaaaaaaa-bbbbbbbbbb'])->assertSessionHasNoErrors();
    ($this->ask)('maya3@home.example', ['code' => 'aaaaaaaaaa-bbbbbbbbbb'])->assertSessionHasErrors('code'); // a recovery code works once
});

it('works only for the member who asked, and only for a day', function () {
    ($this->ask)();
    $link = ($this->link)('maya@home.example');

    auth()->logout();
    $this->get($link)->assertRedirect('/login');
    $other = member();
    $this->flushSession();
    $this->actingAs($other)->get($link)->assertOk()->assertSee('This link no longer works')->assertDontSee('maya@home.example');
    $this->post($link)->assertSessionHasErrors('email');
    $this->flushSession();
    $this->actingAs($this->user)->post(preg_replace('/signature=\w{5}/', 'signature=00000', $link))->assertForbidden();
    expect($other->fresh()->email)->not->toBe('maya@home.example')->and($this->user->fresh()->email)->toBe('maya@old-uni.edu');

    $this->travel(25)->hours();
    $this->actingAs($this->user->fresh())->post($link)->assertSessionHasErrors('email');
    expect($this->user->fresh()->email)->toBe('maya@old-uni.edu');
});

it('does not tell the member that an address has an account, but tells its owner', function () {
    member()->forceFill(['email' => 'taken@home.example'])->save();
    $free = ($this->ask)('free@home.example')->assertSessionHasNoErrors()->getSession()->get('success');
    $taken = ($this->ask)('taken@home.example')->assertSessionHasNoErrors()->getSession()->get('success');
    expect($taken)->toBe($free)
        ->and(($this->link)('taken@home.example', PlatformNotice::class))->toBe(route('login'));
});

it('keeps an address unique when somebody signs up with it in the meantime', function () {
    ($this->ask)();
    member()->forceFill(['email' => 'maya@home.example'])->save();
    ($this->confirm)()->assertSessionHasErrors('email');
    expect($this->user->fresh()->email)->toBe('maya@old-uni.edu');
});

it('keeps the old address for a week, so that the member can go back', function () {
    ($this->ask)();
    ($this->confirm)();
    $signUp = fn () => validator(['email' => 'Maya@old-uni.edu'], ['email' => [fn ($a, $v, $fail) => EmailChange::reserves($v) ? $fail('taken') : null]])->fails();
    expect($signUp())->toBeTrue();

    ($this->ask)('again@home.example')->assertSessionHasErrors('email'); // one change a week

    $this->travel(8)->days();
    expect($signUp())->toBeFalse();
    ($this->ask)('again@home.example')->assertSessionHasNoErrors();
});

it('refuses a sign-up with an address that was just left', function () {
    ($this->ask)();
    ($this->confirm)();
    auth()->logout();
    $this->post('/register', ['given_name' => 'X', 'email' => 'maya@old-uni.edu', 'password' => PASSWORD, 'password_confirmation' => PASSWORD, 'country_code' => 'IN', 'roles' => ['researcher'], 'primary_role' => 'researcher', 'age_confirmed' => '1', 'terms' => '1'])->assertSessionHasErrors('email');
    expect(User::query()->where('email', 'maya@old-uni.edu')->exists())->toBeFalse();
});

it('gives the account back when the owner of the old address says it was not them', function () {
    // The other person also connected Google and turned on their own two-factor.
    SignInAccount::query()->create(['user_id' => $this->user->id, 'provider' => 'google', 'subject' => '123']);
    app(OrcidConnection::class)->connect($this->user, '0000-0002-1825-0097');
    ($this->ask)();
    ($this->confirm)()->assertSessionHas('success');
    $this->travel(1)->hours();
    $this->user->fresh()->forceFill(['two_factor_secret' => 'x', 'two_factor_confirmed_at' => now()])->save();
    $stop = ($this->link)('maya@old-uni.edu');

    auth()->logout();
    $this->get($stop)->assertOk()->assertSee('Secure my account');
    expect($this->user->fresh()->email)->toBe('maya@home.example'); // opening does nothing

    $this->post($stop)->assertRedirect('/login')->assertSessionHas('success');
    $user = $this->user->fresh();
    expect($user->email)->toBe('maya@old-uni.edu')
        ->and(Hash::check(PASSWORD, $user->password))->toBeFalse()
        ->and($user->two_factor_secret)->toBeNull()
        ->and(SignInAccount::query()->where('user_id', $user->id)->exists())->toBeFalse()
        ->and(ProfileLink::query()->where('user_id', $user->id)->value('status'))->toBe('self_reported');
    Notification::assertSentTo($user, ResetPasswordLink::class);
    Notification::assertSentTo($user, PlatformNotice::class, fn ($n) => $n->title() === 'We secured your account');

    $this->get($stop)->assertSee('This link no longer works');
    $this->post('/login', ['email' => 'maya@home.example', 'password' => PASSWORD])->assertSessionHasErrors();
});

it('also secures the account before the change is confirmed, and after it was withdrawn', function (bool $withdrawn) {
    ($this->ask)();
    [$confirm, $stop] = [($this->link)('maya@home.example'), ($this->link)('maya@old-uni.edu')];
    if ($withdrawn) {
        $this->delete('/app/settings/account/email')->assertSessionHas('success');
        $this->post($confirm)->assertSessionHasErrors('email');
    }
    auth()->logout();
    $this->post($stop)->assertRedirect('/login');
    expect(Hash::check(PASSWORD, $this->user->fresh()->password))->toBeFalse();

    $this->flushSession();
    $this->actingAs($this->user->fresh())->post($confirm)->assertSessionHasErrors('email');
    expect($this->user->fresh()->email)->toBe('maya@old-uni.edu');
})->with(['waiting' => false, 'withdrawn' => true]);

it('says what happened, also in a browser that is still signed in', function () {
    ($this->ask)();
    $this->post(($this->link)('maya@old-uni.edu'))->assertRedirect('/login');
    $this->assertGuest();
    $this->get('/login')->assertOk()->assertSee('Your account is safe again');
});

it('keeps a two-factor sign-in that was on before the change', function () {
    $secret = app(Google2FA::class)->generateSecretKey();
    $this->user->forceFill(['two_factor_secret' => Fortify::currentEncrypter()->encrypt($secret), 'two_factor_recovery_codes' => Fortify::currentEncrypter()->encrypt('[]'), 'two_factor_confirmed_at' => now()->subYear()])->save();
    ($this->ask)('maya@home.example', ['code' => app(Google2FA::class)->getCurrentOtp($secret)])->assertSessionHasNoErrors();
    $this->post(($this->link)('maya@old-uni.edu'))->assertRedirect('/login');
    expect($this->user->fresh()->hasConfirmedTwoFactor())->toBeTrue();
});

it('stops accepting "This wasn\'t me" after a week', function () {
    ($this->ask)();
    ($this->confirm)();
    $stop = ($this->link)('maya@old-uni.edu');
    $this->travel(8)->days();
    $this->get($stop)->assertOk()->assertSee('This link no longer works');
    $this->post($stop);
    expect($this->user->fresh()->email)->toBe('maya@home.example')->and(Hash::check(PASSWORD, $this->user->fresh()->password))->toBeTrue();
});

it('ends the badges for the old domain only, and brings them back when the change is undone', function () {
    [$old, $elsewhere] = [emailBadge($this->user, 'old-uni.edu'), emailBadge($this->user, 'other.edu')];
    ($this->ask)();
    expect($old->fresh()->status)->toBe(ClaimStatus::Approved);

    ($this->confirm)();
    expect($old->fresh()->status)->toBe(ClaimStatus::Expired)->and($old->fresh()->claimable->verification_status)->toBe('self_declared')
        ->and($elsewhere->fresh()->status)->toBe(ClaimStatus::Approved);

    $this->post(($this->link)('maya@old-uni.edu'));
    expect($old->fresh()->status)->toBe(ClaimStatus::Approved)->and($old->fresh()->claimable->verification_status)->toBe('verified');
});

it('keeps the badge when the new address is at the same domain', function () {
    $badge = emailBadge($this->user, 'old-uni.edu');
    ($this->ask)('maya.b@old-uni.edu');
    $this->post(($this->link)('maya.b@old-uni.edu'))->assertSessionHasNoErrors();
    expect($this->user->fresh()->email)->toBe('maya.b@old-uni.edu')->and($badge->fresh()->status)->toBe(ClaimStatus::Approved);
});

it('limits attempts, also to one address from several accounts', function () {
    foreach (range(1, 3) as $i) {
        $user = member();
        $user->forceFill(['password' => Hash::make(PASSWORD)])->save();
        $this->flushSession();
        $this->actingAs($user)->post('/app/settings/account/email', ['email' => 'victim@home.example', 'password' => PASSWORD])->assertSessionHasNoErrors();
    }
    $this->flushSession();
    ($this->ask)('victim@home.example')->assertSessionHasErrors('email');

    foreach (range(1, 4) as $i) {
        ($this->ask)("maya{$i}@home.example");
    }
    ($this->ask)('maya9@home.example')->assertStatus(429);
});

it('does not let a suspended member change the address', function () {
    $this->user->forceFill(['status' => 'suspended'])->save();
    ($this->ask)()->assertForbidden();
});

it('never invites either address, and deletes the record of the change later', function () {
    $lead = fn (string $email) => tap((new Lead)->forceFill(['email' => $email, 'email_domain' => 'x.example', 'status' => 'new']))->save();
    $lead('maya@home.example');
    ($this->ask)();
    ($this->confirm)();
    expect(Lead::query()->where('email', 'maya@home.example')->first()->only(['status', 'user_id']))->toBe(['status' => 'joined', 'user_id' => $this->user->id]);

    $this->artisan('accounts:process-data-requests');
    expect(EmailChange::query()->count())->toBe(1);
    $this->travel(38)->days();
    $this->artisan('accounts:process-data-requests');
    expect(EmailChange::query()->count())->toBe(0);
});

it('writes no address to the audit log or to the notifications of the account', function () {
    ($this->ask)();
    ($this->confirm)();
    $this->post(($this->link)('maya@old-uni.edu'));
    expect(DB::table('audit_logs')->where('action', 'like', 'user.email_change%')->count())->toBe(3)
        ->and(json_encode(DB::table('audit_logs')->get()))->not->toContain('maya@');
    Notification::assertNotSentTo($this->user, PrivateLinkNotice::class);
});

it('signs out other devices when the password changes, but not this one', function () {
    // A browser that signed in with the earlier password.
    $this->actingAs($this->user)->get('/app/settings/privacy')->assertOk();
    $this->put('/app/settings/password', ['current_password' => PASSWORD, 'password' => 'Another-12345!', 'password_confirmation' => 'Another-12345!'])->assertSessionHasNoErrors();
    $this->get('/app/settings/privacy')->assertOk();

    $this->user->fresh()->forceFill(['password' => Hash::make('Changed-elsewhere-1!')])->save();
    auth()->forgetGuards();
    $this->get('/app/settings/privacy')->assertRedirect('/login');
});
