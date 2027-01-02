<?php

use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Events\Verified;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Modules\Identity\Models\User;
use Modules\Leads\Models\Lead;
use Modules\Leads\Models\LeadImport;
use Modules\Leads\Notifications\LeadInvitation;
use Modules\Leads\Services\Invitations;
use Modules\Leads\Services\LeadsPersonalData;
use Modules\Leads\Services\MailDomains;
use Modules\Leads\Services\Suppressions;
use Modules\Notifications\Services\NotificationPreferences;
use Modules\Platform\Models\AuditLog;

beforeEach(function () {
    $this->super = staff('super_admin');
    config(['mail.mailers.invitations' => ['transport' => 'array', 'host' => 'mail.example.org', 'username' => 'u', 'password' => 'p']]);
    settings()->set(['invitations.enabled' => true, 'invitations.postal_address' => '1 Test Street, Testville', 'registration.open' => true]);
    $this->import = LeadImport::query()->create(['label' => 'Internal label', 'method' => 'file', 'basis' => 'asked', 'counts' => [], 'added_by' => $this->super->id]);
    $this->lead = fn (string $email, array $more = []) => tap((new Lead)->forceFill($more + ['email' => $email, 'email_domain' => 'example.org', 'domain_check' => 'ok', 'lead_import_id' => $this->import->id, 'status' => 'new']))->save()->refresh();
    $this->invite = fn (Lead ...$leads) => $this->actingAs($this->super)->from('/admin/leads')->post('/admin/leads/invite', ['leads' => array_map(fn (Lead $l) => $l->ulid, $leads)]);
    $this->sent = fn () => Mail::mailer('invitations')->getSymfonyTransport()->messages();
    $this->to = fn () => ($this->sent)()->map(fn ($m) => $m->getEnvelope()->getRecipients()[0]->getAddress())->all();
});

it('sends an invitation from the queue, through its own mailer', function () {
    $lead = ($this->lead)('asha@example.org', ['name' => 'Asha [x](https://evil.example)']);
    ($this->invite)($lead)->assertSessionHas('success', '1 waiting to be sent.');
    expect(($this->sent)())->toHaveCount(0)->and(AuditLog::query()->where('action', 'leads.invited')->sole()->changes)->toEqual(['count' => 1]);

    $this->artisan('leads:send-invitations');
    $message = ($this->sent)()->sole()->getOriginalMessage();
    $html = html_entity_decode($message->getHtmlBody());
    expect((string) $message->getTextBody())->toContain('Dear Asha', 'a certificate of membership', 'does not judge', 'Why am I getting this?', 'Stop invitations: http')->not->toContain('<p', '&#');
    // A plain letter: pictures and buttons make mail programs treat it as advertising.
    expect($message->getHtmlBody())->not->toContain('<img', '<table', 'class="button');
    expect($message->getHeaders()->get('List-Unsubscribe-Post')->getBodyAsString())->toBe('List-Unsubscribe=One-Click')
        ->and($message->getSubject())->toBe('You are invited to join '.brand('name'))
        ->and($html)->toContain('Dear Asha', 'may be interested in joining', 'Join free and download your certificate', 'does not judge your qualifications', 'a certificate of membership', 'href="'.url('/privacy').'#people-we-may-invite"', '1 Test Street, Testville', 'Stop invitations')->not->toContain('Internal label', 'asked to hear', 'href="https://evil.example')
        ->and($lead->fresh())->invites_sent->toBe(1)->invite_queued_at->toBeNull()->last_invited_at->not->toBeNull();
    expect(Mail::mailer()->getSymfonyTransport()->messages())->toHaveCount(0);

    $this->artisan('leads:send-invitations');
    expect(($this->sent)())->toHaveCount(1);
    ($this->invite)($lead)->assertSessionHas('warning');
});

it('sends nothing until everything is set up', function (string $what) {
    $lead = ($this->lead)('asha@example.org', ['invite_queued_at' => now()]);
    match ($what) {
        'service' => config(['mail.mailers.invitations.host' => null]),
        'switch' => settings()->set(['invitations.enabled' => false]),
        'address' => settings()->set(['invitations.postal_address' => '']),
        'sign-ups' => settings()->set(['registration.open' => false]),
    };
    ($this->invite)($lead)->assertSessionHas('error');
    $this->get('/admin/leads')->assertInertia(fn ($p) => $p->has('invitations.missing', 1));
    $this->artisan('leads:send-invitations');
    expect(($this->sent)())->toHaveCount(0)->and($lead->fresh()->invites_sent)->toBe(0);
})->with(['service', 'switch', 'address', 'sign-ups']);

it('cannot be switched on without its own sending service', function () {
    settings()->set(['invitations.enabled' => false]);
    config(['mail.mailers.invitations.password' => null]);
    $this->actingAs($this->super)->put('/admin/settings', ['values' => ['invitations.enabled' => true]])->assertSessionHasErrors();
    expect(settings('invitations.enabled'))->toBeFalse();
});

it('never invites anyone who should not get one', function () {
    member(['email' => 'unconfirmed@example.org', 'email_verified_at' => null]);
    $other = member(['email' => 'other@example.org']);
    $leads = [
        ($this->lead)('unconfirmed@example.org'),
        ($this->lead)('joined@example.org', ['status' => 'joined']),
        ($this->lead)('through.link@example.org', ['user_id' => $other->id]),
        ($this->lead)('no.mail@example.org', ['domain_check' => 'no_mail']),
        ($this->lead)('recent@example.org', ['invites_sent' => 1, 'last_invited_at' => now()->subDays(13)]),
        ($this->lead)('enough@example.org', ['invites_sent' => 3, 'last_invited_at' => now()->subYear()]),
    ];
    ($this->invite)(...$leads)->assertSessionHas('warning');
    Lead::query()->update(['invite_queued_at' => now()]); // even if they were in the queue
    ($this->lead)('ok@example.org', ['invites_sent' => 2, 'last_invited_at' => now()->subDays(15), 'invite_queued_at' => now()]);

    $this->artisan('leads:send-invitations');
    expect(($this->to)())->toBe(['ok@example.org'])->and(Lead::query()->whereNotNull('invite_queued_at')->count())->toBe(0);
});

it('checks again just before sending', function () {
    [$joins, $removed] = [($this->lead)('joins@example.org'), ($this->lead)('removed@example.org')];
    ($this->invite)($joins, $removed)->assertSessionHas('success', '2 waiting to be sent.');
    member(['email' => 'joins@example.org', 'email_verified_at' => null]);
    app(Suppressions::class)->add(['removed@example.org']);
    $this->artisan('leads:send-invitations');
    expect(($this->sent)())->toHaveCount(0)->and(Lead::query()->sole()->email)->toBe('joins@example.org');
});

it('keeps to the daily limit', function () {
    expect(settings('invitations.per_day'))->toBe(50);
    $this->actingAs($this->super)->put('/admin/settings', ['values' => ['invitations.per_day' => 3]])->assertSessionHasNoErrors();
    expect(settings('invitations.per_day'))->toBe(3);
    foreach (range(1, 5) as $i) {
        ($this->lead)("p{$i}@example.org", ['invite_queued_at' => now()]);
    }
    $this->artisan('leads:send-invitations', ['--limit' => 2]);
    expect(($this->sent)())->toHaveCount(2);
    $this->artisan('leads:send-invitations');
    $this->artisan('leads:send-invitations');
    expect(($this->sent)())->toHaveCount(3);
    $this->travel(25)->hours();
    $this->artisan('leads:send-invitations');
    expect(($this->sent)())->toHaveCount(5);
});

it('does not count a message that could not be sent, and stops when the service is down', function () {
    foreach (range(1, 5) as $i) {
        ($this->lead)("p{$i}@example.org", ['invite_queued_at' => now(), 'invites_sent' => 1, 'last_invited_at' => now()->subMonth()]);
    }
    config(['mail.mailers.invitations' => ['transport' => 'smtp', 'host' => '127.0.0.1', 'port' => 1, 'username' => 'u', 'password' => 'p', 'timeout' => 1]]);
    Exceptions::fake();
    expect(app(Invitations::class)->sendDue(10))->toBe(['sent' => 0, 'failed' => 3])
        ->and(Lead::query()->where('invites_sent', 1)->count())->toBe(5)
        ->and(Lead::query()->whereNotNull('invite_failed_at')->count())->toBe(3)
        ->and(Lead::query()->whereNotNull('invite_queued_at')->count())->toBe(2);
});

it('stops for good with one click, without signing in', function () {
    $lead = ($this->lead)('leave@example.org', ['invites_sent' => 1]);
    $url = LeadInvitation::stopUrl($lead);
    $this->get($url)->assertOk()->assertSee('Stop invitations?')->assertDontSee('leave@example.org')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    expect(Lead::query()->count())->toBe(1); // opening the link is not enough: scanners do that

    $this->app['env'] = 'production'; // the forgery check is off in tests otherwise
    $this->post($url, ['List-Unsubscribe' => 'One-Click'])->assertOk()->assertSee('no more invitations');
    $this->app['env'] = 'testing';
    expect(Lead::query()->count())->toBe(0)->and(app(Suppressions::class)->among(['leave@example.org']))->toBe(['leave@example.org']);
    $this->post($url)->assertOk();
    $this->post(str_replace('signature=', 'signature=0', $url))->assertForbidden();
});

it('flags the lead when they join through the link with another address', function () {
    $lead = ($this->lead)('work@example.org', ['invites_sent' => 1, 'last_invited_at' => now()->subMonth()]);
    $this->get('/invitation/'.$lead->ulid)->assertForbidden();
    $this->get(URL::signedRoute('invitation.open', ['lead' => $lead->ulid]))->assertRedirect('/join')->assertSessionHas('invitation', $lead->ulid);

    $user = member(['email' => 'home@example.org', 'email_verified_at' => null]);
    request()->setLaravelSession(session()->driver());
    event(new Registered($user));
    expect($lead->fresh())->user_id->toBe($user->id)->status->toBe('new')->and(session()->has('invitation'))->toBeFalse();
    ($this->invite)($lead)->assertSessionHas('warning');
    $this->get('/admin/leads')->assertInertia(fn ($p) => $p->where('leads.data.0.has_account', true)->where('leads.data.0.can_invite', false));

    event(new Verified($user));
    expect($lead->fresh()->status)->toBe('joined');
    $this->get('/admin/leads')->assertInertia(fn ($p) => $p->where('totals.after_invitation', 1));

    // The other address is not shown to this member, but goes when they leave.
    $data = app(LeadsPersonalData::class);
    expect($data->export($user->id))->toBe([]);
    $data->anonymise($user->id);
    expect(Lead::query()->count())->toBe(0)->and(app(Suppressions::class)->among(['work@example.org']))->toHaveCount(1);
});

it('lists the fewest invitations first, then the newest, and people who joined last', function () {
    foreach (['joined' => [0, 1, 'joined'], 'twice' => [2, 1, 'new'], 'old' => [0, 9, 'new'], 'once' => [1, 1, 'new'], 'new' => [0, 2, 'new']] as $name => [$sent, $days, $status]) {
        ($this->lead)("{$name}@example.org", ['invites_sent' => $sent, 'status' => $status, 'domain_check' => null, 'created_at' => now()->subDays($days), 'updated_at' => now()->subDays($days)]);
    }
    $order = fn () => collect($this->actingAs($this->super)->get('/admin/leads')->inertiaProps('leads.data'))->map(fn ($l) => strtok($l['email'], '@'))->all();
    expect($order())->toBe(['new', 'old', 'once', 'twice', 'joined']);
    $this->mock(MailDomains::class)->shouldReceive('receivesMail')->andReturnTrue();
    $this->artisan('leads:check-domains');
    expect($order())->toBe(['new', 'old', 'once', 'twice', 'joined']);

    // In the queue: behind everyone who was not asked yet, at once.
    ($this->invite)(Lead::query()->where('email', 'new@example.org')->sole());
    expect($order())->toBe(['old', 'new', 'once', 'twice', 'joined']);
});

it('shows only people who were never invited, are not waiting and may be invited', function () {
    $new = ($this->lead)('new@example.org');
    ($this->lead)('sent@example.org', ['invites_sent' => 1, 'last_invited_at' => now()->subMonth()]);
    ($this->lead)('waiting@example.org', ['invite_queued_at' => now()]);
    ($this->lead)('dead@example.org', ['domain_check' => 'no_mail']);
    ($this->lead)('joined@example.org', ['status' => 'joined']);
    ($this->lead)(member()->email);

    $this->actingAs($this->super)->get('/admin/leads?show=never')->assertInertia(fn ($p) => $p->has('leads.data', 1)->where('leads.data.0.email', 'new@example.org')->where('leads.data.0.can_invite', true)->where('invitations.never', 1));
    ($this->invite)($new);
    $this->get('/admin/leads?show=never')->assertInertia(fn ($p) => $p->has('leads.data', 0)->where('invitations.never', 0)->where('invitations.waiting', 2));
});

it('can cancel the queue, and undoing an import keeps people we wrote to', function () {
    ($this->lead)('waiting@example.org', ['invite_queued_at' => now()]);
    ($this->lead)('written@example.org', ['invites_sent' => 1, 'last_invited_at' => now()]);
    $this->actingAs($this->super)->get('/admin/leads?show=waiting')->assertInertia(fn ($p) => $p->has('leads.data', 1)->where('invitations.waiting', 1));
    $this->post('/admin/leads/invite/cancel')->assertSessionHas('success', '1 waiting invitations cancelled.');
    $this->delete('/admin/leads/imports/'.$this->import->ulid);
    expect(Lead::query()->sole()->email)->toBe('written@example.org');
});

it('is for Super Administrators only, and members do not see it in their settings', function () {
    $this->actingAs(staff('platform_admin'))->post('/admin/leads/invite', ['leads' => []])->assertForbidden();
    $this->post('/admin/leads/invite/cancel')->assertForbidden();
    expect(collect(app(NotificationPreferences::class)->forUser(User::query()->first()->id, true))->pluck('type'))->not->toContain('lead_invitation');
});

it('never invites people from older imports who did not ask', function (string $basis) {
    $this->import->update(['basis' => $basis]);
    $lead = ($this->lead)('old@example.org', ['invite_queued_at' => now()]);
    ($this->invite)($lead);
    $this->artisan('leads:send-invitations');
    expect(($this->sent)())->toHaveCount(0)->and($lead->fresh())->invites_sent->toBe(0)->invite_queued_at->toBeNull();
    $this->get('/admin/leads/import')->assertInertia(fn ($p) => $p->where('imports.0.basis', fn (string $text) => str_contains($text, 'no longer accepted')));
})->with(['contact', 'personal']);

it('spreads the hourly limit over the hour, within the daily limit', function () {
    $this->freezeSecond();
    foreach (range(1, 60) as $i) {
        ($this->lead)("p{$i}@example.org", ['invite_queued_at' => now()]);
    }
    $this->actingAs($this->super)->put('/admin/settings', ['values' => ['invitations.per_hour' => 501]])->assertSessionHasErrors();
    $this->put('/admin/settings', ['values' => ['invitations.per_day' => 12001]])->assertSessionHasErrors();
    $this->put('/admin/settings', ['values' => ['invitations.per_hour' => 500, 'invitations.per_day' => 5000]])->assertSessionHasNoErrors();
    $this->put('/admin/settings', ['values' => ['invitations.per_hour' => 30]])->assertSessionHasNoErrors();

    // 30 an hour are 3 every 5 minutes, and the hour is never exceeded.
    $this->artisan('leads:send-invitations');
    expect(($this->sent)())->toHaveCount(3);
    foreach (range(1, 11) as $run) {
        $this->travel(5)->minutes();
        $this->artisan('leads:send-invitations');
    }
    expect(($this->sent)())->toHaveCount(30);

    // An hour after the first ones, there is room again, until the day is full.
    $this->travel(5)->minutes();
    $this->artisan('leads:send-invitations');
    expect(($this->sent)())->toHaveCount(33);
    $this->put('/admin/settings', ['values' => ['invitations.per_day' => 34]])->assertSessionHasNoErrors();
    $this->travel(5)->minutes();
    $this->artisan('leads:send-invitations');
    expect(($this->sent)())->toHaveCount(34);
});
