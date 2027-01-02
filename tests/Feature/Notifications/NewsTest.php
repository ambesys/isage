<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Modules\Identity\Models\User;
use Modules\Notifications\Notifications\MemberNews;
use Modules\Notifications\Services\News;
use Modules\Notifications\Services\NotificationPreferences;
use Symfony\Component\Mailer\Exception\TransportException;

beforeEach(function () {
    config(['mail.mailers.news' => ['transport' => 'array', 'host' => 'mail.example.org', 'username' => 'u', 'password' => 'p']]);
    settings()->set(['invitations.postal_address' => '1 Test Street, Testford']);
    $this->user = member(['name' => 'Ada <b>Example</b>']);
});

it('goes once to every active member, staff included, and not to others', function () {
    Notification::fake();
    $admin = staff('super_admin');
    $suspended = member(['status' => 'suspended']);
    $unconfirmed = member(['email_verified_at' => null]);
    $this->artisan('news:send', ['issue' => '2027-01'])->assertSuccessful();
    Notification::assertNothingSent();

    $this->artisan('news:send', ['issue' => '2027-01', '--all' => true])->assertSuccessful();
    Notification::assertSentTo([$this->user, $admin], MemberNews::class);
    Notification::assertNotSentTo([$suspended, $unconfirmed], MemberNews::class);
    $this->artisan('news:send', ['issue' => '2027-01', '--all' => true])->expectsOutputToContain('Queued for 0 members');
    Notification::assertSentToTimes($this->user, MemberNews::class, 1);
});

it('is not sent without its own service or a postal address', function () {
    Notification::fake();
    config(['mail.mailers.news.host' => null]);
    $this->artisan('news:send', ['issue' => '2027-01', '--all' => true])->assertFailed();
    $this->artisan('news:send', ['issue' => '1999-01', '--all' => true])->assertFailed();
    Notification::assertNothingSent();
    expect(DB::table('news_deliveries')->count())->toBe(0);
});

it('has the numbers, links that name the issue but not the member, and a stop link', function () {
    DB::table('individual_profiles')->updateOrInsert(['user_id' => $this->user->id], ['given_name' => 'Ada <b>Example</b>', 'family_name' => 'Example']);
    $this->artisan('news:send', ['issue' => '2027-01', '--test' => $this->user->email])->assertSuccessful();
    $message = Mail::mailer('news')->getSymfonyTransport()->messages()->sole()->getOriginalMessage();
    $html = $message->getHtmlBody();
    expect($message->getSubject())->toStartWith('Happy New Year from ')
        ->and($html)->toContain('utm_campaign=new-year-2027')->toContain('utm_content=invite#invite')->toContain('1 Test Street')->toContain('Ada &lt;b&gt;')->not->toContain('<b>Example')
        ->and($message->getTextBody())->toContain('Stop news: ')
        ->and($message->getHeaders()->get('List-Unsubscribe-Post')->getBodyAsString())->toBe('List-Unsubscribe=One-Click');
    expect($html)->toMatch('/<img src="cid:[^"]+"/')->not->toContain('2027-01-map.png"')
        ->and($message->getAttachments())->toHaveCount(1)->and($message->getAttachments()[0]->getMediaType())->toBe('image');
    preg_match_all('/utm_[^"]*/', $html, $links);
    expect(implode(' ', $links[0]))->not->toContain($this->user->ulid);

    $stop = trim($message->getHeaders()->get('List-Unsubscribe')->getBodyAsString(), '<>');
    $wants = fn () => app(NotificationPreferences::class)->wants($this->user->id, 'news', 'mail');
    $this->get($stop)->assertOk()->assertSee('Stop news by e-mail?');
    expect($wants())->toBeTrue();
    $this->post($stop, ['List-Unsubscribe' => 'One-Click'])->assertOk()->assertSee('no more news');
    expect($wants())->toBeFalse()->and((new MemberNews('2027-01', ['members' => 1, 'countries' => 1]))->via($this->user))->toBe(['database']);
    $this->post($stop.'x')->assertForbidden();
});

it('greets by the given name, and by the whole name when that is only an initial', function () {
    $name = fn () => app(News::class)->firstName($this->user);
    DB::table('individual_profiles')->updateOrInsert(['user_id' => $this->user->id], ['given_name' => 'Ada', 'family_name' => 'Example']);
    expect($name())->toBe('Ada');
    DB::table('individual_profiles')->where('user_id', $this->user->id)->update(['given_name' => 'A.']);
    expect($name())->toBe($this->user->name);
});

it('keeps to a limit per day, and sends the rest on the next days', function () {
    Notification::fake();
    config(['mail.mailers.news.per_day' => 2]);
    $this->freezeTime();
    $users = [$this->user, member(), member()];
    $this->artisan('news:send', ['issue' => '2027-01', '--all' => true])->assertSuccessful();
    $days = array_map(fn ($user) => (int) now()->diffInDays(Notification::sent($user, MemberNews::class)->sole()->delay), $users);
    expect($days)->toBe([0, 0, 1]);
});

it('takes over account e-mails while their own service fails', function () {
    $broken = ['transport' => 'smtp', 'host' => '127.0.0.1', 'port' => 1, 'username' => 'u', 'password' => 'p', 'timeout' => 1];
    config(['mail.default' => 'failover', 'mail.mailers.smtp' => $broken]);
    expect(Mail::raw('Hello', fn ($m) => $m->to('ada@example.org')->subject('Test')))->not->toBeNull();

    Mail::purge('failover');
    config(['mail.mailers.news' => $broken]);
    Mail::raw('Hello', fn ($m) => $m->to('ada@example.org')->subject('Test'));
})->throws(TransportException::class);

it('comes from its own sender, and from the one in the settings without it', function (?string $address, ?string $name) {
    config(['mail.mailers.news.from' => ['address' => $address, 'name' => $name]]);
    $this->artisan('news:send', ['issue' => '2027-01', '--test' => $this->user->email])->assertSuccessful();
    $from = Mail::mailer('news')->getSymfonyTransport()->messages()->sole()->getOriginalMessage()->getFrom();
    expect($from)->toHaveCount(1)
        ->and($from[0]->getAddress())->toBe($address ?? settings('email.from_address'))
        ->and($from[0]->getName())->toBe($name ?? settings('email.from_name'));
})->with([['news@example.org', 'Example News'], [null, null]]);

it('shows the ID of the member it goes to, and no line for it without one', function () {
    $html = function (User $user) {
        Mail::mailer('news')->getSymfonyTransport()->flush();
        $this->artisan('news:send', ['issue' => '2027-01', '--test' => $user->email])->assertSuccessful();

        return Mail::mailer('news')->getSymfonyTransport()->messages()->sole()->getOriginalMessage()->getHtmlBody();
    };
    $issued = issuedMember();
    expect($html($this->user))->not->toContain(id_label().':')
        ->and($html($issued))->toContain(id_label().':')->toContain((string) membershipOf($issued)->displayId())->toContain('/blog/happy-new-year?utm_source=news');
});

it('has a public page with named buttons, where statistics may count', function () {
    settings()->set(['seo.gtm_id' => 'GTM-TEST123']);
    $this->withHeader('CF-IPCountry', 'US')->get('/news/2027-01?utm_source=news&utm_content=linkedin')->assertOk()
        ->assertSee('data-track="news_membership"', false)->assertSee('gtm-container', false);
    $this->get('/news/2020-01')->assertNotFound();
});
